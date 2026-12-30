<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\CustomerEmailVerification;
use App\Services\Auth\CustomerEmailVerificationService;
use App\Services\Mail\BrevoMailService;
use App\Services\Mail\EmailDeliveryResult;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Uji pengiriman OTP secara manual untuk akun developer yang terotorisasi.
 *
 * Alur:
 *  1. Terima alamat email developer (harus akun testing/authorized).
 *  2. Buat kode OTP 6 digit (hash disimpan; plaintext tidak dicetak).
 *  3. Kirim lewat BrevoMailService.
 *  4. Laporkan status jujur (handed_to_provider / failed), TANPA membocorkan
 *     OTP ke stdout atau log aplikasi.
 *
 * Peringatan: command ini TIDAK mencetak OTP. Untuk melihat OTP, periksa inbox
 * email developer (atau Brevo transactional activity dashboard).
 */
class EmailTestOtp extends Command
{
    protected $signature = 'email:test-otp
        {email : Alamat email developer terotorisasi}
        {--force : Lewati konfirmasi interaktif}';

    protected $description = 'Kirim OTP uji ke email developer terotorisasi (tanpa mencetak OTP)';

    public function handle(BrevoMailService $mail, CustomerEmailVerificationService $verification): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Alamat email tidak valid.');

            return self::FAILURE;
        }

        if (! $mail->enabled()) {
            $this->warn('Brevo tidak aktif — email akan jatuh ke fallback Laravel Mailer.');
            $this->warn('Fallback tidak mengirim email sungguhan ke Gmail. Periksa MAIL_MAILER / BREVO_ENABLED.');
        }

        if (! $this->option('force') && ! $this->confirm(
            'Kirim OTP uji ke '.$email.'? Pastikan alamat ini milik developer terotorisasi.',
            false,
        )) {
            $this->line('Dibatalkan.');

            return self::SUCCESS;
        }

        // Pastikan customer testing ada (buat bila belum).
        $customer = Customer::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => 'Developer OTP Test',
                'password' => Hash::make(Str::random(40)),
                'is_active' => true,
            ],
        );

        // Reset verified state agar OTP baru bisa dipakai.
        $customer->forceFill(['email_verified_at' => null])->save();

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        CustomerEmailVerification::updateOrCreate(
            ['customer_id' => $customer->id],
            [
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes(CustomerEmailVerificationService::CODE_TTL_MINUTES),
                'attempts' => 0,
                'consumed_at' => null,
                'last_sent_at' => now(),
                'delivery_status' => CustomerEmailVerification::DELIVERY_QUEUED,
                'delivery_reported_at' => now(),
            ],
        );

        $html = view('emails.verify-otp', [
            'name' => $customer->name,
            'code' => $code,
            'title' => 'Verifikasi Email',
        ])->render();

        $result = $mail->sendDetailed(
            $customer->email,
            '[QA] Kode Verifikasi Email Planet Shoes',
            $html,
            $customer->name,
            null,
            true,
        );

        $status = match ($result->status) {
            EmailDeliveryResult::HANDED_TO_PROVIDER => CustomerEmailVerification::DELIVERY_HANDED_TO_PROVIDER,
            EmailDeliveryResult::DELIVERED => CustomerEmailVerification::DELIVERY_DELIVERED,
            default => CustomerEmailVerification::DELIVERY_FAILED,
        };

        DB::table('customer_email_verifications')
            ->where('customer_id', $customer->id)
            ->update(['delivery_status' => $status, 'delivery_reported_at' => now()]);

        $this->line('');
        $this->table(['Field', 'Nilai'], [
            ['Recipient', $customer->email],
            ['Provider', $result->channel ?? '-'],
            ['Status', $result->status],
            ['HTTP status', (string) ($result->httpStatus ?? '-')],
            ['Reason', $result->reason ?? '-'],
        ]);

        if ($result->ok()) {
            $this->info('OTP telah diserahkan ke provider. Periksa inbox (dan folder Spam/Promosi) alamat '.$customer->email.'.');
            $this->line('OTP tidak dicetak ke layar/log demi keamanan.');
        } else {
            $this->error('Pengiriman OTP GAGAL: '.($result->reason ?? 'unknown'));
            $this->line('Periksa credential/sender access Brevo (401/403), rate limit (429), atau koneksi jaringan.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
