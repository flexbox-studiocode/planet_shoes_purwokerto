<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Cart\CartService;
use App\Services\Checkout\CheckoutService;
use App\Services\Inventory\InventoryService;
use App\Services\Orders\OrderCancellationService;
use App\Services\Shipping\ShippingAddress;
use App\Services\Shipping\ShippingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockReservationAndAuditTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private ProductVariant $variant;

    private Customer $customerA;

    private Customer $customerB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::query()->firstOrCreate(
            ['slug' => Branch::PURWOKERTO],
            [
                'code' => 'PUR',
                'name' => 'Planet Shoes Purwokerto',
                'address' => 'Glempang, Purwokerto Lor',
                'latitude' => -7.416791134734331,
                'longitude' => 109.24327861071106,
                'is_active' => true,
            ],
        );

        $brand = Brand::create(['name' => 'Ortuseight', 'slug' => 'ortuseight', 'is_active' => true]);
        $category = Category::create(['name' => 'Sepatu Lari', 'slug' => 'sepatu-lari', 'is_active' => true]);

        $product = Product::create([
            'branch_id' => $this->branch->id,
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'name' => 'Sepatu Last Stock',
            'slug' => 'sepatu-last-stock',
            'status' => ProductStatus::Active,
        ]);

        $this->variant = ProductVariant::create([
            'branch_id' => $this->branch->id,
            'product_id' => $product->id,
            'sku' => 'LS-42',
            'size' => '42',
            'color' => 'Hitam',
            'price' => 450000,
            'weight_grams' => 800,
            'is_active' => true,
        ]);

        app(InventoryService::class)->adjust($this->variant, 1, InventoryMovementType::InitialStock);

        $this->customerA = Customer::create([
            'name' => 'Customer A',
            'email' => 'customera@example.test',
            'password' => 'StrongPass123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->customerB = Customer::create([
            'name' => 'Customer B',
            'email' => 'customerb@example.test',
            'password' => 'StrongPass123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    private function placeOrderFor(Customer $customer): Order
    {
        $this->actingAs($customer, 'customer');

        $cartService = app(CartService::class);
        $cartService->add($this->variant->fresh(['product.category', 'inventory']), 1, $this->branch);
        $cart = $cartService->current();

        $address = new ShippingAddress('Jawa Tengah', 'Banyumas', 'Purwokerto Timur', '53114', 'Jl. Sudirman 10');
        $rates = app(ShippingService::class)->rates($address, $cart);
        $selectedService = $rates[0]['service'];

        return app(CheckoutService::class)->placeOrder([
            'recipient_name' => $customer->name,
            'recipient_phone' => '081234567890',
            'address' => 'Jl. Sudirman 10',
            'province' => 'Jawa Tengah',
            'city' => 'Banyumas',
            'district' => 'Purwokerto Timur',
            'village' => 'Purwokerto Lor',
            'postal_code' => '53114',
            'shipping_service' => $selectedService,
            'terms' => true,
        ]);
    }

    public function test_checkout_reserves_stock_and_prevents_second_customer_buying_last_item(): void
    {
        $order = $this->placeOrderFor($this->customerA);

        $inv = Inventory::query()->where('product_variant_id', $this->variant->id)->firstOrFail();
        $this->assertSame(1, $inv->quantity_on_hand);
        $this->assertSame(1, $inv->quantity_reserved);
        $this->assertSame(0, $inv->availableQuantity());
        $this->assertNotNull($order->payment_deadline_at);

        $this->assertDatabaseHas('stock_reservations', [
            'order_id' => $order->id,
            'product_variant_id' => $this->variant->id,
            'quantity' => 1,
            'status' => StockReservation::STATUS_RESERVED,
        ]);

        // Second customer tries to add the last reserved item to cart -> blocked.
        $this->actingAs($this->customerB, 'customer');
        $this->expectException(\DomainException::class);
        app(CartService::class)->add($this->variant->fresh(['product.category', 'inventory']), 1, $this->branch);
    }

    public function test_reserve_for_order_rejects_overselling_without_negative_stock(): void
    {
        $orderA = $this->placeOrderFor($this->customerA);

        $orderB = Order::create([
            'customer_id' => $this->customerB->id,
            'branch_id' => $this->branch->id,
            'order_number' => 'PS-PUR-RACE-001',
            'access_token' => str_repeat('b', 48),
            'recipient_name' => 'B',
            'recipient_phone' => '081234567891',
            'address' => 'Jl. Test 2',
            'province' => 'Jawa Tengah',
            'city' => 'Banyumas',
            'district' => 'Purwokerto Timur',
            'village' => 'Purwokerto Lor',
            'subtotal' => 450000,
            'discount_total' => 0,
            'shipping_cost' => 10000,
            'grand_total' => 460000,
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
            'placed_at' => now(),
        ]);

        $orderB->items()->create([
            'product_variant_id' => $this->variant->id,
            'product_name' => 'Sepatu Last Stock',
            'sku' => 'LS-42',
            'variant_size' => '42',
            'variant_color' => 'Hitam',
            'unit_price' => 450000,
            'quantity' => 1,
            'line_total' => 450000,
        ]);

        try {
            app(InventoryService::class)->reserveForOrder($orderB, now()->addHours(12));
            $this->fail('Expected DomainException when reserving already-reserved last item.');
        } catch (\DomainException) {
            // Expected.
        }

        $inv = Inventory::query()->where('product_variant_id', $this->variant->id)->firstOrFail();
        $this->assertSame(1, $inv->quantity_on_hand);
        $this->assertSame(1, $inv->quantity_reserved);
        $this->assertSame(0, StockReservation::query()->where('order_id', $orderB->id)->count());
        $this->assertSame(1, StockReservation::query()->where('order_id', $orderA->id)->count());
    }

    public function test_commit_reservation_is_strictly_idempotent(): void
    {
        $order = $this->placeOrderFor($this->customerA);
        $admin = User::create([
            'name' => 'Admin Test',
            'email' => 'admin-phase2@example.test',
            'password' => 'StrongPass123!',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $service = app(InventoryService::class);
        $first = $service->deductForPaidOrder($order, $admin);
        $second = $service->deductForPaidOrder($order->fresh(), $admin);

        $this->assertTrue($first);
        $this->assertFalse($second);

        $inv = Inventory::query()->where('product_variant_id', $this->variant->id)->firstOrFail();
        $this->assertSame(0, $inv->quantity_on_hand);
        $this->assertSame(0, $inv->quantity_reserved);

        $this->assertSame(
            1,
            InventoryMovement::query()
                ->where('reference_type', Order::class)
                ->where('reference_id', $order->id)
                ->where('movement_type', InventoryMovementType::OrderDeduction->value)
                ->count()
        );

        $this->assertNotNull($order->fresh()->stock_committed_at);
        $this->assertDatabaseHas('stock_reservations', [
            'order_id' => $order->id,
            'status' => StockReservation::STATUS_COMMITTED,
        ]);
    }

    public function test_cancelling_unpaid_order_releases_reservation_and_logs_audit(): void
    {
        $order = $this->placeOrderFor($this->customerA);

        $result = app(OrderCancellationService::class)->cancel($order, null, 'Dibatalkan pelanggan.');
        $this->assertTrue($result['ok']);

        $inv = Inventory::query()->where('product_variant_id', $this->variant->id)->firstOrFail();
        $this->assertSame(1, $inv->quantity_on_hand);
        $this->assertSame(0, $inv->quantity_reserved);
        $this->assertSame(1, $inv->availableQuantity());

        $this->assertDatabaseHas('stock_reservations', [
            'order_id' => $order->id,
            'status' => StockReservation::STATUS_RELEASED,
        ]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'order.created', 'auditable_id' => $order->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.cancelled', 'auditable_id' => $order->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'inventory.reservation_released', 'auditable_id' => $order->id]);
    }

    public function test_audit_log_redacts_sensitive_fields(): void
    {
        $log = app(AuditLogService::class)->record(
            action: 'test.redaction',
            newValues: [
                'name' => 'Aman',
                'password' => 'supersecret',
                'api_key' => 'biteship_live_123',
                'nested' => ['token' => 'abc', 'signature' => 'sig'],
            ],
        );

        $this->assertInstanceOf(AuditLog::class, $log);
        $this->assertSame('Aman', $log->new_values['name']);
        $this->assertSame('[redacted]', $log->new_values['password']);
        $this->assertSame('[redacted]', $log->new_values['api_key']);
        $this->assertSame('[redacted]', $log->new_values['nested']['token']);
        $this->assertSame('[redacted]', $log->new_values['nested']['signature']);
    }

    public function test_adjust_cannot_drop_on_hand_below_reserved(): void
    {
        $this->placeOrderFor($this->customerA);

        $this->expectException(\RuntimeException::class);
        app(InventoryService::class)->adjust($this->variant, -1, InventoryMovementType::StockAdjustment);
    }

    public function test_order_and_payment_status_enums_support_full_lifecycle(): void
    {
        $this->assertTrue(OrderStatus::PendingPayment->canTransitionTo(OrderStatus::PaymentUnderReview));
        $this->assertTrue(OrderStatus::PaymentUnderReview->canTransitionTo(OrderStatus::Paid));
        $this->assertTrue(OrderStatus::PaymentUnderReview->canTransitionTo(OrderStatus::PaymentRejected));
        $this->assertTrue(OrderStatus::PaymentRejected->canTransitionTo(OrderStatus::PaymentUnderReview));
        $this->assertTrue(OrderStatus::PendingPayment->canTransitionTo(OrderStatus::Expired));
        $this->assertTrue(OrderStatus::PaymentRejected->canTransitionTo(OrderStatus::Expired));
        $this->assertFalse(OrderStatus::Expired->canTransitionTo(OrderStatus::Processing));

        $this->assertFalse(PaymentStatus::UnderReview->isFinal());
        $this->assertFalse(PaymentStatus::Rejected->isFinal());
        $this->assertTrue(PaymentStatus::UnderReview->isActiveAttempt());
        $this->assertFalse(PaymentStatus::Rejected->isActiveAttempt());
    }
}
