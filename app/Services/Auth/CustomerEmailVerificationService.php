<?php

namespace App\Services\Auth;

use App\Models\Customer;
use App\Models\CustomerEmailVerification;
use App\Services\Mail\BrevoMailService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * OTP email verification untuk akun pelanggan baru.
 *
 * Aturan keamanan:
 *  - 6 digit numerik dari CSPRNG (random_int), disimpan sebagai bcrypt hash.
 *  - Berlaku 10 menit.
 *  - Maksimal 5 percobaan per kode.
 *  - Resend cooldown 60 detik (dicek di server).
 *  - Kode lama langsung tidak berlaku saat kode baru dibuat.
 *  - Kode sekali pakai (consumed_at).
 *  - Kode tidak pernah ditulis ke log.
 *  - Status pengiriman dilacak jujur (queued / handed_to_provider /
 *    delivered / failed) di `delivery_status`.
 */
class CustomerEmailVerificationService
{
    public const CODE_TTL_MINUTES = 10;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public const MAX_ATTEMPTS = 5;

    public function changeEmail(Customer $customer, array $attributes, ?string $password = null): void
    {
        DB::transaction(function () use ($customer, $attributes, $password) {
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            if ($locked->email !== $customer->getRawOriginal('email')) {
                throw ValidationException::withMessages([
                    'email' => 'Email telah berubah. Muat ulang halaman sebelum mencoba lagi.',
                ]);
            }

            if ($locked->hasVerifiedEmail()) {
                if ($password === null || ! Hash::check($password, $locked->password)) {
                    throw ValidationException::withMessages([
                        'email' => 'Masukkan kata sandi saat ini untuk mengganti email.',
                    ]);
                }
            }

            $locked->fill($attributes);
            $locked->email_verified_at = null;
            $locked->save();
            $this->issueLocked($locked);
        });
    }

    /**
     * Menerbitkan kode OTP baru untuk customer. Dipanggil setelah customer
     * dibuat / saat resend / saat ganti email.
     *
     * Menggunakan transaksi + locking agar tidak ada race condition ketika
     * resend dan verify terjadi bersamaan.
     */
    public function issue(Customer $customer): void
    {
        DB::transaction(function () use ($customer) {
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $this->issueLocked($locked);
        });
    }

    /**
     * Versi internal: dipanggil di dalam transaksi yang sudah memegang lock
     * baris customer.
     */
    private function issueLocked(Customer $customer): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        CustomerEmailVerification::updateOrCreate(
            ['customer_id' => $customer->id],
            [
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
                'attempts' => 0,
                'consumed_at' => null,
                'last_sent_at' => now(),
                // Email baru masuk antrean; belum tentu terkirim. Status ini
                // jujur: pelanggan akan diberi tahu kalau provider menolak.
                'delivery_status' => CustomerEmailVerification::DELIVERY_QUEUED,
                'delivery_reported_at' => now(),
            ],
        );

        // Only hash + expiry hit the database; plaintext code lives in the
        // queue payload long enough to render the email, never in logs.
        try {
            app(BrevoMailService::class)->queue(
                'verify-otp',
                ['name' => $customer->name, 'code' => $code, 'customer_id' => $customer->id],
                $customer->email,
                'Kode Verifikasi Email Planet Shoes',
                $customer->name,
                true, // securitySensitive: OTP tidak boleh lewat click tracking
            );
        } catch (\Throwable $exception) {
            // Kegagalan dispatch (mis. queue driver error) tidak boleh
            // membuat pelanggan percaya email sudah dikirim. Tandai gagal.
            Log::error('Gagal mengantri email OTP', [
                'error' => class_basename($exception),
            ]);

            CustomerEmailVerification::query()
                ->where('customer_id', $customer->id)
                ->update([
                    'delivery_status' => CustomerEmailVerification::DELIVERY_FAILED,
                    'delivery_reported_at' => now(),
                ]);
        }
    }

    /**
     * @throws ValidationException
     */
    public function verify(Customer $customer, string $code): void
    {
        // The failure message is returned out of the transaction so the
        // attempt counter increments are committed (never rolled back).
        $failure = null;

        $verified = DB::transaction(function () use ($customer, $code, &$failure) {
            $lockedCustomer = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $verification = CustomerEmailVerification::query()
                ->where('customer_id', $lockedCustomer->id)
                ->lockForUpdate()
                ->first();

            if (! $verification || $verification->isConsumed() || $verification->isExpired() || $verification->isExhausted()) {
                $failure = 'Kode verifikasi tidak valid atau sudah kedaluwarsa. Silakan minta kode baru.';

                return null;
            }

            if (! Hash::check($code, $verification->code_hash)) {
                $verification->increment('attempts');

                $remaining = max(0, self::MAX_ATTEMPTS - $verification->attempts);
                $failure = $remaining > 0
                    ? 'Kode verifikasi salah. Sisa percobaan: '.$remaining.'.'
                    : 'Terlalu banyak percobaan. Silakan minta kode baru.';

                return null;
            }

            $verification->update(['consumed_at' => now()]);
            $lockedCustomer->forceFill(['email_verified_at' => now()])->save();

            return $lockedCustomer;
        });

        if ($failure !== null) {
            throw ValidationException::withMessages(['code' => $failure]);
        }

        try {
            app(BrevoMailService::class)->queue(
                'welcome',
                ['name' => $verified->name],
                $verified->email,
                'Selamat Datang di Planet Shoes',
                $verified->name,
            );
        } catch (\Throwable $exception) {
            Log::warning('Gagal mengantri email selamat datang', ['error' => class_basename($exception)]);
        }
    }

    /**
     * @throws ValidationException
     */
    public function resend(Customer $customer): void
    {
        DB::transaction(function () use ($customer) {
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            if ($locked->hasVerifiedEmail() || $locked->email !== $customer->email) {
                return;
            }

            $existing = CustomerEmailVerification::query()->where('customer_id', $locked->id)->lockForUpdate()->first();

            if ($existing?->last_sent_at && $existing->last_sent_at->gt(now()->subSeconds(self::RESEND_COOLDOWN_SECONDS))) {
                $readyAt = $existing->last_sent_at->copy()->addSeconds(self::RESEND_COOLDOWN_SECONDS);
                $wait = (int) ceil(max(0, now()->diffInSeconds($readyAt, false)));

                throw ValidationException::withMessages([
                    'code' => 'Tunggu '.max(1, $wait).' detik sebelum meminta kode baru.',
                ]);
            }

            // issueLocked mengganti code_hash sehingga kode lama otomatis
            // tidak berlaku (hash lama ditimpa). Reset attempt counter juga.
            $this->issueLocked($locked);
        });
    }

    public function secondsUntilResend(Customer $customer): int
    {
        $existing = CustomerEmailVerification::query()->where('customer_id', $customer->id)->first();
        if (! $existing?->last_sent_at) {
            return 0;
        }

        $readyAt = $existing->last_sent_at->copy()->addSeconds(self::RESEND_COOLDOWN_SECONDS);

        return max(0, (int) ceil(now()->diffInSeconds($readyAt, false)));
    }

    /**
     * Status pengiriman OTP terakhir untuk customer (null bila belum ada).
     * Dipakai halaman verifikasi untuk menampilkan pesan jujur.
     */
    public function deliveryStatusFor(Customer $customer): ?string
    {
        return CustomerEmailVerification::query()
            ->where('customer_id', $customer->id)
            ->value('delivery_status');
    }
}
