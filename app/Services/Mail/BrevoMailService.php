<?php

namespace App\Services\Mail;

use App\Jobs\SendTransactionalEmail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Central gateway for every transactional email (Brevo POST /v3/smtp/email).
 *
 * All application features send through send()/queue() so retry, timeout,
 * logging and the disabled-mode fallback live in exactly one place. The API
 * key is never logged; failures are recorded without credentials or message
 * bodies.
 */
class BrevoMailService
{
    public function __construct(private readonly EmailPlainTextConverter $plainText) {}

    public function enabled(): bool
    {
        return (bool) config('services.brevo.enabled') && filled(config('services.brevo.api_key'));
    }

    /**
     * @return bool true when the message was handed to a provider/transport.
     */
    public function send(string $toEmail, string $subject, string $html, ?string $toName = null, ?string $text = null, bool $securitySensitive = false): bool
    {
        return $this->sendDetailed($toEmail, $subject, $html, $toName, $text, $securitySensitive)->ok();
    }

    /**
     * Versi rinci dari send(): mengembalikan status yang jujur kepada
     * pemanggil (queued / handed_to_provider / delivered / failed).
     */
    public function sendDetailed(
        string $toEmail,
        string $subject,
        string $html,
        ?string $toName = null,
        ?string $text = null,
        bool $securitySensitive = false,
    ): EmailDeliveryResult {
        $toEmail = trim($toEmail);

        if (! filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            Log::warning('Brevo: email penerima tidak valid', [
                'subject' => $subject,
                'reason' => 'invalid_recipient',
            ]);

            return EmailDeliveryResult::failed('invalid_recipient');
        }

        $textContent = $text !== null && trim($text) !== ''
            ? $text
            : $this->plainText->fromHtml($html);

        // Fallback: local/testing environments without Brevo credentials keep
        // working through the configured Laravel mailer (log/array). Email
        // benar-benar tidak dikirim ke kotak surat pelanggan di sini, jadi
        // status yang dikembalikan BUKAN delivered.
        if (! $this->enabled()) {
            try {
                // Message @mixins Symfony Email, so html()/text() set the two bodies.
                Mail::send([], [], function ($message) use ($toEmail, $toName, $subject, $html, $textContent) {
                    $message->to($toEmail, $toName)->subject($subject)->html($html)->text($textContent);
                });
            } catch (\Throwable $exception) {
                Log::error('Mail fallback: gagal mengirim email', [
                    'subject' => $subject,
                    'reason' => 'fallback_failed',
                    'error' => class_basename($exception),
                ]);

                return EmailDeliveryResult::failed('fallback_failed');
            }

            // Fallback "log"/"array" mailer TIDAK mengirim email sungguhan.
            $mailer = (string) config('mail.default');
            if (in_array($mailer, ['log', 'array'], true)) {
                return EmailDeliveryResult::handedToProvider(null, 'laravel_mailer_'.$mailer);
            }

            return EmailDeliveryResult::handedToProvider(null, 'laravel_mailer');
        }

        $payload = [
            'sender' => [
                'name' => (string) config('services.brevo.sender_name'),
                'email' => (string) config('services.brevo.sender_email'),
            ],
            'to' => [[
                'name' => $toName ?: $toEmail,
                'email' => $toEmail,
            ]],
            'subject' => $subject,
            'htmlContent' => $html,
            'textContent' => $textContent,
        ];

        // Email keamanan (reset password / OTP): minta Brevo tidak menambahkan
        // click tracking pada tautan token. Header ini dihormati oleh Brevo
        // (X-Mailin-Tag & X-Mailin-custom) dan diabaikan bila akun tidak
        // mendukungnya — URL token tetap apa adanya di htmlContent.
        if ($securitySensitive) {
            $payload['headers'] = [
                'X-Mailin-Tag' => 'security',
            ];
        }

        try {
            $response = Http::baseUrl(rtrim((string) config('services.brevo.api_url'), '/'))
                ->withHeaders(['api-key' => (string) config('services.brevo.api_key')])
                ->acceptJson()
                ->asJson()
                ->timeout((int) config('services.brevo.timeout'))
                ->retry(max(1, (int) config('services.brevo.retries')), 250, throw: false)
                ->post('/smtp/email', $payload);
        } catch (\Throwable $exception) {
            // Timeouts and connection errors land here.
            // Jangan log API key. Log safe facts only.
            Log::error('Brevo: gagal mengirim email', [
                'subject' => $subject,
                'reason' => 'connection',
                'status' => null,
            ]);

            return EmailDeliveryResult::failed('connection');
        }

        if ($response->successful()) {
            // Provider menerima request (2xx). Ini BUKAN jaminan "delivered" —
            // Brevo hanya mengembalikan messageId; status delivery dilacak
            // lewat transactional activity di dashboard Brevo.
            $messageId = $this->safeMessageId($response);

            Log::info('Brevo: email diterima provider', [
                'subject' => $subject,
                'status' => $response->status(),
                'message_id' => $messageId,
            ]);

            return EmailDeliveryResult::handedToProvider($response->status(), 'brevo_api');
        }

        // 401/403 → bad key / sender access issue. Log safely tanpa secret.
        // 429 → rate limit / quota exceeded. Handle dengan backoff.
        // Semua status HTTP log tanpa body response yang berisi credential.
        $safeReason = match ($response->status()) {
            401, 403 => 'credential_access',
            429 => 'rate_limit',
            default => 'api_error',
        };

        Log::error('Brevo: pengiriman email ditolak', [
            'subject' => $subject,
            'status' => $response->status(),
            'reason' => $safeReason,
        ]);

        return EmailDeliveryResult::failed($safeReason, $response->status(), 'brevo_api');
    }

    /**
     * Ambil messageId dari response Brevo tanpa pernah melempar.
     */
    private function safeMessageId($response): ?string
    {
        try {
            $json = $response->json();

            return is_array($json) && isset($json['messageId'])
                ? (string) $json['messageId']
                : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Queue a rendered template through the shared job. Callers stay inside
     * their own transaction; the job runs after commit, so a broken email
     * provider can never roll back the business transaction.
     */
    public function queue(
        string $template,
        array $data,
        string $toEmail,
        string $subject,
        ?string $toName = null,
        bool $securitySensitive = false,
    ): void {
        SendTransactionalEmail::dispatch($template, $data, $toEmail, $subject, $toName, $securitySensitive);
    }
}
