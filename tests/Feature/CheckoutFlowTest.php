<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CheckoutFlowTest extends TestCase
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

    public function test_unavailable_cart_rows_remain_visible_and_removable_after_stock_changes(): void
    {
        $cart = Cart::create(['token' => 'stock-change-ui', 'expires_at' => now()->addDay()]);
        $item = CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);
        // An existing cart can outlive the stock shown when the product was added.
        app(InventoryService::class)->adjust($this->variant, -5, InventoryMovementType::StockAdjustment);

        $response = $this->withSession(['guest_cart_token' => $cart->token])->get(route('cart'));
        $response->assertOk()->assertViewHas('cartTotals', fn (array $totals): bool => $totals['lines']->isEmpty() && $totals['subtotal_cents'] === 0
            && $totals['unavailable_items']->contains('id', $item->id));

        $this->delete(route('cart.items.destroy', $item->id))->assertRedirect(route('cart'));
        $this->assertDatabaseMissing('cart_items', ['id' => $item->id]);
    }

    public function test_checkout_login_sets_customer_return_path_and_requires_account(): void
    {
        $this->get(route('checkout.login'))
            ->assertOk()
            // Guest checkout is no longer offered: an account is mandatory.
            ->assertSee('Wajib masuk untuk membuat pesanan.')
            ->assertDontSee('Lanjut sebagai tamu')
            ->assertSessionHas('url.intended', route('checkout.show'));
    }

    public function test_checkout_recalculates_totals_server_side_and_clears_cart(): void
    {
        $cart = Cart::create(['token' => 'cart-token', 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 2]);

        $customer = Customer::create([
            'name' => 'Pembeli Uji',
            'email' => 'pembeli-uji@example.test',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->actingAs($customer, 'customer');
        $this->withSession(['guest_cart_token' => 'cart-token', 'checkout_token' => 'checkout-token']);

        $rates = $this->postJson(route('checkout.shipping-rates'), [
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'address' => 'Jalan Uji 1',
        ])->assertOk()->json('rates');

        $this->assertNotEmpty($rates);
        $service = $rates[0]['service'];

        $locks = [];
        $sqlite = DB::getDriverName() === 'sqlite';
        $initialDepth = DB::transactionLevel();
        DB::listen(function ($query) use (&$locks, $sqlite, $initialDepth) {
            // SQLite omits FOR UPDATE. Check the ordered item read inside the checkout transaction.
            $sql = strtolower($query->sql);
            if (str_contains($sql, 'for update') || ($sqlite && str_contains($sql, 'order by')
                && str_starts_with($sql, 'select') && DB::transactionLevel() > $initialDepth)) {
                $locks[] = $query->sql;
            }
        });

        $this->post(route('checkout.store'), [
            'checkout_token' => 'checkout-token',
            'terms' => '1',
            'recipient_name' => 'Pembeli Uji',
            'recipient_phone' => '081200000000',
            'address' => 'Jalan Uji 1',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'shipping_service' => $service,
            // A tampered total in the request must be ignored: the field is not read.
            'grand_total' => '1000.00',
        ])->assertRedirect();

        $order = Order::query()->sole();
        $this->assertTrue(collect($locks)->contains(fn ($sql) => str_contains($sql, 'cart_items')));
        $this->assertSame(config('policies.version'), $order->policy_version);
        $this->assertNotNull($order->policy_accepted_at);

        $this->assertSame('1000000.00', $order->subtotal);
        $this->assertSame(OrderStatus::PendingPayment, $order->order_status);
        $this->assertSame(PaymentStatus::Pending, $order->payment_status);
        $this->assertSame(2, (int) DB::table('order_items')->where('order_id', $order->id)->value('quantity'));
        $this->assertSame(0, CartItem::query()->count());
        // Checkout atomically reserves 2 of 5 units: physical on-hand stays 5, available drops to 3.
        $this->assertSame(5, (int) $this->variant->inventory()->value('quantity_on_hand'));
        $this->assertSame(2, (int) $this->variant->inventory()->value('quantity_reserved'));
        $this->assertSame(3, app(InventoryService::class)->availableFor($this->variant));
    }

    public function test_voucher_preview_uses_cart_total_without_consuming_usage(): void
    {
        $cart = Cart::create(['token' => 'quote-cart', 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 2]);
        $promotion = Promotion::create(['code' => 'LOCAL10', 'name' => 'QA discount', 'type' => 'percent', 'value' => 10, 'is_active' => true, 'usage_limit' => 1]);
        $customer = Customer::create([
            'name' => 'Pembeli Voucher',
            'email' => 'pembeli-voucher@example.test',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->actingAs($customer, 'customer');
        $this->withSession(['guest_cart_token' => 'quote-cart']);

        $this->postJson(route('checkout.promotion-quote'), ['code' => 'LOCAL10', 'subtotal_cents' => 1])->assertOk()->assertJsonPath('discount_cents', 10000000);
        $this->postJson(route('checkout.promotion-quote'), ['code' => 'LOCAL10'])->assertOk();
        $this->postJson(route('checkout.promotion-quote'), ['code' => 'INVALID'])->assertUnprocessable();
        $this->assertDatabaseCount('promotion_usages', 0);
        $this->assertFalse($promotion->fresh()->isExhausted());
    }

    public function test_tracking_shows_provider_data_without_inventing_location(): void
    {
        $order = $this->paidReadyOrder();
        $order->update(['payment_status' => PaymentStatus::Paid, 'order_status' => OrderStatus::Shipped]);
        $shipment = $order->shipment()->create(['provider' => 'mock', 'service' => 'Reguler QA', 'tracking_number' => 'QA-RESI', 'estimated_delivery_at' => now()->addDay(), 'tracking_link' => 'https://example.com/tracking']);
        $shipment->trackingHistories()->create(['status' => 'shipped', 'note' => 'Paket QA dikirim', 'location' => 'Banyumas', 'occurred_at' => now()]);

        $this->get(route('order.status', [$order, 'lacak' => 1]))->assertOk()->assertSee('QA-RESI')->assertSee('Estimasi tiba')->assertSee('Paket QA dikirim')->assertSee('https://example.com/tracking');
        $shipment->update(['tracking_link' => 'javascript:alert(1)', 'estimated_delivery_at' => null]);
        $this->get(route('order.status', [$order, 'lacak' => 1]))->assertOk()->assertSee('Peta pengiriman belum tersedia.')->assertDontSee('javascript:alert(1)', false);
    }

    public function test_same_cart_cannot_be_checked_out_twice(): void
    {
        $cart = Cart::create(['token' => 'cart-token', 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);

        $customer = Customer::create([
            'name' => 'Pembeli Dua Kali',
            'email' => 'pembeli-dua-kali@example.test',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->actingAs($customer, 'customer');
        $this->withSession(['guest_cart_token' => 'cart-token', 'checkout_token' => 'checkout-token']);

        $service = $this->postJson(route('checkout.shipping-rates'), [
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'address' => 'Jalan Uji 1',
        ])->json('rates.0.service');

        $payload = [
            'checkout_token' => 'checkout-token',
            'terms' => '1',
            'recipient_name' => 'Pembeli Uji',
            'recipient_phone' => '081200000000',
            'address' => 'Jalan Uji 1',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'shipping_service' => $service,
        ];

        $this->post(route('checkout.store'), array_diff_key($payload, ['terms' => true]))->assertSessionHasErrors('terms');
        $this->assertSame(0, Order::count());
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

    public function test_logged_in_customer_checkout_links_order_to_their_account(): void
    {
        $customer = Customer::create([
            'name' => 'Pembeli Terdaftar',
            'email' => 'member@example.test',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $cart = Cart::create(['token' => 'cart-token', 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);

        $this->actingAs($customer, 'customer');
        $this->withSession(['guest_cart_token' => 'cart-token', 'checkout_token' => 'checkout-token']);

        $service = $this->postJson(route('checkout.shipping-rates'), [
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'address' => 'Jalan Uji 1',
        ])->json('rates.0.service');

        $this->actingAs($customer, 'customer')->post(route('checkout.store'), [
            'checkout_token' => 'checkout-token',
            'terms' => '1',
            'recipient_name' => 'Pembeli Terdaftar',
            'recipient_phone' => '081200000000',
            'address' => 'Jalan Uji 1',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'shipping_service' => $service,
        ])->assertRedirect();

        $order = Order::query()->sole();
        $this->assertSame($customer->id, $order->customer_id);
        $this->assertSame(1, $customer->orders()->count());
        $this->assertSame($customer->id, $customer->orders()->sole()->customer_id);
    }

    public function test_guest_checkout_redirected_to_login_when_unauthenticated(): void
    {
        $cart = Cart::create(['token' => 'cart-token', 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);

        $this->withSession(['guest_cart_token' => 'cart-token', 'checkout_token' => 'checkout-token']);

        $service = $this->postJson(route('checkout.shipping-rates'), [
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'address' => 'Jalan Uji 1',
        ])->json('rates.0.service');

        $this->post(route('checkout.store'), [
            'checkout_token' => 'checkout-token',
            'terms' => '1',
            'recipient_name' => 'Tamu',
            'recipient_phone' => '081200000000',
            'address' => 'Jalan Uji 1',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'shipping_service' => $service,
        ])->assertRedirect(route('customer.login'));

        $this->assertSame(0, Order::count());
    }

    /**
     * Regression: Biteship rejects the key with HTTP 400 "Authentication for
     * your key is failed.". The checkout must show the friendly message, never
     * the raw provider error, never a Rp0 rate, and must keep the cart intact
     * so the customer can retry.
     */
    public function test_shipping_rates_failure_shows_friendly_message_and_keeps_cart(): void
    {
        config([
            'shipping.provider' => 'biteship',
            'shipping.instant.enabled' => false,
            'shipping.biteship.api_key' => 'biteship_test_invalid',
            'shipping.biteship.base_url' => 'https://api.biteship.com',
            'shipping.biteship.couriers' => ['jne'],
            'shipping.biteship.max_couriers' => 3,
            'shipping.origin.latitude' => -7.4249,
            'shipping.origin.longitude' => 109.2396,
        ]);

        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response([
                'success' => false,
                'error' => 'Authentication for your key is failed.',
            ], 400),
        ]);

        $cart = Cart::create(['token' => 'cart-token', 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);

        $customer = Customer::create([
            'name' => 'Pembeli Ongkir',
            'email' => 'pembeli-ongkir@example.test',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->actingAs($customer, 'customer');
        $this->withSession(['guest_cart_token' => 'cart-token', 'checkout_token' => 'checkout-token']);

        $response = $this->postJson(route('checkout.shipping-rates'), [
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'address' => 'Jalan Uji 1',
            'postal_code' => '53151',
            'latitude' => -7.4249,
            'longitude' => 109.2396,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('message', 'Maaf, layanan pengiriman sedang mengalami kendala. Silakan coba kembali beberapa saat lagi.');

        // Raw provider error must never be exposed to the customer.
        $this->assertStringNotContainsString('Authentication', $response->getContent());
        $this->assertStringNotContainsString('biteship_test', $response->getContent());

        // Cart must survive the failure so the customer can retry.
        $this->assertSame(1, CartItem::query()->count());
        $this->assertSame(1, (int) CartItem::query()->value('quantity'));
    }

    public function test_customer_cannot_open_another_customers_order(): void
    {
        $owner = Customer::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'Password123!', 'is_active' => true, 'email_verified_at' => now()]);
        $intruder = Customer::create(['name' => 'Intruder', 'email' => 'intruder@example.test', 'password' => 'Password123!', 'is_active' => true, 'email_verified_at' => now()]);

        $order = Order::create([
            'customer_id' => $owner->id,
            'order_number' => 'PS-OWN-1',
            'access_token' => str_repeat('a', 64),
            'recipient_name' => 'Owner',
            'recipient_phone' => '0812',
            'address' => 'Jalan Owner',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'subtotal' => 100,
            'grand_total' => 100,
            'payment_status' => 'pending',
            'order_status' => 'pending_payment',
            'placed_at' => now(),
        ]);

        $this->actingAs($owner, 'customer')->get(route('order.status', $order))->assertOk();
        $this->actingAs($intruder, 'customer')->get(route('order.status', $order))->assertNotFound();
        // Guest accessing with the secret token is still allowed.
        auth('customer')->logout();
        $this->get(route('order.status', $order))->assertOk();
    }

    public function test_cart_and_checkout_summaries_show_product_discount_percentage(): void
    {
        $discounted = $this->variant->product->variants()->create([
            'sku' => 'UJI-DISC-42',
            'size' => '42',
            'color' => 'Putih',
            'price' => '250000.00',
            'compare_at_price' => '400000.00',
            'is_active' => true,
        ]);
        app(InventoryService::class)->adjust($discounted, 5, InventoryMovementType::InitialStock);

        $customer = Customer::create([
            'name' => 'Pembeli Diskon',
            'email' => 'pembeli-diskon@example.test',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $cart = Cart::create(['token' => 'discount-percent-cart', 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $discounted->id, 'quantity' => 1]);

        $this->actingAs($customer, 'customer')
            ->withSession(['guest_cart_token' => $cart->token])
            ->get(route('cart'))
            ->assertOk()
            ->assertViewHas('cartTotals', fn (array $totals): bool => $totals['discount_percent'] === 37)
            ->assertSee('Diskon produk (37%)')
            ->assertSee('Rp 150.000');

        $this->actingAs($customer, 'customer')
            ->withSession(['guest_cart_token' => $cart->token])
            ->get(route('checkout.show'))
            ->assertOk()
            ->assertViewHas('cartTotals', fn (array $totals): bool => $totals['discount_percent'] === 37)
            ->assertSee('Diskon produk (37%)')
            ->assertSee('Rp 150.000');
    }

    public function test_cart_and_checkout_summaries_omit_discount_percentage_when_zero(): void
    {
        $customer = Customer::create([
            'name' => 'Pembeli Normal',
            'email' => 'pembeli-normal@example.test',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $cart = Cart::create(['token' => 'no-discount-cart', 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);

        $this->actingAs($customer, 'customer')
            ->withSession(['guest_cart_token' => $cart->token])
            ->get(route('checkout.show'))
            ->assertOk()
            ->assertViewHas('cartTotals', fn (array $totals): bool => $totals['discount_percent'] === 0)
            ->assertSee('<dt>Diskon produk</dt>', false);
    }

    public function test_checkout_validation_error_after_ajax_region_lookup_redirects_to_checkout_not_region_json(): void
    {
        $customer = Customer::create([
            'name' => 'Pembeli Wilayah',
            'email' => 'pembeli-wilayah@example.test',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $cart = Cart::create(['token' => 'wilayah-cart', 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);

        $this->actingAs($customer, 'customer')
            ->withSession(['guest_cart_token' => $cart->token]);

        $this->get(route('checkout.show'))->assertOk();

        $district = \App\Models\District::query()->firstOrFail();
        $this->getJson(route('regions.villages', ['district_id' => $district->id]), [
            'X-Requested-With' => 'XMLHttpRequest',
        ])->assertOk();

        $this->post(route('checkout.store'), [
            'checkout_token' => session('checkout_token'),
            'terms' => '1',
            'recipient_name' => 'Pembeli Wilayah',
            'recipient_phone' => 'invalid-phone',
            'address' => 'Jalan Uji 1',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'shipping_service' => 'mock-reg',
        ])
            ->assertRedirect(route('checkout.show'))
            ->assertSessionHasErrors('recipient_phone');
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
