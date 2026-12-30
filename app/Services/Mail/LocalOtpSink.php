<?php

namespace App\Services\Mail;

/**
 * Penyimpan OTP khusus LINGKUNGAN LOKAL untuk keperluan development.
 *
 * Tujuannya: developer bisa melihat kode OTP yang seharusnya terkirim lewat
 * email TANPA bergantung pada kuota Brevo (free plan sering habis / handal
 * tidak stabil di lokal) dan TANPA menulis OTP ke log aplikasi utama.
 *
 * Aturan keamanan:
 *  - HANYA aktif jika config('app.env') === 'local' DAN
 *    config('mail.local_otp_sink') === true (default: aktif di local saja).
 *  - Di staging/production: mati total, tidak menulis apa pun.
 *  - Ditulis ke file terpisah `storage/logs/local-otp.log` (bukan laravel.log)
 *    agar tidak tercampur dengan log aplikasi yang bisa dibaca pihak lain.
 *  - Hanya developer lokal yang punya akses filesystem yang bisa membaca.
 */
class LocalOtpSink
{
    public function enabled(): bool
    {
        if (config('app.env') !== 'local') {
            return false;
        }

        return (bool) config('mail.local_otp_sink', true);
    }

    /**
     * Catat OTP untuk dilihat developer lokal. Tidak pernah melempar.
     */
    public function record(string $toEmail, string $subject, string $otp): void
    {
        if (! $this->enabled() || $otp === '') {
            return;
        }

        try {
            $path = storage_path('logs/local-otp.log');
            $dir = dirname($path);
            if (! is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }

            $line = sprintf(
                "[%s] to=%s subject=%s otp=%s\n",
                now()->format('Y-m-d H:i:s'),
                $toEmail,
                $subject,
                $otp,
            );

            @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
        } catch (\Throwable) {
            // Tidak boleh mengganggu pengiriman.
        }
    }

    /**
     * Baca OTP terakhir untuk alamat tertentu (dipakai halaman lokal & command).
     */
    public function latestOtpFor(string $toEmail): ?string
    {
        if (! $this->enabled()) {
            return null;
        }

        $path = storage_path('logs/local-otp.log');
        if (! is_file($path)) {
            return null;
        }

        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $latest = null;

        foreach ($lines as $line) {
            if (str_contains($line, 'to='.$toEmail.' ')) {
                if (preg_match('/otp=(\d{6})/', $line, $m)) {
                    $latest = $m[1];
                }
            }
        }

        return $latest;
    }
}
