<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentNotification;
use App\Services\Payment\PaymentService;
use Tests\TestCase;

/**
 * Regression for DOIT.id webhook verification hardening:
 *  - signature is HMAC-SHA256 over "<t>.<raw body>" (PayBridge-Signature),
 *  - tampering, stale timestamps and malformed payloads are rejected with 400,
 *  - a currency other than IDR is recorded but never marks the payment paid,
 *  - the raw body is what the signature covers (not the parsed array).
 */
class PaymentWebhookSignatureTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payment.doit.enabled' => true,
            'payment.doit.api_key' => 'pb_test_signature_key',
            'payment.doit.base_url' => 'https://doit.example.test',
            'payment.doit.webhook_secret' => 'doit-signature-secret',
            'payment.doit.webhook_tolerance_seconds' => 300,
        ]);
    }

    private function order(): Order
    {
        return Order::create([
            'order_number' => 'PS-SIG-'.uniqid(),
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

    private function payment(Order $order, array $overrides = []): Payment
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

    private function callWebhook(string $body, ?string $signature)
    {
        $server = ['CONTENT_TYPE' => 'application/json'];

        if ($signature !== null) {
            $server['HTTP_PAYBRIDGE_SIGNATURE'] = $signature;
        }

        return $this->call(
            'POST',
            route('webhooks.payment', ['provider' => 'doit']),
            [],
            [],
            [],
            $server,
            $body,
        );
    }

    private function sign(string $body, ?int $timestamp = null): string
    {
        $ts = (string) ($timestamp ?? time());

        return 't='.$ts.',v1='.hash_hmac('sha256', $ts.'.'.$body, 'doit-signature-secret');
    }

    public function test_valid_signature_with_uppercase_hex_is_accepted(): void
    {
        $order = $this->order();
        $payment = $this->payment($order);

        $body = json_encode([
            'id' => 'evt-upper-1',
            'type' => 'payment.paid',
            'data' => ['id' => 'pay_upper', 'reference' => $payment->provider_reference, 'amount' => 500000],
        ], JSON_THROW_ON_ERROR);

        $ts = (string) time();
        $signature = 't='.$ts.',v1='.strtoupper(hash_hmac('sha256', $ts.'.'.$body, 'doit-signature-secret'));

        $this->callWebhook($body, $signature)->assertOk();

        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
    }

    public function test_tampered_body_is_rejected_with_400_and_no_state_change(): void
    {
        $order = $this->order();
        $payment = $this->payment($order);

        $body = json_encode([
            'id' => 'evt-tamper-1',
            'type' => 'payment.paid',
            'data' => ['id' => 'pay_tamper', 'reference' => $payment->provider_reference, 'amount' => 500000],
        ], JSON_THROW_ON_ERROR);

        // Sign the body, then change its content before sending it.
        $signature = $this->sign($body);

        $this->callWebhook(str_replace('500000', '500001', $body), $signature)
            ->assertStatus(400);

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertNull(PaymentNotification::query()->where('provider_event_id', 'evt-tamper-1')->first());
    }

    public function test_stale_timestamp_is_rejected(): void
    {
        $order = $this->order();
        $payment = $this->payment($order);

        $body = json_encode([
            'id' => 'evt-stale-1',
            'type' => 'payment.paid',
            'data' => ['id' => 'pay_stale', 'reference' => $payment->provider_reference, 'amount' => 500000],
        ], JSON_THROW_ON_ERROR);

        $this->callWebhook($body, $this->sign($body, time() - 3600))->assertStatus(400);

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
    }

    public function test_missing_signature_header_is_rejected(): void
    {
        $this->callWebhook('{"id":"evt-nohdr","type":"payment.paid"}', null)->assertStatus(400);
    }

    public function test_non_json_payload_is_rejected_without_a_500(): void
    {
        $body = 'not-json-at-all';

        $this->callWebhook($body, $this->sign($body))->assertStatus(400);
    }

    public function test_non_idr_currency_is_recorded_but_never_marks_paid(): void
    {
        $order = $this->order();
        $payment = $this->payment($order);

        $body = json_encode([
            'id' => 'evt-usd-1',
            'type' => 'payment.paid',
            'data' => [
                'id' => 'pay_usd',
                'reference' => $payment->provider_reference,
                'amount' => 500000,
                'currency' => 'USD',
            ],
        ], JSON_THROW_ON_ERROR);

        $this->callWebhook($body, $this->sign($body))->assertOk();

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);

        $notification = PaymentNotification::query()->where('provider_event_id', 'evt-usd-1')->first();
        $this->assertNotNull($notification);
        $this->assertSame('currency_mismatch', $notification->processing_status);
    }

    public function test_unknown_event_type_is_acknowledged_and_logged(): void
    {
        $order = $this->order();
        $payment = $this->payment($order);

        $body = json_encode([
            'id' => 'evt-unknown-1',
            'type' => 'payment.something_new',
            'data' => [
                'id' => 'pay_unknown',
                'reference' => $payment->provider_reference,
                'amount' => 500000,
            ],
        ], JSON_THROW_ON_ERROR);

        $this->callWebhook($body, $this->sign($body))->assertOk();

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);

        $notification = PaymentNotification::query()->where('provider_event_id', 'evt-unknown-1')->first();
        $this->assertNotNull($notification);
        $this->assertSame('unknown_event', $notification->processing_status);
    }

    public function test_amount_mismatch_never_marks_paid(): void
    {
        $order = $this->order();
        $payment = $this->payment($order);

        $body = json_encode([
            'id' => 'evt-amount-1',
            'type' => 'payment.paid',
            'data' => [
                'id' => 'pay_amount',
                'reference' => $payment->provider_reference,
                'amount' => 145000, // wrong amount (the reported regression)
            ],
        ], JSON_THROW_ON_ERROR);

        $this->callWebhook($body, $this->sign($body))->assertOk();

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame('amount_mismatch', PaymentNotification::query()->where('provider_event_id', 'evt-amount-1')->value('processing_status'));
    }

    public function test_amount_can_be_sent_as_decimal_string(): void
    {
        $order = $this->order();
        $payment = $this->payment($order);

        $body = json_encode([
            'id' => 'evt-decimal-1',
            'type' => 'payment.paid',
            'data' => [
                'id' => 'pay_decimal',
                'reference' => $payment->provider_reference,
                'amount' => '500000.00',
            ],
        ], JSON_THROW_ON_ERROR);

        $this->callWebhook($body, $this->sign($body))->assertOk();

        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
    }

    public function test_reference_from_metadata_order_number_still_matches_payment(): void
    {
        $order = $this->order();
        $payment = $this->payment($order);

        $body = json_encode([
            'id' => 'evt-meta-1',
            'type' => 'payment.paid',
            'data' => [
                'id' => 'pay_meta',
                // no top-level reference → fall back to metadata.order_number
                'metadata' => ['order_number' => $payment->provider_reference],
                'amount' => 500000,
            ],
        ], JSON_THROW_ON_ERROR);

        $this->callWebhook($body, $this->sign($body))->assertOk();

        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
    }

    public function test_semicolon_separated_signature_header_is_accepted(): void
    {
        $order = $this->order();
        $payment = $this->payment($order);

        $body = json_encode([
            'id' => 'evt-semi-1',
            'type' => 'payment.paid',
            'data' => ['id' => 'pay_semi', 'reference' => $payment->provider_reference, 'amount' => 500000],
        ], JSON_THROW_ON_ERROR);

        $ts = (string) time();
        $sig = hash_hmac('sha256', $ts.'.'.$body, 'doit-signature-secret');

        $this->callWebhook($body, 't='.$ts.';v1='.$sig)->assertOk();

        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
    }
}
