<?php

namespace App\Services\Payment;

use App\Models\Payment;
use App\Support\Money;
use Illuminate\Http\Request;

/**
 * Local/testing only. Never used in production: the webhook signature check uses
 * the app key, so it cannot be trusted as a real provider integration.
 */
class MockPaymentGateway implements PaymentGateway
{
    public function create(Payment $payment): array
    {
        $reference = 'MOCK-'.bin2hex(random_bytes(8));
        $expiresAt = clone now();
        $expiresAt->addMinutes(15);

        return [
            'provider_reference' => $reference,
            'instructions' => sprintf(
                "Simulasi pembayaran (DEVELOPMENT)\nBank: %s\nNo Rekening: %s\nAtas Nama: %s\nTotal: %s\nBerlaku hingga %s",
                config('payment.mock.bank_name'),
                config('payment.mock.account_number'),
                config('payment.mock.account_holder'),
                Money::rupiah(Money::toCents($payment->amount)),
                $expiresAt->format('H:i:s')
            ),
            'expires_at' => $expiresAt,
            'metadata' => ['is_mock' => true],
        ];
    }

    public function verifyWebhook(Request $request): array
    {
        $signature = $request->header('X-Mock-Signature');
        if (! $signature) {
            throw new \DomainException('Signature mock webhook wajib disertakan.');
        }

        $expected = hash_hmac('sha256', $request->getContent(), config('app.key'));
        if (! hash_equals($signature, $expected)) {
            throw new \DomainException('Signature mock webhook tidak valid.');
        }

        $payload = json_decode($request->getContent(), true) ?? [];

        return [
            'event_id' => $payload['event_id'] ?? null,
            'reference' => $payload['reference'] ?? '',
            'status' => $payload['status'] ?? 'paid',
            'amount_cents' => Money::toCents($payload['amount'] ?? 0),
            'payload' => $payload,
        ];
    }
}
