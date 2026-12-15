<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CheckoutFlowTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'shipping.provider' => 'mock',
            'payment.manual.bank_name' => 'Bank Uji',
            'payment.manual.account_number' => '1234567890',
            'payment.manual.account_holder' => 'Planet Shoes Uji',
        ]);

        $category = Category::create(['name' => 'Sepatu Running', 'slug' => 'sepatu-running', 'is_active' => true]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Sepatu Uji',
            'slug' => 'sepatu-uji',
            'status' => 'active',
        ]);

        $this->variant = $product->variants()->create([
            'sku' => 'UJI-42',
            'size' => '42',
            'color' => 'Hitam',
            'price' => '500000.00',
            'is_active' => true,
        ]);

        app(InventoryService::class)->adjust($this->variant, 5, InventoryMovementType::InitialStock);
    }

    public function test_checkout_recalculates_totals_server_side_and_clears_cart(): void
    {
        $cart = Cart::create(['token' => 'cart-token', 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 2]);

        $this->withSession(['guest_cart_token' => 'cart-token', 'checkout_token' => 'checkout-token']);

        $rates = $this->postJson(route('checkout.shipping-rates'), [
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
        ])->assertOk()->json('rates');

        $this->assertNotEmpty($rates);
        $service = $rates[0]['service'];

        $this->post(route('checkout.store'), [
            'checkout_token' => 'checkout-token',
            'recipient_name' => 'Pembeli Uji',
            'recipient_phone' => '081200000000',
            'address' => 'Jalan Uji 1',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'shipping_service' => $service,
            // A tampered total in the request must be ignored: the field is not read.
            'grand_total' => '1000.00',
        ])->assertRedirect();

        $order = Order::query()->sole();

        $this->assertSame('1000000.00', $order->subtotal);
        $this->assertSame(OrderStatus::PendingPayment, $order->order_status);
        $this->assertSame(PaymentStatus::Pending, $order->payment_status);
        $this->assertSame(2, (int) DB::table('order_items')->where('order_id', $order->id)->value('quantity'));
        $this->assertSame(0, CartItem::query()->count());
        $this->assertSame(5, app(InventoryService::class)->availableFor($this->variant));
    }

    public function test_same_cart_cannot_be_checked_out_twice(): void
    {
        $cart = Cart::create(['token' => 'cart-token', 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);

        $this->withSession(['guest_cart_token' => 'cart-token', 'checkout_token' => 'checkout-token']);

        $service = $this->postJson(route('checkout.shipping-rates'), [
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
        ])->json('rates.0.service');

        $payload = [
            'checkout_token' => 'checkout-token',
            'recipient_name' => 'Pembeli Uji',
            'recipient_phone' => '081200000000',
            'address' => 'Jalan Uji 1',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'shipping_service' => $service,
        ];

        $this->post(route('checkout.store'), $payload)->assertRedirect();
        $this->post(route('checkout.store'), $payload)->assertSessionHasErrors('checkout');

        $this->assertSame(1, Order::query()->count());
    }

    public function test_manual_approval_marks_order_paid_and_deducts_stock_once(): void
    {
        $order = $this->paidReadyOrder();

        $payment = app(PaymentService::class)->start($order, 'manual');
        $admin = User::create([
            'name' => 'Admin Uji',
            'email' => 'admin@uji.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        app(PaymentService::class)->approveManual($payment, $admin);
        app(PaymentService::class)->approveManual($payment->fresh(), $admin);

        $order->refresh();

        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Processing, $order->order_status);
        $this->assertSame(3, app(InventoryService::class)->availableFor($this->variant));
        $this->assertSame(1, DB::table('inventory_movements')
            ->where('movement_type', InventoryMovementType::OrderDeduction->value)
            ->where('reference_id', $order->id)
            ->count());
    }

    public function test_mock_webhook_pays_order_and_rejects_duplicate_event(): void
    {
        $order = $this->paidReadyOrder();
        $payment = app(PaymentService::class)->start($order, 'mock');

        $body = json_encode([
            'event_id' => 'evt-1',
            'reference' => $payment->provider_reference,
            'status' => 'paid',
            'amount' => $order->grand_total,
        ]);

        $signature = hash_hmac('sha256', $body, config('app.key'));

        $this->call('POST', route('webhooks.payment', 'mock'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-MOCK-SIGNATURE' => $signature,
        ], $body)->assertOk();

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame(3, app(InventoryService::class)->availableFor($this->variant));

        $this->call('POST', route('webhooks.payment', 'mock'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-MOCK-SIGNATURE' => $signature,
        ], $body)->assertOk();

        $this->assertSame(3, app(InventoryService::class)->availableFor($this->variant));
        $this->assertSame(1, DB::table('inventory_movements')
            ->where('movement_type', InventoryMovementType::OrderDeduction->value)
            ->count());
    }

    public function test_mock_webhook_without_signature_is_rejected(): void
    {
        $this->call('POST', route('webhooks.payment', 'mock'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['reference' => 'x', 'status' => 'paid']))->assertStatus(403);
    }

    private function paidReadyOrder(): Order
    {
        $order = Order::create([
            'order_number' => 'PS-TEST-'.uniqid(),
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
}
