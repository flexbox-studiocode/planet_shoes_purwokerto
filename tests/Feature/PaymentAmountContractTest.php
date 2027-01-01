<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\DoitPaymentGateway;
use App\Services\Payment\PaymentService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Locks the money contract between Order.grand_total (decimal rupiah),
 * Payment.amount (decimal rupiah) and the DOIT.id payload (whole rupiah).
 *
 * The regression this guards against: a DOIT payment request was reported
 * with Rp145.000 while the order page showed Rp2.995.000. Every layer must
 * agree on the same integer rupiah value.
 */
class PaymentAmountContractTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string}> */
    public static function rupiahAmountProvider(): array
    {
        return [
            'Rp1 (minimum)' => ['1.00'],
            'Rp145.000 (reported mismatch)' => ['145000.00'],
            'Rp800.000' => ['800000.00'],
            'Rp2.995.000 (reported order total)' => ['2995000.00'],
            'Rp10.000.000 (large)' => ['10000000.00'],
        ];
    }

    /**
     * @dataProvider rupiahAmountProvider
     */
    #[DataProvider('rupiahAmountProvider')]
    public function test_doit_payload_amount_matches_order_grand_total_in_integer_rupiah(string $grandTotal): void
    {
        $order = $this->makeOrder($grandTotal);

        config([
            'payment.doit.enabled' => true,
            'payment.doit.allow_new_payments' => true,
            'payment.doit.api_key' => 'pb_test_amount_contract',
            'payment.doit.base_url' => 'https://doit.example.test',
        ]);

        Http::fake([
            'https://doit.example.test/v1/methods*' => Http::response([
                'data' => [
                    ['code' => 'QRIS', 'label' => 'QRIS', 'rail' => 'qris', 'within_limits' => true],
                ],
            ], 200),
            'https://doit.example.test/v1/payments' => Http::response([
                'id' => 'pay_contract_1',
                'reference' => $order->order_number.'-1',
                'status' => 'pending',
                'amount' => (int) $grandTotal,
            ], 200),
        ]);

        $payment = app(PaymentService::class)->start($order, 'doit_qris');

        $expectedRupiah = (int) (Money::toCents($grandTotal) / 100);

        Http::assertSent(function (Request $request) use ($expectedRupiah): bool {
            return $request->url() === 'https://doit.example.test/v1/payments'
                && (int) ($request->data()['amount'] ?? -1) === $expectedRupiah;
        });

        $this->assertSame(Money::toCents($grandTotal), Money::toCents($payment->amount));
        $this->assertSame($grandTotal, (string) $payment->amount);
    }

    public function test_doit_webhook_amount_must_match_payment_amount_in_cents(): void
    {
        config([
            'payment.doit.enabled' => true,
            'payment.doit.webhook_secret' => 'doit-amount-secret',
            'payment.doit.webhook_tolerance_seconds' => 300,
        ]);

        $order = $this->makeOrder('2995000.00');
        $payment = Payment::create([
            'order_id' => $order->id,
            'provider' => 'doit',
            'method' => 'doit_qris',
            'provider_reference' => $order->order_number.'-1',
            'amount' => '2995000.00',
            'currency' => 'IDR',
            'status' => PaymentStatus::Pending,
        ]);

        // A tampered webhook claiming Rp145.000 must NOT mark the order paid.
        $this->sendDoitWebhook([
            'id' => 'evt-amount-mismatch',
            'type' => 'payment.paid',
            'data' => [
                'id' => 'pay_contract_mismatch',
                'reference' => $order->order_number.'-1',
                'amount' => 145000,
            ],
        ])->assertOk();

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
        $this->assertSame('amount_mismatch', $payment->notifications()->first()->processing_status);

        // The correct full amount is accepted.
        $this->sendDoitWebhook([
            'id' => 'evt-amount-correct',
            'type' => 'payment.paid',
            'data' => [
                'id' => 'pay_contract_correct',
                'reference' => $order->order_number.'-1',
                'amount' => 2995000,
            ],
        ])->assertOk();

        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
    }

    public function test_doit_retrieve_amount_is_converted_to_cents_consistently(): void
    {
        config([
            'payment.doit.api_key' => 'pb_test_amount_contract',
            'payment.doit.base_url' => 'https://doit.example.test',
        ]);

        Http::fake([
            'https://doit.example.test/v1/payments/pay_contract_1' => Http::response([
                'status' => 'paid',
                'reference' => 'PS-1',
                'amount' => 2995000,
            ], 200),
        ]);

        $result = app(DoitPaymentGateway::class)->retrieve('pay_contract_1');

        $this->assertSame(299500000, $result['amount_cents']);
        $this->assertSame(Money::toCents('2995000.00'), $result['amount_cents']);
    }

    private function makeOrder(string $grandTotal): Order
    {
        return Order::create([
            'order_number' => 'PS-AMT-'.uniqid(),
            'access_token' => uniqid('token', true),
            'recipient_name' => 'Pembeli Uji',
            'recipient_phone' => '081200000000',
            'address' => 'Jalan Uji 1',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'subtotal' => $grandTotal,
            'discount_total' => '0.00',
            'shipping_cost' => '0.00',
            'grand_total' => $grandTotal,
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
            'placed_at' => now(),
        ]);
    }

    private function sendDoitWebhook(array $payload)
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $ts = (string) time();
        $sig = hash_hmac('sha256', $ts.'.'.$body, 'doit-amount-secret');

        return $this->call(
            'POST',
            route('webhooks.payment', ['provider' => 'doit']),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_PAYBRIDGE_SIGNATURE' => "t={$ts},v1={$sig}",
            ],
            $body
        );
    }
}
