<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Customer;
use App\Models\LoyaltyPointsEntry;
use App\Models\LoyaltySetting;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Inventory\InventoryService;
use App\Services\Member\LoyaltyPointService;
use App\Services\Orders\OrderCancellationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Milestone 5 — loyalty points ledger, earning, redemption, refunds.
 *
 * Formula (defaults): floor(grand_total / 10.000) × 100 points earned on a
 * PAID order; 100 points = Rp1.000 redeemed at checkout (capped at 25% of
 * subtotal, min 100 points).
 */
class LoyaltyPointsTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $variant;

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

    private function customer(int $points = 0): Customer
    {
        return Customer::create([
            'name' => 'Member Uji',
            'email' => 'member-'.uniqid().'@example.test',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
            'membership_status' => 'active',
            'membership_points' => $points,
        ]);
    }

    private function order(Customer $customer, string $grandTotal = '500000.00'): Order
    {
        return Order::create([
            'customer_id' => $customer->id,
            'order_number' => 'PS-LOY-'.uniqid(),
            'access_token' => uniqid('token', true),
            'recipient_name' => 'Member Uji',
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

    private function placeOrder(Customer $customer, array $extra = [])
    {
        $cart = Cart::create(['token' => 'cart-'.uniqid(), 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);

        $this->actingAs($customer, 'customer');
        $this->withSession(['guest_cart_token' => $cart->token, 'checkout_token' => 'checkout-token']);

        $rates = $this->postJson(route('checkout.shipping-rates'), [
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'address' => 'Jalan Uji 1',
        ])->assertOk()->json('rates');

        return $this->post(route('checkout.store'), array_merge([
            'checkout_token' => 'checkout-token',
            'terms' => '1',
            'recipient_name' => 'Member Uji',
            'recipient_phone' => '081200000000',
            'address' => 'Jalan Uji 1',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'shipping_service' => $rates[0]['service'],
        ], $extra));
    }

    public function test_points_formula_and_discount_conversion(): void
    {
        $service = app(LoyaltyPointService::class);

        // floor(500000 / 10000) * 100 = 50 * 100 = 5000 points
        $this->assertSame(5000, $service->pointsForSpend('500000.00'));
        $this->assertSame(0, $service->pointsForSpend('9999.00'));
        $this->assertSame(100, $service->pointsForSpend('10000.00'));

        // 100 points = Rp1.000 = 100000 cents
        $this->assertSame(100000, $service->discountCentsForPoints(100));
        $this->assertSame(50000, $service->discountCentsForPoints(50));
        $this->assertSame(0, $service->discountCentsForPoints(0));
    }

    public function test_earning_on_paid_order_is_idempotent(): void
    {
        $customer = $this->customer();
        $order = $this->order($customer, '500000.00');
        $service = app(LoyaltyPointService::class);

        $service->earnForPaidOrder($order);
        $service->earnForPaidOrder($order); // second call is a no-op

        $this->assertSame(5000, (int) $customer->fresh()->membership_points);
        $this->assertSame(1, LoyaltyPointsEntry::query()->where('customer_id', $customer->id)->count());

        $entry = LoyaltyPointsEntry::query()->where('customer_id', $customer->id)->first();
        $this->assertSame(LoyaltyPointsEntry::TYPE_EARN, $entry->type);
        $this->assertSame(5000, $entry->points);
        $this->assertSame(5000, $entry->balance_after);
    }

    public function test_checkout_redeems_points_and_discounts_total(): void
    {
        $customer = $this->customer(1000);

        $response = $this->placeOrder($customer, ['loyalty_points' => 100]);
        $response->assertRedirect();

        $order = Order::query()->sole();
        // subtotal 500000 - 1000 (100 poin) + 15000 (mock shipping) = 514000
        $this->assertSame('514000.00', $order->grand_total);
        $this->assertSame('1000.00', $order->discount_total);
        $this->assertSame(900, (int) $customer->fresh()->membership_points);

        $redeem = LoyaltyPointsEntry::query()->where('customer_id', $customer->id)->where('type', LoyaltyPointsEntry::TYPE_REDEEM)->first();
        $this->assertNotNull($redeem);
        $this->assertSame(-100, $redeem->points);
        $this->assertSame($order->id, $redeem->order_id);
    }

    public function test_redeem_below_minimum_is_rejected(): void
    {
        $customer = $this->customer(1000);

        $response = $this->placeOrder($customer, ['loyalty_points' => 50]);
        $response->assertSessionHasErrors('checkout');

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(1000, (int) $customer->fresh()->membership_points);
    }

    public function test_redeem_above_cap_or_balance_is_rejected(): void
    {
        $customer = $this->customer(100); // only 100 points

        $response = $this->placeOrder($customer, ['loyalty_points' => 200]);
        $response->assertSessionHasErrors('checkout');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_cancel_unpaid_order_refunds_redeemed_points(): void
    {
        $customer = $this->customer(1000);
        $order = $this->order($customer, '500000.00');

        app(LoyaltyPointService::class)->redeemForCheckout($customer, $order, 100, 50000000);
        $this->assertSame(900, (int) $customer->fresh()->membership_points);

        $result = app(OrderCancellationService::class)->cancel($order, null, 'Batal uji');
        $this->assertTrue($result['ok']);

        $this->assertSame(1000, (int) $customer->fresh()->membership_points);
        $this->assertDatabaseHas('loyalty_points_entries', [
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'type' => LoyaltyPointsEntry::TYPE_REDEEM_REFUND,
            'points' => 100,
        ]);
    }

    public function test_admin_adjustment_ledger_and_negative_guard(): void
    {
        $customer = $this->customer(0);
        $service = app(LoyaltyPointService::class);

        $entry = $service->adjust($customer, 250, null, 'Bonus uji');
        $this->assertSame(250, $entry->points);
        $this->assertSame(250, (int) $customer->fresh()->membership_points);

        try {
            $service->adjust($customer, -500, null, 'Terlalu banyak');
            $this->fail('Adjustment below zero should be rejected.');
        } catch (\DomainException) {
            // expected
        }

        $this->assertSame(250, (int) $customer->fresh()->membership_points);
    }

    public function test_disabled_program_grants_nothing(): void
    {
        LoyaltySetting::settings()->update(['is_enabled' => false]);
        $customer = $this->customer();
        $order = $this->order($customer, '500000.00');

        $this->assertNull(app(LoyaltyPointService::class)->earnForPaidOrder($order));
        $this->assertSame(0, (int) $customer->fresh()->membership_points);
    }

    public function test_checkout_shows_loyalty_panel_for_logged_in_customer_with_zero_balance(): void
    {
        $customer = $this->customer(0);
        $cart = Cart::create(['token' => 'cart-'.uniqid(), 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);

        $this->actingAs($customer, 'customer');
        $this->withSession(['guest_cart_token' => $cart->token]);

        $this->get(route('checkout.show'))
            ->assertOk()
            ->assertSee('Poin loyalitas')
            ->assertSee('checkout-loyalty-meter')
            ->assertSee('loyalty-points-display')
            ->assertSee('Kumpulkan minimal');
    }

    public function test_checkout_allows_partial_custom_points_redemption_6700_of_10000(): void
    {
        $customer = $this->customer(10000);

        $cart = Cart::create(['token' => 'cart-partial-'.uniqid(), 'customer_id' => $customer->id, 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);

        $this->actingAs($customer, 'customer')
            ->withSession(['guest_cart_token' => $cart->token])
            ->get(route('checkout.show'))
            ->assertOk()
            ->assertSee('10.000 poin')
            ->assertSee('checkout-loyalty-meter')
            ->assertSee('loyalty-meter-fill')
            ->assertSee('loyalty-points-display');

        $response = $this->placeOrder($customer, ['loyalty_points' => 6700]);
        $response->assertRedirect();

        $order = Order::query()->latest('id')->firstOrFail();
        // subtotal 500000 - 67000 (6700 poin) + 15000 (mock shipping) = 448000
        $this->assertSame('67000.00', $order->discount_total);
        $this->assertSame('448000.00', $order->grand_total);
        $this->assertSame(3300, (int) $customer->fresh()->membership_points);
    }

    public function test_settings_cap_redeem_percent(): void
    {
        LoyaltySetting::settings()->update(['max_redeem_percent' => 10]);
        $customer = $this->customer(100000);

        // 10% of 500000 = 50000 rupiah = 5000 points max
        $max = app(LoyaltyPointService::class)->maxRedeemablePoints($customer, 50000000);
        $this->assertSame(5000, $max);
    }
}
