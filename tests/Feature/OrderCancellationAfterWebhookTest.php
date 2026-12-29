<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Tests\TestCase;

/**
 * Milestone 4 — a DOIT `payment.expired` webhook that arrives AFTER the order
 * was cancelled locally must be treated as stale: it must not downgrade the
 * payment's Cancelled status, must not resurrect the order, and must not send
 * a confusing "kedaluwarsa" email. A late `paid` is still reconciled
 * elsewhere (see PaymentWebhookReconciliationTest).
 */
class OrderCancellationAfterWebhookTest extends TestCase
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
            'order_number' => 'PS-CANC-WEB-'.uniqid(),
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
            'order_status' => OrderStatus::Cancelled,
            'payment_status' => PaymentStatus::Cancelled,
            'placed_at' => now(),
        ]);
    }

    public function test_expired_webhook_after_local_cancel_is_stale(): void
    {
        $order = $this->makeOrder();
        $payment = Payment::create([
            'order_id' => $order->id,
            'provider' => 'doit',
            'method' => 'doit_qris',
            'provider_reference' => 'PS-CANC-WEB-REF-'.uniqid(),
            'amount' => '500000.00',
            'currency' => 'IDR',
            'status' => PaymentStatus::Cancelled,
        ]);

        $body = json_encode([
            'id' => 'evt-expired-'.uniqid(),
            'type' => 'payment.expired',
            'data' => [
                'id' => 'pay-expired-'.uniqid(),
                'reference' => $payment->provider_reference,
                'amount' => 500000,
                'currency' => 'IDR',
            ],
        ]);
        $ts = (string) time();
        $sig = hash_hmac('sha256', $ts.'.'.$body, 'doit-webhook-secret');

        $this->call(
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
        )->assertOk();

        $freshPayment = $payment->fresh();
        $this->assertSame(PaymentStatus::Cancelled, $freshPayment->status,
            'Expired webhook after local cancel must not downgrade Cancelled to Expired');

        $freshOrder = $order->fresh();
        $this->assertSame(OrderStatus::Cancelled, $freshOrder->order_status,
            'Order must remain Cancelled');

        $notif = $freshPayment->notifications()->latest('id')->first();
        $this->assertNotNull($notif);
        $this->assertSame('stale', $notif->processing_status);
    }
}
