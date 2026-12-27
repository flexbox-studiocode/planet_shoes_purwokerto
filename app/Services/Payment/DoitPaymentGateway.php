<?php

namespace App\Services\Payment;

use App\Models\Payment;
use App\Support\Money;
use DomainException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class DoitPaymentGateway implements PaymentGateway
{
    /**
     * Hosts DOIT may legitimately return for `hosted_url`. Anything else is
     * rejected so a compromised/misconfigured response can never redirect a
     * customer to an arbitrary site.
     *
     * @var list<string>
     */
    private const HOSTED_URL_HOSTS = ['pay.doit.id', 'doit.id'];

    /**
     * Detect environment from the API key prefix.
     * pb_test_ = sandbox, pb_live_ = production. The base URL is the same for
     * both; DOIT routes by the key itself.
     */
    public static function environmentFromKey(?string $key): string
    {
        if (str_starts_with((string) $key, 'pb_live_')) {
            return 'live';
        }

        if (str_starts_with((string) $key, 'pb_test_')) {
            return 'sandbox';
        }

        return 'unknown';
    }

    public function isSandbox(): bool
    {
        return self::environmentFromKey((string) config('payment.doit.api_key')) === 'sandbox';
    }

    public function isLive(): bool
    {
        return self::environmentFromKey((string) config('payment.doit.api_key')) === 'live';
    }

    /**
     * Is the gateway configured well enough to attempt API calls?
     * DOIT's API contract only requires an API key + base URL (no merchant id).
     */
    public function isConfigured(): bool
    {
        return config('payment.doit.enabled')
            && filled(config('payment.doit.api_key'))
            && filled(config('payment.doit.base_url'));
    }

    /**
     * Is the webhook signing secret present so signatures can be verified?
     */
    public function hasWebhookSecret(): bool
    {
        return filled(config('payment.doit.webhook_secret'));
    }

    private function client(): PendingRequest
    {
        $key = (string) config('payment.doit.api_key');

        if ($key === '') {
            throw new RuntimeException('DOIT.id API key belum dikonfigurasi.');
        }

        return Http::baseUrl(rtrim((string) config('payment.doit.base_url'), '/'))
            ->withToken($key)
            ->acceptJson()
            ->asJson()
            ->timeout(20);
    }

    public function methods(?int $amountCents = null): array
    {
        $query = $amountCents === null ? [] : ['amount' => intdiv($amountCents, 100)];

        return $this->client()->get('/v1/methods', $query)->throw()->json('data', []);
    }

    public function get(string $providerId): array
    {
        return $this->client()->get('/v1/payments/'.$providerId)->throw()->json();
    }

    public function create(Payment $payment): array
    {
        $order = $payment->order;
        $rail = str_starts_with($payment->method, 'doit_va_') ? 'va' : match ($payment->method) {
            'doit_qris' => 'qris',
            default => throw new RuntimeException('Metode DOIT.id tidak dikenal.'),
        };
        $vaBank = $rail === 'va' ? substr($payment->method, strlen('doit_va_')) : null;

        // One DOIT payment per Planet Shoes payment attempt. The suffix keeps
        // retries of the same order from reusing a reference DOIT already saw.
        $reference = $order->order_number.'-'.$payment->id;
        $idempotency = 'payment-'.$payment->id;

        $payload = [
            'amount' => intdiv(Money::toCents($payment->amount), 100),
            'rail' => $rail,
            'reference' => $reference,
            'expires_in' => $rail === 'qris' ? 3600 : 86400,
            ...($vaBank ? ['va_bank' => $vaBank] : []),
            'return_url' => route('order.status', $order),
            'customer' => ['name' => $order->recipient_name, 'phone' => $order->recipient_phone],
            'metadata' => ['order_number' => $order->order_number, 'payment_id' => $payment->id],
        ];

        $response = $this->client()
            ->withHeaders(['Idempotency-Key' => $idempotency])
            ->post('/v1/payments', $payload)
            ->throw()
            ->json();

        $hostedUrl = $this->allowedHostedUrl($response['hosted_url'] ?? null);

        return [
            'provider_reference' => (string) ($response['reference'] ?? $reference),
            'instructions' => $this->instructions($response),
            'expires_at' => $this->parseExpiresAt($response['expires_at'] ?? null),
            'metadata' => [
                'doit_payment_id' => $response['id'] ?? null,
                'hosted_url' => $hostedUrl,
                'qr_content' => $response['qr_content'] ?? null,
                'va_number' => $response['va_number'] ?? null,
                'va_bank' => $response['va_bank'] ?? null,
                'fee_amount' => $response['fee_amount'] ?? null,
                'fee_payer' => $response['fee_payer'] ?? null,
                'total_amount' => $response['total_amount'] ?? null,
                'rail' => $response['rail'] ?? $rail,
                'provider_ref' => $response['provider_ref'] ?? null,
            ],
        ];
    }

    private function parseExpiresAt(mixed $value): ?string
    {
        if (is_string($value) && $value !== '') {
            return $value;
        }

        return null;
    }

    /**
     * Only accept an HTTPS hosted_url on an official DOIT host. Returns null
     * otherwise so the customer never sees a forged/unsafe redirect.
     */
    private function allowedHostedUrl(mixed $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if ($scheme !== 'https' || ! in_array($host, self::HOSTED_URL_HOSTS, true)) {
            Log::warning('DOIT mengembalikan hosted_url yang tidak diizinkan — diabaikan', [
                'host' => $host,
                'scheme' => $scheme,
            ]);

            return null;
        }

        return $url;
    }

    private function instructions(array $response): string
    {
        $parts = [];
        $hasValidHostedUrl = $this->allowedHostedUrl($response['hosted_url'] ?? null) !== null;
        if (! empty($response['va_number'])) {
            $parts[] = 'Nomor VA: '.$response['va_number'];
        }
        if (! empty($response['va_bank'])) {
            $parts[] = 'Bank: '.$response['va_bank'];
        }
        if (! empty($response['qr_content'])) {
            $parts[] = 'QRIS tersedia di halaman pembayaran. Gunakan tombol "Lanjutkan pembayaran" untuk membuka halaman pembayaran lengkap.';
        }
        if ($parts === [] && $hasValidHostedUrl) {
            $parts[] = 'Gunakan tombol "Lanjutkan pembayaran" untuk membuka halaman pembayaran.';
        }

        return implode("\n", $parts);
    }

    /**
     * Fetch the authoritative state of a DOIT payment (GET /v1/payments/{id}).
     * Used for reconciliation when a webhook is lost or delayed.
     *
     * @return array{status: string, provider_reference: string, amount_cents: int, paid_at: ?string, hosted_url: ?string, qr_content: ?string, va_number: ?string, total_amount: int}
     */
    public function retrieve(string $providerId): array
    {
        $response = $this->client()->get('/v1/payments/'.$providerId)->throw()->json();

        return [
            'status' => (string) ($response['status'] ?? 'pending'),
            'provider_reference' => (string) ($response['reference'] ?? ''),
            'amount_cents' => (int) ($response['amount'] ?? 0) * 100,
            'paid_at' => $response['paid_at'] ?? null,
            'hosted_url' => $this->allowedHostedUrl($response['hosted_url'] ?? null),
            'qr_content' => $response['qr_content'] ?? null,
            'va_number' => $response['va_number'] ?? null,
            'total_amount' => (int) ($response['total_amount'] ?? $response['amount'] ?? 0) * 100,
        ];
    }

    /**
     * Safe connection/health probe for the admin CMS.
     *
     * Uses GET /v1/status (rail health, no payment is created) plus
     * GET /v1/methods. It never creates a payment and never returns raw
     * credentials. Returns a structured status for the UI.
     *
     * @return array{ok: bool, state: string, environment: string, message: string, methods: list<string>, rails_ok: ?bool, checked_at: string}
     */
    public function healthCheck(): array
    {
        $environment = self::environmentFromKey((string) config('payment.doit.api_key'));
        $checkedAt = now()->toIso8601String();

        if (! $this->isConfigured()) {
            return [
                'ok' => false,
                'state' => 'not_configured',
                'environment' => $environment,
                'message' => 'Kredensial DOIT.id belum lengkap di environment server.',
                'methods' => [],
                'rails_ok' => null,
                'checked_at' => $checkedAt,
            ];
        }

        if ($environment === 'unknown') {
            return [
                'ok' => false,
                'state' => 'config_incomplete',
                'environment' => $environment,
                'message' => 'Prefix API key DOIT.id tidak dikenali (harus pb_test_ atau pb_live_).',
                'methods' => [],
                'rails_ok' => null,
                'checked_at' => $checkedAt,
            ];
        }

        try {
            $statusResponse = $this->client()->get('/v1/status');
        } catch (\Throwable $exception) {
            Log::warning('DOIT health check gagal terhubung', ['error' => class_basename($exception)]);

            return [
                'ok' => false,
                'state' => 'connection_failed',
                'environment' => $environment,
                'message' => 'Tidak dapat terhubung ke API DOIT.id. Periksa base URL dan koneksi server.',
                'methods' => [],
                'rails_ok' => null,
                'checked_at' => $checkedAt,
            ];
        }

        if (in_array($statusResponse->status(), [401, 403], true)) {
            return [
                'ok' => false,
                'state' => 'connection_failed',
                'environment' => $environment,
                'message' => 'API key DOIT.id ditolak (HTTP '.$statusResponse->status().').',
                'methods' => [],
                'rails_ok' => null,
                'checked_at' => $checkedAt,
            ];
        }

        if (! $statusResponse->successful()) {
            return [
                'ok' => false,
                'state' => 'connection_failed',
                'environment' => $environment,
                'message' => 'API DOIT.id mengembalikan HTTP '.$statusResponse->status().'.',
                'methods' => [],
                'rails_ok' => null,
                'checked_at' => $checkedAt,
            ];
        }

        $railsOk = (bool) ($statusResponse->json('ok') ?? true);
        $environmentReported = (string) ($statusResponse->json('environment') ?? $environment);

        $methods = [];
        try {
            foreach ($this->methods() as $method) {
                if (($method['within_limits'] ?? true) !== true) {
                    continue;
                }
                $methods[] = (string) ($method['label'] ?? $method['code'] ?? 'Metode');
            }
        } catch (\Throwable) {
            // Methods availability is informational; a failure here doesn't
            // invalidate a successful connection probe.
        }

        $state = $environment === 'live' ? 'connected_live' : 'connected_sandbox';

        return [
            'ok' => true,
            'state' => $state,
            'environment' => $environmentReported,
            'message' => 'Terhubung ke DOIT.id ('.($environment === 'live' ? 'production' : 'sandbox').').',
            'methods' => array_values(array_unique($methods)),
            'rails_ok' => $railsOk,
            'checked_at' => $checkedAt,
        ];
    }

    /**
     * Verify and parse a DOIT webhook.
     *
     * DOIT signs every request with a PayBridge-Signature header:
     *   t=<unix>,v1=<hex hmac>
     * where v1 = HMAC-SHA256(secret, "<t>.<raw body>"). A stale `t` is rejected
     * to stop replays.
     */
    public function verifyWebhook(Request $request): array
    {
        $raw = $request->getContent();
        $header = (string) $request->header('PayBridge-Signature');
        parse_str(str_replace(',', '&', $header), $parts);
        $timestamp = $parts['t'] ?? '';
        $provided = $parts['v1'] ?? '';
        $secret = (string) config('payment.doit.webhook_secret');

        $expected = hash_hmac('sha256', $timestamp.'.'.$raw, $secret);

        if ($secret === '' || $timestamp === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            throw new DomainException('Signature webhook DOIT.id tidak valid.');
        }

        $tolerance = (int) config('payment.doit.webhook_tolerance_seconds', 300);
        if ($tolerance > 0 && abs(time() - (int) $timestamp) > $tolerance) {
            throw new DomainException('Timestamp webhook DOIT.id kedaluwarsa.');
        }

        $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $data = $payload['data'] ?? $payload;

        $eventType = strtolower((string) ($payload['type'] ?? ''));
        // For payment.* events the status is the suffix. Non-payment events
        // (webhook.test, payment.proof_uploaded, refund.*) are acknowledged
        // but are not treated as a payment status change.
        $status = match (true) {
            $eventType === 'webhook.test' => 'ignored',
            str_starts_with($eventType, 'refund.') => 'ignored',
            $eventType === 'payment.proof_uploaded' => 'ignored',
            str_starts_with($eventType, 'payment.') => substr($eventType, strlen('payment.')),
            default => strtolower((string) ($data['status'] ?? 'pending')),
        };

        return [
            'event_id' => $payload['id'] ?? null,
            'event_type' => $eventType !== '' ? $eventType : null,
            'provider_payment_id' => $data['id'] ?? null,
            'reference' => $data['reference'] ?? $data['merchant_order_id'] ?? $data['metadata']['order_number'] ?? '',
            'status' => $status,
            'amount_cents' => (int) ($data['amount'] ?? 0) * 100,
            'flags' => is_array($data['flags'] ?? null) ? $data['flags'] : [],
            'payload' => $payload,
        ];
    }
}
