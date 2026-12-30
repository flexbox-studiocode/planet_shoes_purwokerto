<?php

namespace App\Jobs;

use App\Models\CustomerEmailVerification;
use App\Services\Mail\BrevoMailService;
use App\Services\Mail\EmailDeliveryRecorder;
use App\Services\Mail\EmailDeliveryResult;
use App\Services\Mail\EmailPlainTextConverter;
use App\Services\Mail\LocalOtpSink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Renders an email template and hands it to the central Brevo service.
 * Rendered inside the job so the queue payload stays small and the data is
 * read fresh if the job is retried.
 *
 * Kegagalan provider TIDAK PERNAH ditelan diam-diam:
 *  - pada driver antrean nyata (database/redis), job di-release sesuai backoff
 *    lalu tetap recorded sebagai failed job setelah $tries habis;
 *  - pada driver `sync` (dev/testing) release() adalah no-op, jadi kegagalan
 *    dicatat sebagai error eksplisit. Kita tidak pernah mengklaim email
 *    terkirim hanya karena job masuk antrean.
 */
class SendTransactionalEmail implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** Berapa kali job dicoba (termasuk percobaan pertama). */
    public int $tries = 3;

    /**
     * Backoff per percobaan (detik). Laravel memakai array ini secara
     * berurutan: percobaan ke-1 -> 60s, ke-2 -> 300s, ke-3 -> 900s.
     */
    public array $backoff = [60, 300, 900];

    /** Jangan pernah membunuh job bila worker mati di tengah jalan. */
    public int $timeout = 60;

    public function __construct(
        public string $template,
        public array $data,
        public string $toEmail,
        public string $subject,
        public ?string $toName = null,
        public bool $securitySensitive = false,
    ) {}

    public function handle(BrevoMailService $mail): void
    {
        $data = $this->data;

        // View dapat memakai $title untuk <title> dan judul blok heading.
        $data['title'] = $data['title'] ?? $this->subject;

        // Template hilang / rusak tidak boleh dilempar ke caller: catat secara
        // aman (tanpa isi OTP) dan biarkan job fail agar tetap tercatat di
        // failed_jobs.
        try {
            $html = view('emails.'.$this->template, $data)->render();
        } catch (Throwable $exception) {
            Log::error('Email transaksional: template gagal dirender', [
                'template' => $this->template,
                'subject' => $this->subject,
                'error' => class_basename($exception),
            ]);

            // Template yang hilang adalah kegagalan permanen: jangan retry.
            $this->fail($exception);

            return;
        }

        if (trim($html) === '') {
            Log::error('Email transaksional: template menghasilkan HTML kosong', [
                'template' => $this->template,
                'subject' => $this->subject,
            ]);

            $this->fail(new \RuntimeException('Template email kosong untuk '.$this->template));

            return;
        }

        try {
            $text = app(EmailPlainTextConverter::class)->fromHtml($html);
        } catch (Throwable $exception) {
            Log::warning('Email transaksional: konversi plaintext gagal', [
                'template' => $this->template,
                'error' => class_basename($exception),
            ]);
            $text = strip_tags($html);
        }

        $result = $mail->sendDetailed($this->toEmail, $this->subject, $html, $this->toName, $text, $this->securitySensitive);

        // Catat status pengiriman OTP (bila job ini membawa customer_id di data).
        // Dipakai halaman verifikasi untuk memberi feedback jujur.
        $this->recordDeliveryStatus($result);

        // Di lingkungan local saja: simpan OTP ke file terpisah agar developer
        // bisa menyelesaikan verifikasi tanpa menunggu inbox/kuota Brevo.
        // Di staging/production ini mati total (lihat LocalOtpSink::enabled()).
        if ($this->template === 'verify-otp' && isset($this->data['code'])) {
            app(LocalOtpSink::class)
                ->record($this->toEmail, $this->subject, (string) $this->data['code']);
        }

        if ($result->ok()) {
            return;
        }

        // Provider menolak / gagal. Jangan simulasikan sukses.
        Log::error('Email transaksional: provider menolak pengiriman', [
            'template' => $this->template,
            'subject' => $this->subject,
            'attempt' => $this->attempts(),
        ]);

        // Antrean nyata (database/redis) bisa me-release job untuk retry.
        // Driver sync tidak: release() di sana no-op dan job akan dianggap
        // sukses padahal email tidak pernah terkirim. Jadi kita deteksi
        // driver-nya dan jangan pernah mengklaim sukses.
        $connection = $this->job?->getConnectionName();

        $canRetry = $connection !== null && ! in_array($connection, ['sync', 'null'], true)
            && ! ($this->job instanceof SyncJob);

        if ($canRetry) {
            $this->release($this->backoffForCurrentAttempt());

            return;
        }

        $this->fail(new \RuntimeException(
            'Pengiriman email transaksional gagal (provider menolak) untuk template '.$this->template
        ));
    }

    /**
     * Catat status pengiriman ke record verifikasi email (hanya untuk
     * template verify-otp yang menyertakan customer_id di payload data).
     */
    private function recordDeliveryStatus(EmailDeliveryResult $result): void
    {
        if ($this->template !== 'verify-otp') {
            return;
        }

        $customerId = $this->data['customer_id'] ?? null;
        if (! is_int($customerId) && ! ctype_digit((string) $customerId)) {
            return;
        }

        $status = match ($result->status) {
            EmailDeliveryResult::DELIVERED => CustomerEmailVerification::DELIVERY_DELIVERED,
            EmailDeliveryResult::HANDED_TO_PROVIDER => CustomerEmailVerification::DELIVERY_HANDED_TO_PROVIDER,
            default => CustomerEmailVerification::DELIVERY_FAILED,
        };

        app(EmailDeliveryRecorder::class)->recordForVerification((int) $customerId, $status);
    }

    /**
     * Backoff untuk percobaan saat ini (1-based).
     */
    private function backoffForCurrentAttempt(): int
    {
        $attempt = max(1, $this->attempts());
        $index = $attempt - 1;

        return (int) ($this->backoff[$index] ?? end($this->backoff) ?: 60);
    }

    /**
     * Dipanggil Laravel saat job gagal permanen (retry habis / fail() manual).
     */
    public function failed(Throwable $exception): void
    {
        // Hanya log fakta aman: tidak ada OTP, tidak ada API key, tidak ada body.
        Log::error('Email transaksional gagal diproses', [
            'template' => $this->template,
            'subject' => $this->subject,
            'to' => $this->maskEmail($this->toEmail),
            'error' => class_basename($exception),
            'reason' => $exception->getMessage(),
        ]);
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return '***';
        }

        return mb_substr($parts[0], 0, 2).'***@'.$parts[1];
    }
}
