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
        $textContent = $text !== null && trim($text) !== ''
            ? $text
            : $this->plainText->fromHtml($html);

        // Fallback: local/testing environments without Brevo credentials keep
        // working through the configured Laravel mailer (log/array).
        if (! $this->enabled()) {
            // Message @mixins Symfony Email, so html()/text() set the two bodies.
            Mail::send([], [], function ($message) use ($toEmail, $toName, $subject, $html, $textContent) {
                $message->to($toEmail, $toName)->subject($subject)->html($html)->text($textContent);
            });

            return true;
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
            Log::error('Brevo: gagal mengirim email', [
                'subject' => $subject,
                'reason' => 'connection',
                'error' => class_basename($exception),
            ]);

            return false;
        }

        if ($response->successful()) {
            return true;
        }

        // 401/403 → bad key; 429 → quota/rate limit. Log only safe facts.
        Log::error('Brevo: pengiriman email ditolak', [
            'subject' => $subject,
            'status' => $response->status(),
            'reason' => $response->status() === 429 ? 'rate_limit' : 'api_error',
        ]);

        return false;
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
