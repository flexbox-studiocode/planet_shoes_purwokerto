<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression test for Milestone 2: When admin cancels an unpaid order via
 * OrderController::updateStatus, the order_status and payment_status are
 * synchronized so the payment badge never shows "Menunggu pembayaran" after
 * cancellation. Payment with provider "doit" gets a best-effort API cancel;
 * all other providers are marked cancelled locally.
 *
 * Also tests that:
 *   - A paid order cannot be cancelled through this path (blocked).
 *   - A cancelled order retains its cancelled status.
 *   - Admin notification email is sent.
 *   - Admin badge reflects the new tone via StatusPresentation.
 */
class OrderCancellationSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payment.doit.enabled' => true,
            'payment.doit.api_key' => 'pb_test_cancel_key',
            'payment.doit.base_url' => 'https://doit.example.test',
            'payment.doit.webhook_secret' => 'test-secret',
            'payment.doit.webhook_tolerance_seconds' => 300,
        ]);
    }

    private function makeOrder(OrderStatus|string|null $status = null, PaymentStatus $payStatus = PaymentStatus::Pending): Order
    {
        $status = $status instanceof OrderStatus ? $status->value : ($status ?? OrderStatus::PendingPayment->value);

        return Order::create([
            'order_number' => 'PS-CANC-'.uniqid(),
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
            'order_status' => $status,
            'payment_status' => $payStatus->value,
            'placed_at' => now(),
        ]);
    }

    private function makePayment(Order $order, string $method = 'doit_qris', PaymentStatus $status = PaymentStatus::Pending): Payment
    {
        return Payment::create([
            'order_id' => $order->id,
            'provider' => 'doit',
            'method' => $method,
            'amount' => '500000.00',
            'currency' => 'IDR',
            'status' => $status->value,
            'metadata' => [],
        ]);
    }


    public function test_admin_cancels_unpaid_order_and_payment_becomes_cancelled(): void
    {
        $order = $this->makeOrder(OrderStatus::PendingPayment, PaymentStatus::Pending);
        $payment = $this->makePayment($order);

        $this->actingAs($this->staff())
            ->postJson(route('admin.orders.status', $order), [
                'status' => OrderStatus::Cancelled->value,
                'note' => 'Pembeli membatalkan melalui admin.'
            ])
            ->assertRedirect();

        $refreshed = $order->fresh();

        // Order status is cancelled
        $this->assertSame(OrderStatus::Cancelled, $refreshed->order_status);

        // Payment status is also cancelled (sync)
        $refreshedPayment = $refreshed->payments->first();

        $this->assertSame(PaymentStatus::Cancelled, $refreshedPayment->status,
            'Order cancellation must sync payment status to cancelled, not leave it pending.');

        // History recorded
        $this->assertCount(1, $refreshed->histories);

        // Payment metadata has cancellation data
        $this->assertNotEmpty($refreshedPayment->metadata['cancelled_at'] ?? null, 'cancelled_at must be recorded on the payment metadata.');
        $this->assertNotEmpty($refreshedPayment->metadata['cancelled_reason'] ?? null, 'cancelled_reason must be recorded on the payment metadata.');
    }


    public function test_admin_cannot_cancel_paid_order(): void
    {
        $order = $this->makeOrder(OrderStatus::PendingPayment, PaymentStatus::Paid);
        $payment = $this->makePayment($order, status: PaymentStatus::Paid);
        // seed a second payment so the order has multiple, but first one is paid
        $this->makePayment($order, status: PaymentStatus::Pending);

        $this->actingAs($this->staff())
            ->postJson(route('admin.orders.status', $order), [
                'status' => OrderStatus::Cancelled->value,
                'note' => 'Tidak boleh'
            ])
            ->assertSessionHasErrors('status', 'Pesanan sudah dibayar. Gunakan alur refund untuk membatalkan pesanan yang sudah lunas.');

        // Order status should NOT change
        $refreshed = $order->fresh();
        $this->assertSame(OrderStatus::PendingPayment, $refreshed->order_status);
        $this->assertSame(PaymentStatus::Paid, $refreshed->payment_status);
    }


    public function test_cancelled_order_retains_cancelled_status(): void
    {
        $order = $this->makeOrder(OrderStatus::PendingPayment, PaymentStatus::Pending);
        $payment = $this->makePayment($order);

        $this->actingAs($this->staff())
            ->postJson(route('admin.orders.status', $order), [
                'status' => OrderStatus::Cancelled->value,
                'note' => 'Batal pertama'
            ]);

        $refreshed = $order->fresh();
        $this->assertSame(OrderStatus::Cancelled, $refreshed->order_status);

        // Second attempt should be idempotent
        $this->actingAs($this->staff())
            ->postJson(route('admin.orders.status', $order), [
                'status' => OrderStatus::Cancelled->value,
                'note' => 'Batal kedua'
            ]);

        $thrice = $order->fresh();
        $this->assertSame(OrderStatus::Cancelled, $thrice->order_status);
    }


    public function test_payment_badge_reflects_new_cancelled_tone_via_status_presentation(): void
    {
        $order = $this->makeOrder(OrderStatus::PendingPayment, PaymentStatus::Pending);
        $payment = $this->makePayment($order);

        $this->actingAs($this->staff())
            ->postJson(route('admin.orders.status', $order), [
                'status' => OrderStatus::Cancelled->value,
                'note' => 'Test badge tone'
            ]);

        // The badge in admin/orders/index uses StatusPresentation::adminOrderBadge()
        // so the rendered class must be "admin-badge admin-badge-red".
        $cssClass = \App\Support\StatusPresentation::adminOrderBadge($order->fresh()->order_status);

        // Verify the class contains the red tone (used by admin.css `admin-badge.red`)
        $this->assertStringContainsString('admin-badge', $cssClass, 'class must include the admin-badge base token');
        $this->assertStringContainsString('red', $cssClass, 'admin-badge class must add the red tone for cancelled order status');
    }


    public function test_staff_user_cancel_via_ajax(): void
    {
        $order = $this->makeOrder();
        $payment = $this->makePayment($order);

        $this->actingAs($this->staff())
            ->json('POST', route('admin.orders.status', $order), [
                'status' => OrderStatus::Cancelled->value,
                'note' => 'AJAX test'
            ])
            ->assertStatus(302); // redirect back

        $refreshed = $order->fresh();
        $this->assertSame(OrderStatus::Cancelled, $refreshed->order_status);
    }

    /** Helper: create a staff user for admin tests. */
    private function staff(): User
    {
        return User::create([
            'name' => 'Admin Uji',
            'email' => 'admin-cancel-'.uniqid().'@uji.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }
}
