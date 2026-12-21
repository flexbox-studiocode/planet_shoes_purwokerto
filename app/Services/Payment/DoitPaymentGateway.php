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
    private function client(): PendingRequest
    {
        $key = (string) config('payment.doit.api_key');
        if ($key === '' || ! str_starts_with($key, 'pb_test_')) {
            throw new RuntimeException('DOIT.id sandbox API key belum dikonfigurasi.');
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
        $reference = $order->order_number;
        $idempotency = 'payment-'.$payment->id;
        $payload = [
            'amount' => intdiv(Money::toCents($payment->amount), 100),
            'rail' => $rail,
            'reference' => $reference,
            'expires_in' => $rail === 'qris' ? 3600 : 86400,
            ...($vaBank ? ['va_bank' => $vaBank] : []),
            'return_url' => route('order.status', $order),
            'customer' => ['name' => $order->recipient_name, 'phone' => $order->recipient_phone],
            'metadata' => ['order_number' => $reference, 'payment_id' => $payment->id],
        ];

        $response = $this->client()->withHeaders(['Idempotency-Key' => $idempotency])
            ->post('/v1/payments', $payload)->throw()->json();

        return [
            'provider_reference' => (string) ($response['reference'] ?? $reference),
            'instructions' => $this->instructions($response),
            'expires_at' => $response['expires_at'] ?? null,
            'metadata' => [
                'doit_payment_id' => $response['id'] ?? null,
                'hosted_url' => $response['hosted_url'] ?? null,
                'qr_content' => $response['qr_content'] ?? null,
                'va_number' => $response['va_number'] ?? null,
                'va_bank' => $response['va_bank'] ?? null,
                'fee_amount' => $response['fee_amount'] ?? null,
                'total_amount' => $response['total_amount'] ?? null,
                'rail' => $response['rail'] ?? $rail,
            ],
        ];
    }

    private function instructions(array $response): string
    {
        $parts = [];
        if (! empty($response['hosted_url'])) {
            $parts[] = 'Bayar melalui: <a href="'.$response['hosted_url'].'" target="_blank" rel="noopener">hosted_url DOIT.id</a>';
        }
        if (! empty($response['va_number'])) {
            $parts[] = 'Nomor VA: '.$response['va_number'];
        }
        if (! empty($response['va_bank'])) {
            $parts[] = 'Bank: '.$response['va_bank'];
        }
        if (! empty($response['qr_content'])) {
            $parts[] = 'QRIS tersedia di halaman pembayaran hosted. <small>Gunakan tombol "Bayar Sekarang" untuk membuka halaman pembayaran lengkap.</small>';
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
            'hosted_url' => $response['hosted_url'] ?? null,
            'qr_content' => $response['qr_content'] ?? null,
            'va_number' => $response['va_number'] ?? null,
            'total_amount' => (int) ($response['total_amount'] ?? $response['amount'] ?? 0) * 100,
        ];
    }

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

        if ($timestamp !== '' && abs(time() - (int) $timestamp) > 300) {
            throw new DomainException('Timestamp webhook DOIT.id kedaluwarsa.');
        }

        $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $data = $payload['data'] ?? $payload;
        $status = strtolower((string) ($payload['type'] ?? $data['status'] ?? 'pending'));
        $status = str_replace('payment.', '', $status);

        return [
            'event_id' => $payload['id'] ?? null,
            'reference' => $data['reference'] ?? $data['merchant_order_id'] ?? $data['metadata']['order_number'] ?? '',
            'status' => $status,
            'amount_cents' => (int) ($data['amount'] ?? 0) * 100,
            'payload' => $payload,
        ];
    }
}