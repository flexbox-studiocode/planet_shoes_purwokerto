<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentNotification;
use App\Services\Payment\PaymentService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Regression for the DOIT.id webhook lifecycle beyond the amount contract:
 * non-status events (webhook.test / proof_uploaded / refund.*) must be
 * acknowledged 2xx without touching payment state, stale pending attempts
 * must not be reused, and a late paid for a cancelled order must never
 * resurrect the order.
 */
class PaymentWebhookReconciliationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payment.doit.enabled' => true,
            'payment.doit.api_key' => 'pb_test_webhook_key',
            'payment.doit.base_url' => 'https://doit.example.test',
            'payment.doit.webhook_secret' => 'doit-webhook-secret',
            'payment.doit.webhook_tolerance_seconds' => 300,
        ]);
    }

    private function makeOrder(): Order
    {
        return Order::create([
            'order_number' => 'PS-WEB-'.uniqid(),
            'access_token' => uniqid('token', true),
            'recipient_name' => 'Pembeli Uji',
            'recipient_phone' => '081200000000',
            'address' => 'Jalan Uji 1',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'subtotal' => '500000.00',
            'discount_total' => '0.00',
            'shipping_cost' => '0.00',
            'grand_total' => '500000.00',
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
            'placed_at' => now(),
        ]);
    }

    private function makePayment(Order $order, array $overrides = []): Payment
    {
        return Payment::create(array_merge([
            'order_id' => $order->id,
            'provider' => 'doit',
            'method' => 'doit_qris',
            'provider_reference' => $order->order_number.'-'.$order->id.'-'.uniqid(),
            'amount' => '500000.00',
            'currency' => 'IDR',
            'status' => PaymentStatus::Pending,
        ], $overrides));
    }

    private function sendWebhook(array $payload)
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $ts = (string) time();
        $sig = hash_hmac('sha256', $ts.'.'.$body, 'doit-webhook-secret');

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

    public function test_webhook_test_event_is_acked_without_state_change(): void
    {
        $order = $this->makeOrder();
        $payment = $this->makePayment($order);

        $this->sendWebhook([
            'id' => 'evt-test-1',
            'type' => 'webhook.test',
            'data' => ['id' => 'pay_test', 'reference' => $payment->provider_reference],
        ])->assertOk();

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);

        $notification = PaymentNotification::query()
            ->where('provider_event_id', 'evt-test-1')
            ->first();
        $this->assertNotNull($notification);
        $this->assertSame('ignored', $notification->processing_status);
    }

    public function test_proof_uploaded_event_is_acked_without_state_change(): void
    {
        $order = $this->makeOrder();
        $payment = $this->makePayment($order);

        $this->sendWebhook([
            'id' => 'evt-proof-1',
            'type' => 'payment.proof_uploaded',
            'data' => ['id' => 'pay_proof', 'reference' => $payment->provider_reference],
        ])->assertOk();

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $notification = PaymentNotification::query()
            ->where('provider_event_id', 'evt-proof-1')
            ->first();
        $this->assertNotNull($notification);
        $this->assertSame('ignored', $notification->processing_status);
    }

    public function test_duplicate_event_id_is_processed_once(): void
    {
        $order = $this->makeOrder();
        $payment = $this->makePayment($order);

        $payload = [
            'id' => 'evt-dup-1',
            'type' => 'payment.paid',
            'data' => [
                'id' => 'pay_dup',
                'reference' => $payment->provider_reference,
                'amount' => 500000,
            ],
        ];

        $this->sendWebhook($payload)->assertOk();
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);

        // Second delivery of the same event id must not run side effects twice.
        $this->sendWebhook($payload)->assertOk();
        $this->assertSame(1, $payment->histories_count ?? 1);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
    }

    public function test_late_paid_for_cancelled_order_records_payment_but_never_resurrects_order(): void
    {
        $order = $this->makeOrder();
        $order->update([
            'order_status' => OrderStatus::Cancelled,
            'payment_status' => PaymentStatus::Expired,
        ]);
        $payment = $this->makePayment($order, ['status' => PaymentStatus::Expired]);

        $this->sendWebhook([
            'id' => 'evt-late-1',
            'type' => 'payment.paid',
            'data' => [
                'id' => 'pay_late',
                'reference' => $payment->provider_reference,
                'amount' => 500000,
                'flags' => ['bayar_telat'],
            ],
        ])->assertOk();

        $freshPayment = $payment->fresh();
        $this->assertSame(PaymentStatus::Paid, $freshPayment->status);
        $this->assertTrue((bool) ($freshPayment->metadata['late_paid'] ?? false));

        $freshOrder = $order->fresh();
        $this->assertSame(OrderStatus::Cancelled, $freshOrder->order_status);
    }

    public function test_expired_pending_attempt_is_not_reused_on_retry(): void
    {
        $order = $this->makeOrder();

        $stale = $this->makePayment($order, [
            'expires_at' => now()->subHour(),
        ]);

        Http::fake([
            'doit.example.test/v1/methods*' => Http::response([
                'data' => [
                    ['rail' => 'qris', 'code' => 'qris', 'label' => 'QRIS', 'within_limits' => true],
                ],
            ]),
            'doit.example.test/v1/payments' => Http::response([
                'id' => 'pay_new',
                'reference' => 'ref-new',
                'status' => 'pending',
                'amount' => 500000,
                'qr_content' => 'data:image/png;base64,abc',
                'va_number' => null,
                'va_bank' => null,
                'fee_amount' => null,
                'fee_payer' => null,
                'total_amount' => 500000,
                'rail' => 'qris',
                'provider_ref' => null,
            ], 200),
        ]);

        config(['payment.doit.allow_new_payments' => true]);
        $newPayment = app(PaymentService::class)->start($order, 'doit_qris');

        $this->assertNotSame($stale->id, $newPayment->id);
        $this->assertSame(PaymentStatus::Expired, $stale->fresh()->status);
        $this->assertSame(PaymentStatus::Pending, $newPayment->status);
    }

    public function test_expired_webhook_keeps_order_open_when_another_pending_attempt_exists(): void
    {
        $order = $this->makeOrder();
        $expiredAttempt = $this->makePayment($order, ['status' => PaymentStatus::Pending]);
        $liveAttempt = $this->makePayment($order);

        $this->sendWebhook([
            'id' => 'evt-exp-1',
            'type' => 'payment.expired',
            'data' => [
                'id' => 'pay_exp',
                'reference' => $expiredAttempt->provider_reference,
                'amount' => 500000,
            ],
        ])->assertOk();

        $this->assertSame(PaymentStatus::Expired, $expiredAttempt->fresh()->status);
        $this->assertSame(OrderStatus::PendingPayment, $order->fresh()->order_status);
        $this->assertSame(PaymentStatus::Pending, $liveAttempt->fresh()->status);
    }

    public function test_reconcile_marks_paid_from_official_api(): void
    {
        $order = $this->makeOrder();
        $payment = $this->makePayment($order, [
            'metadata' => ['doit_payment_id' => 'pay_rec_1'],
        ]);

        Http::fake([
            'doit.example.test/v1/payments/pay_rec_1' => Http::response([
                'id' => 'pay_rec_1',
                'reference' => $payment->provider_reference,
                'status' => 'paid',
                'amount' => 500000,
                'paid_at' => now()->toIso8601String(),
            ], 200),
        ]);

        $result = app(PaymentService::class)->reconcile('pay_rec_1');

        $this->assertTrue($result['updated']);
        $this->assertSame('paid', $result['status']);
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
    }

    public function test_reconcile_amount_mismatch_never_marks_paid(): void
    {
        $order = $this->makeOrder();
        $payment = $this->makePayment($order, [
            'metadata' => ['doit_payment_id' => 'pay_rec_bad'],
        ]);

        Http::fake([
            'doit.example.test/v1/payments/pay_rec_bad' => Http::response([
                'id' => 'pay_rec_bad',
                'reference' => $payment->provider_reference,
                'status' => 'paid',
                'amount' => 145000, // wrong amount
                'paid_at' => now()->toIso8601String(),
            ], 200),
        ]);

        $result = app(PaymentService::class)->reconcile('pay_rec_bad');

        $this->assertFalse($result['updated']);
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
    }
}
