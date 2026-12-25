<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\SendTransactionalEmail;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use App\Services\Mail\BrevoMailService;
use App\Services\Mail\OrderEmailNotifier;
use App\Services\Payment\PaymentService;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OrderNotificationEmailTest extends TestCase
{
    private $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCheckoutRegions();

        config([
            'shipping.provider' => 'mock',
            'payment.manual.bank_name' => 'Bank Uji',
            'payment.manual.account_number' => '1234567890',
            'payment.manual.account_holder' => 'Planet Shoes Uji',
        ]);

        $category = Category::create(['name' => 'Sepatu Running', 'slug' => 'sepatu-running', 'is_active' => true]);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Sepatu Uji', 'slug' => 'sepatu-uji', 'status' => 'active']);
        $this->variant = $product->variants()->create(['sku' => 'UJI-42', 'size' => '42', 'color' => 'Hitam', 'price' => '500000.00', 'is_active' => true]);
        app(InventoryService::class)->adjust($this->variant, 5, InventoryMovementType::InitialStock);
    }

    private function customer(): Customer
    {
        return Customer::create([
            'name' => 'Pembeli Uji',
            'email' => 'pembeli@example.test',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    private function order(Customer $customer): Order
    {
        $order = Order::create([
            'customer_id' => $customer->id,
            'order_number' => 'PS-MAIL-'.uniqid(),
            'access_token' => uniqid('token', true),
            'recipient_name' => 'Pembeli Uji',
            'recipient_phone' => '081200000000',
            'address' => 'Jalan Uji 1',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'subtotal' => '1000000.00',
            'discount_total' => 0,
            'shipping_cost' => 0,
            'grand_total' => '1000000.00',
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
            'placed_at' => now(),
        ]);

        $order->items()->create([
            'product_variant_id' => $this->variant->id,
            'product_name' => 'Sepatu Uji',
            'sku' => $this->variant->sku,
            'variant_size' => '42',
            'unit_price' => '500000.00',
            'quantity' => 2,
            'line_total' => '1000000.00',
        ]);

        return $order;
    }

    private function checkoutPayload(string $cartToken, string $checkoutToken): array
    {
        $rates = $this->postJson(route('checkout.shipping-rates'), [
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'address' => 'Jalan Uji 1',
        ])->assertOk()->json('rates');

        return [
            'checkout_token' => $checkoutToken,
            'terms' => '1',
            'recipient_name' => 'Pembeli Uji',
            'recipient_phone' => '081200000000',
            'address' => 'Jalan Uji 1',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'shipping_service' => $rates[0]['service'],
        ];
    }

    public function test_logged_in_checkout_queues_order_created_email(): void
    {
        Queue::fake();
        $customer = $this->customer();

        $cart = Cart::create(['token' => 'cart-token', 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);
        $this->withSession(['guest_cart_token' => 'cart-token', 'checkout_token' => 'checkout-token']);

        $this->actingAs($customer, 'customer')
            ->post(route('checkout.store'), $this->checkoutPayload('cart-token', 'checkout-token'))
            ->assertRedirect();

        Queue::assertPushed(SendTransactionalEmail::class, fn (SendTransactionalEmail $job) => $job->template === 'order-created'
            && $job->toEmail === 'pembeli@example.test'
            && $job->data['orderNumber'] === Order::query()->sole()->order_number);
    }

    public function test_guest_checkout_queues_no_email(): void
    {
        Queue::fake();

        $cart = Cart::create(['token' => 'cart-token', 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);
        $this->withSession(['guest_cart_token' => 'cart-token', 'checkout_token' => 'checkout-token']);

        // Guest checkout is no longer offered: checkout requires a signed-in,
        // verified customer, so an unauthenticated POST is redirected to login
        // (JSON callers receive 401) and no order or email is produced.
        $this->postJson(route('checkout.shipping-rates'), [
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'address' => 'Jalan Uji 1',
        ])->assertStatus(401);

        $this->postJson(route('checkout.store'), [
            'checkout_token' => 'checkout-token',
            'terms' => '1',
            'recipient_name' => 'Pembeli Uji',
            'recipient_phone' => '081200000000',
            'address' => 'Jalan Uji 1',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'shipping_service' => 'mock:reg',
        ])->assertStatus(401);

        Queue::assertNotPushed(SendTransactionalEmail::class);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_manual_approval_queues_payment_success_email(): void
    {
        Queue::fake();
        $customer = $this->customer();
        $order = $this->order($customer);

        $payment = app(PaymentService::class)->start($order, 'manual');
        $admin = User::create(['name' => 'Admin Uji', 'email' => 'admin@uji.test', 'password' => 'password', 'role' => User::ROLE_ADMIN, 'is_active' => true]);

        app(PaymentService::class)->approveManual($payment, $admin);

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        Queue::assertPushed(SendTransactionalEmail::class, fn (SendTransactionalEmail $job) => $job->template === 'payment-success'
            && $job->toEmail === 'pembeli@example.test');
    }

    public function test_manual_rejection_queues_payment_failed_email(): void
    {
        Queue::fake();
        $customer = $this->customer();
        $order = $this->order($customer);

        $payment = app(PaymentService::class)->start($order, 'manual');
        $admin = User::create(['name' => 'Admin Uji', 'email' => 'admin@uji.test', 'password' => 'password', 'role' => User::ROLE_ADMIN, 'is_active' => true]);

        app(PaymentService::class)->rejectManual($payment, $admin, 'Bukti transfer tidak jelas');

        Queue::assertPushed(SendTransactionalEmail::class, fn (SendTransactionalEmail $job) => $job->template === 'payment-failed'
            && $job->toEmail === 'pembeli@example.test'
            && $job->data['reason'] === 'Bukti transfer tidak jelas');
    }

    public function test_status_changed_and_shipped_queue_their_templates(): void
    {
        Queue::fake();
        $customer = $this->customer();
        $order = $this->order($customer);
        $notifier = app(OrderEmailNotifier::class);

        $notifier->statusChanged($order, OrderStatus::Processing, 'Pesanan sedang disiapkan');
        Queue::assertPushed(SendTransactionalEmail::class, fn (SendTransactionalEmail $job) => $job->template === 'order-status');

        $notifier->shipped($order, 'JNE', 'JNE123456');
        Queue::assertPushed(SendTransactionalEmail::class, fn (SendTransactionalEmail $job) => $job->template === 'order-shipped'
            && $job->data['trackingNumber'] === 'JNE123456');
    }

    public function test_admin_status_update_queues_order_status_email(): void
    {
        Queue::fake();
        $customer = $this->customer();
        $order = $this->order($customer);
        $order->update(['payment_status' => 'paid', 'order_status' => 'processing']);

        $admin = User::create(['name' => 'Admin Uji', 'email' => 'admin-status@uji.test', 'password' => 'password', 'role' => User::ROLE_ADMIN, 'is_active' => true]);

        $this->actingAs($admin)->post(route('admin.orders.status', $order), [
            'status' => 'ready_to_ship',
            'note' => 'Siap dikirim hari ini',
        ])->assertRedirect();

        Queue::assertPushed(SendTransactionalEmail::class, fn (SendTransactionalEmail $job) => $job->template === 'order-status'
            && $job->toEmail === 'pembeli@example.test'
            && $job->data['newStatus'] === OrderStatus::ReadyToShip->label()
            && $job->data['note'] === 'Siap dikirim hari ini');
    }

    public function test_admin_shipment_update_queues_order_shipped_email(): void
    {
        Queue::fake();
        $customer = $this->customer();
        $order = $this->order($customer);
        $order->update(['payment_status' => 'paid', 'order_status' => 'ready_to_ship']);

        $admin = User::create(['name' => 'Admin Uji', 'email' => 'admin-ship@uji.test', 'password' => 'password', 'role' => User::ROLE_ADMIN, 'is_active' => true]);

        $this->actingAs($admin)->post(route('admin.orders.shipment', $order), [
            'provider' => 'JNE',
            'service' => 'REG',
            'tracking_number' => 'JNE-TRACK-77',
        ])->assertRedirect();

        $this->assertSame('shipped', $order->fresh()->order_status->value);

        Queue::assertPushed(SendTransactionalEmail::class, fn (SendTransactionalEmail $job) => $job->template === 'order-shipped'
            && $job->toEmail === 'pembeli@example.test'
            && $job->data['courier'] === 'JNE'
            && $job->data['trackingNumber'] === 'JNE-TRACK-77');
    }

    public function test_failed_status_update_queues_no_email(): void
    {
        Queue::fake();
        $customer = $this->customer();
        $order = $this->order($customer); // unpaid → transition rejected

        $admin = User::create(['name' => 'Admin Uji', 'email' => 'admin-fail@uji.test', 'password' => 'password', 'role' => User::ROLE_ADMIN, 'is_active' => true]);

        $this->actingAs($admin)->post(route('admin.orders.status', $order), ['status' => 'processing'])
            ->assertSessionHasErrors('status');

        Queue::assertNotPushed(SendTransactionalEmail::class);
    }

    public function test_email_failure_never_breaks_business_flow(): void
    {
        $customer = $this->customer();
        $order = $this->order($customer);

        $broken = new class extends BrevoMailService
        {
            public function __construct() {}

            public function queue(string $template, array $data, string $toEmail, string $subject, ?string $toName = null, bool $securitySensitive = false): void
            {
                throw new \RuntimeException('Brevo down');
            }
        };
        $this->app->instance(BrevoMailService::class, $broken);

        // Tidak melempar exception apa pun ke pemanggil.
        app(OrderEmailNotifier::class)->statusChanged($order, OrderStatus::Processing);

        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
    }
}
