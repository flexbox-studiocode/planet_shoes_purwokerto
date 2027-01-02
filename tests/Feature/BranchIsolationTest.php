<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentNotification;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\User;
use App\Services\Branch\BranchContext;
use App\Services\Branch\BranchScope;
use App\Services\Cart\CartService;
use App\Services\Inventory\InventoryService;
use App\Services\Promotion\PromotionService;
use App\Services\Shipping\BiteshipShipmentService;
use App\Services\Shipping\ShippingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Multi-branch (Purwokerto + Purbalingga) tenant isolation tests.
 */
class BranchIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Branch $purwokerto;

    private Branch $purbalingga;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->purwokerto = Branch::create([
            'code' => 'PUR',
            'slug' => 'purwokerto',
            'name' => 'Planet Shoes Purwokerto',
            'address' => 'Glempang, Purwokerto Lor, Kec. Purwokerto Timur, Kabupaten Banyumas, Jawa Tengah 53114',
            'latitude' => -7.416791134734331,
            'longitude' => 109.24327861071106,
            'google_maps_url' => 'https://maps.app.goo.gl/sxdBLd9Rt18hWR4Z8',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->purbalingga = Branch::create([
            'code' => 'PBG',
            'slug' => 'purbalingga',
            'name' => 'Planet Shoes Purbalingga',
            'address' => 'Jl. Jend. Sudirman No.162, Purbalingga Wetan, Kec. Purbalingga, Kabupaten Purbalingga, Jawa Tengah 53317',
            'latitude' => -7.390294135230141,
            'longitude' => 109.36816395089798,
            'google_maps_url' => 'https://maps.app.goo.gl/W7xuAe4ABowzvxXp6',
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $this->category = Category::create(['name' => 'Sepatu', 'slug' => 'sepatu', 'is_active' => true]);
    }

    private function product(Branch $branch, string $slug, ?string $sku = null): ProductVariant
    {
        $product = Product::create([
            'branch_id' => $branch->id,
            'category_id' => $this->category->id,
            'name' => 'Sepatu '.$branch->code().' '.$slug,
            'slug' => $slug,
            'status' => 'active',
        ]);

        $variant = $product->variants()->create([
            'branch_id' => $branch->id,
            'sku' => $sku ?? strtoupper($branch->code().'-'.$slug),
            'size' => '42',
            'color' => 'Hitam',
            'price' => '300000.00',
            'is_active' => true,
        ]);

        app(InventoryService::class)->adjust($variant, 10, InventoryMovementType::InitialStock);

        return $variant;
    }

    // ---------------------------------------------------------------- context

    public function test_branch_context_accepts_valid_slug_and_rejects_unknown(): void
    {
        $context = app(BranchContext::class);
        $context->forgetCache();

        $this->get('/?cabang=purbalingga')->assertOk()
            ->assertSee('data-branch-map href="'.$this->purbalingga->google_maps_url.'"', false);

        $this->assertSame('purbalingga', session('active_branch_slug'));

        // Unknown branch is rejected and never stored.
        $this->get('/?cabang=tidak-ada')->assertOk();
        $this->assertSame('purbalingga', session('active_branch_slug'));
    }

    public function test_switching_branch_redirects_and_persists_choice(): void
    {
        $this->get(route('branch.switch', ['branch' => 'purbalingga']))->assertRedirect();

        $this->assertSame('purbalingga', session('active_branch_slug'));
    }

    public function test_switching_to_unknown_branch_is_rejected(): void
    {
        $this->post(route('branch.switch'), ['branch' => 'nowhere'])
            ->assertSessionHasErrors('branch');

        $this->postJson(route('branch.switch'), ['branch' => 'nowhere'])
            ->assertStatus(422);

        $this->assertNull(session('active_branch_slug'));
    }

    public function test_json_branch_switch_returns_validated_redirect_and_isolated_cart_count(): void
    {
        $pbg = $this->product($this->purbalingga, 'sepatu-json-pbg');
        $this->post(route('cart.items.store'), ['variant_id' => $pbg->id, 'quantity' => 2])->assertRedirect();

        $response = $this->postJson(route('branch.switch'), [
            'branch' => 'purbalingga',
            'redirect_to' => '/katalog?cabang=purwokerto',
        ])->assertOk()->json();

        $this->assertSame('purbalingga', $response['branch']['slug']);
        $this->assertSame('PBG', $response['branch']['code']);
        $this->assertSame('/katalog?cabang=purbalingga', $response['redirect_url']);
        $this->assertSame(2, $response['cart_item_count']);
        $this->assertSame('purbalingga', session('active_branch_slug'));
        $this->getJson(route('branch.status'))->assertOk()->assertExactJson(['branch' => 'purbalingga']);
    }

    // ---------------------------------------------------------------- catalog

    public function test_catalog_only_shows_products_of_the_active_branch(): void
    {
        $this->product($this->purwokerto, 'sepatu-pur');
        $this->product($this->purbalingga, 'sepatu-pbg');

        $this->get('/katalog?cabang=purwokerto')
            ->assertOk()
            ->assertSee('Sepatu PUR sepatu-pur')
            ->assertDontSee('Sepatu PBG sepatu-pbg');

        $this->get('/katalog?cabang=purbalingga')
            ->assertOk()
            ->assertSee('Sepatu PBG sepatu-pbg')
            ->assertDontSee('Sepatu PUR sepatu-pur');
    }

    public function test_product_of_another_branch_returns_404(): void
    {
        $pur = $this->product($this->purwokerto, 'sepatu-pur');
        $pbg = $this->product($this->purbalingga, 'sepatu-pbg');

        $this->get('/produk/'.$pur->product->slug.'?cabang=purwokerto')->assertOk();
        $this->get('/produk/'.$pbg->product->slug.'?cabang=purwokerto')->assertNotFound();

        $this->get('/produk/'.$pbg->product->slug.'?cabang=purbalingga')->assertOk();
    }

    // -------------------------------------------------------------------- cart

    public function test_cart_is_isolated_per_branch_and_survives_switching(): void
    {
        $pur = $this->product($this->purwokerto, 'sepatu-pur');
        $pbg = $this->product($this->purbalingga, 'sepatu-pbg');

        // Add PUR product while PUR is active.
        $this->post(route('cart.items.store'), ['variant_id' => $pur->id, 'quantity' => 1])
            ->assertRedirect();
        $this->assertDatabaseHas('cart_items', ['product_variant_id' => $pur->id]);

        // Add a PBG variant without switching branches: the variant's own
        // branch owns the cart, so the PBG cart receives it while the PUR cart
        // is left untouched (no cross-branch mixing).
        $this->post(route('cart.items.store'), ['variant_id' => $pbg->id, 'quantity' => 2])
            ->assertRedirect();

        $this->assertDatabaseHas('cart_items', ['product_variant_id' => $pbg->id, 'quantity' => 2]);
        $this->assertDatabaseHas('cart_items', ['product_variant_id' => $pur->id, 'quantity' => 1]);

        // Switching to PBG shows the PBG cart only.
        $this->get(route('branch.switch', ['branch' => 'purbalingga']))->assertRedirect();
        $this->get(route('cart'))
            ->assertOk()
            ->assertSee('Sepatu PBG sepatu-pbg')
            ->assertDontSee('Sepatu PUR sepatu-pur');

        // Switching back: the PUR cart still holds its own line.
        $this->get(route('branch.switch', ['branch' => 'purwokerto']))->assertRedirect();
        $this->get(route('cart'))
            ->assertOk()
            ->assertSee('Sepatu PUR sepatu-pur')
            ->assertDontSee('Sepatu PBG sepatu-pbg');

        // Two distinct branch carts exist.
        $this->assertSame(2, Cart::query()->count());
    }

    public function test_switching_branch_does_not_clear_or_merge_other_cart(): void
    {
        $pur = $this->product($this->purwokerto, 'sepatu-pur');
        $pbg = $this->product($this->purbalingga, 'sepatu-pbg');

        $this->withSession(['active_branch_slug' => 'purwokerto'])
            ->post(route('cart.items.store'), ['variant_id' => $pur->id, 'quantity' => 1]);

        // Explicit switch to PBG then back; PUR items must survive.
        $this->post(route('branch.switch'), ['branch' => 'purbalingga'])->assertRedirect();
        $this->withSession(['active_branch_slug' => 'purbalingga'])
            ->post(route('cart.items.store'), ['variant_id' => $pbg->id, 'quantity' => 1]);

        $this->post(route('branch.switch'), ['branch' => 'purwokerto'])->assertRedirect();

        $this->assertDatabaseHas('cart_items', ['product_variant_id' => $pur->id, 'quantity' => 1]);
        $this->assertDatabaseHas('cart_items', ['product_variant_id' => $pbg->id, 'quantity' => 1]);
    }

    public function test_adding_a_product_from_another_branch_into_a_selected_branch_cart_is_rejected(): void
    {
        $pbg = $this->product($this->purbalingga, 'sepatu-pbg');

        // Asking explicitly for a PUR cart while adding a PBG variant must fail.
        $this->expectException(\DomainException::class);

        app(CartService::class)->add($pbg, 1, $this->purwokerto);
    }

    // ---------------------------------------------------------------- checkout

    public function test_checkout_stamps_branch_and_order_number_uses_branch_code(): void
    {
        config(['shipping.provider' => 'mock']);
        $this->seedCheckoutRegions();

        $variant = $this->product($this->purbalingga, 'sepatu-pbg');

        $customer = Customer::create([
            'name' => 'Pembeli PBG',
            'email' => 'pembeli-pbg@example.test',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $cart = Cart::create([
            'branch_id' => $this->purbalingga->id,
            'customer_id' => $customer->id,
            'token' => 'pbg-cart-token',
            'expires_at' => now()->addDay(),
        ]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $variant->id, 'quantity' => 1]);

        $this->actingAs($customer, 'customer')
            ->withSession(['active_branch_slug' => 'purbalingga', 'guest_cart_token' => 'pbg-cart-token', 'checkout_token' => 'tok-pbg']);

        $rates = $this->postJson(route('checkout.shipping-rates'), [
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'postal_code' => '53111',
            'address' => 'Jalan Uji 1',
        ])->assertOk()->json('rates');

        $this->post(route('checkout.store'), [
            'checkout_token' => 'tok-pbg',
            'terms' => '1',
            'shipping_service' => $rates[0]['service'],
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'postal_code' => '53111',
            'address' => 'Jalan Uji 1',
            'recipient_name' => 'Pembeli PBG',
            'recipient_phone' => '08123456789',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $order = Order::query()->latest('id')->firstOrFail();

        $this->assertSame($this->purbalingga->id, (int) $order->branch_id);
        $this->assertSame('PBG', $order->branch_code);
        $this->assertStringStartsWith('PS-PBG-', $order->order_number);
    }

    public function test_checkout_rejects_a_mixed_branch_cart(): void
    {
        config(['shipping.provider' => 'mock']);
        $this->seedCheckoutRegions();

        $pur = $this->product($this->purwokerto, 'sepatu-pur');
        $pbg = $this->product($this->purbalingga, 'sepatu-pbg');

        $customer = Customer::create([
            'name' => 'Pembeli Campur',
            'email' => 'pembeli-campur@example.test',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // A cart tagged to PUR but containing a PBG line (e.g. tampered state).
        $cart = Cart::create([
            'branch_id' => $this->purwokerto->id,
            'customer_id' => $customer->id,
            'token' => 'mixed-token',
            'expires_at' => now()->addDay(),
        ]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $pur->id, 'quantity' => 1]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $pbg->id, 'quantity' => 1]);

        $this->actingAs($customer, 'customer')
            ->withSession(['active_branch_slug' => 'purwokerto', 'guest_cart_token' => 'mixed-token', 'checkout_token' => 'tok-mix']);

        $rates = $this->postJson(route('checkout.shipping-rates'), [
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'postal_code' => '53111',
            'address' => 'Jalan Uji 1',
        ])->json('rates');

        $response = $this->post(route('checkout.store'), [
            'checkout_token' => 'tok-mix',
            'terms' => '1',
            'shipping_service' => $rates[0]['service'] ?? 'mock:mock-reg',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Purwokerto Kulon',
            'postal_code' => '53111',
            'address' => 'Jalan Uji 1',
            'recipient_name' => 'Pembeli Campur',
            'recipient_phone' => '08123456789',
        ]);

        $this->assertSame(0, Order::query()->count(), 'A mixed-branch cart must never create an order.');
    }

    // ------------------------------------------------------------------ promos

    public function test_voucher_is_only_valid_in_its_branch_unless_global(): void
    {
        $service = app(PromotionService::class);

        $purPromo = Promotion::create([
            'branch_id' => $this->purwokerto->id,
            'code' => 'PUR10',
            'name' => 'Diskon PUR',
            'type' => 'percent',
            'value' => 10,
            'minimum_purchase' => 0,
            'is_active' => true,
        ]);

        $globalPromo = Promotion::create([
            'branch_id' => null,
            'applies_to_all_branches' => true,
            'code' => 'GLOBAL10',
            'name' => 'Diskon Global',
            'type' => 'percent',
            'value' => 10,
            'minimum_purchase' => 0,
            'is_active' => true,
        ]);

        $this->assertNotNull($service->resolve('PUR10', 100000, $this->purwokerto));

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('hanya berlaku di cabang lain');

        $service->resolve('PUR10', 100000, $this->purbalingga);
    }

    public function test_global_voucher_works_in_any_branch(): void
    {
        $service = app(PromotionService::class);

        Promotion::create([
            'branch_id' => null,
            'applies_to_all_branches' => true,
            'code' => 'GLOBAL10',
            'name' => 'Diskon Global',
            'type' => 'percent',
            'value' => 10,
            'minimum_purchase' => 0,
            'is_active' => true,
        ]);

        $this->assertNotNull($service->resolve('GLOBAL10', 100000, $this->purbalingga));
    }

    // ------------------------------------------------------------------- admin

    private function admin(string $role, ?Branch $branch = null): User
    {
        return User::create([
            'name' => 'QA '.$role.' '.($branch?->code() ?? 'ALL'),
            'email' => $role.'-'.($branch?->slug ?? 'all').'-'.uniqid().'@qa.test',
            'password' => 'password',
            'role' => $role,
            'branch_id' => $branch?->id,
            'is_active' => true,
        ]);
    }

    public function test_branch_admin_only_sees_own_branch_products(): void
    {
        $this->product($this->purwokerto, 'sepatu-pur');
        $this->product($this->purbalingga, 'sepatu-pbg');

        $purAdmin = $this->admin(User::ROLE_ADMIN, $this->purwokerto);

        $this->actingAs($purAdmin)
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Sepatu PUR sepatu-pur')
            ->assertDontSee('Sepatu PBG sepatu-pbg');
    }

    public function test_super_admin_sees_all_branches_products(): void
    {
        $this->product($this->purwokerto, 'sepatu-pur');
        $this->product($this->purbalingga, 'sepatu-pbg');

        $superAdmin = $this->admin(User::ROLE_ADMIN, null);

        $this->actingAs($superAdmin)
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Sepatu PUR sepatu-pur')
            ->assertSee('Sepatu PBG sepatu-pbg');
    }

    public function test_branch_admin_cannot_access_another_branch_product(): void
    {
        $pur = $this->product($this->purwokerto, 'sepatu-pur');
        $pbgAdmin = $this->admin(User::ROLE_ADMIN, $this->purbalingga);

        $this->actingAs($pbgAdmin)
            ->get(route('admin.products.edit', $pur->product))
            ->assertForbidden();
    }

    public function test_branch_admin_only_sees_own_branch_orders(): void
    {
        $purOrder = Order::create([
            'branch_id' => $this->purwokerto->id,
            'order_number' => 'PS-PUR-20260101-AAAAAA',
            'access_token' => 'tok-pur-order',
            'recipient_name' => 'Pelanggan PUR',
            'recipient_phone' => '0811111111',
            'address' => 'Alamat PUR',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'shipping_service' => 'mock:mock-reg',
            'shipping_cost' => 0,
            'subtotal' => 100000,
            'discount_total' => 0,
            'grand_total' => 100000,
            'payment_status' => PaymentStatus::Paid,
            'order_status' => OrderStatus::Processing,
            'placed_at' => now(),
        ]);

        $pbgOrder = Order::create([
            'branch_id' => $this->purbalingga->id,
            'order_number' => 'PS-PBG-20260101-BBBBBB',
            'access_token' => 'tok-pbg-order',
            'recipient_name' => 'Pelanggan PBG',
            'recipient_phone' => '0822222222',
            'address' => 'Alamat PBG',
            'province' => 'Jawa Tengah',
            'city' => 'Purbalingga',
            'district' => 'Purbalingga',
            'shipping_service' => 'mock:mock-reg',
            'shipping_cost' => 0,
            'subtotal' => 100000,
            'discount_total' => 0,
            'grand_total' => 100000,
            'payment_status' => PaymentStatus::Paid,
            'order_status' => OrderStatus::Processing,
            'placed_at' => now(),
        ]);

        $pbgAdmin = $this->admin(User::ROLE_ADMIN, $this->purbalingga);

        $this->actingAs($pbgAdmin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee($pbgOrder->order_number)
            ->assertDontSee($purOrder->order_number);

        // And cannot open the PUR order directly.
        $this->actingAs($pbgAdmin)
            ->get(route('admin.orders.show', $purOrder))
            ->assertForbidden();
    }

    public function test_super_admin_branch_query_filter_scopes_products(): void
    {
        $this->product($this->purwokerto, 'sepatu-pur');
        $this->product($this->purbalingga, 'sepatu-pbg');
        $superAdmin = $this->admin(User::ROLE_ADMIN, null);

        $this->actingAs($superAdmin)
            ->get(route('admin.products.index', ['cabang' => 'purbalingga']))
            ->assertOk()
            ->assertSee('Sepatu PBG sepatu-pbg')
            ->assertDontSee('Sepatu PUR sepatu-pur');

        $this->actingAs($superAdmin)
            ->get(route('admin.products.index', ['cabang' => 'all']))
            ->assertOk()
            ->assertSee('Sepatu PUR sepatu-pur')
            ->assertSee('Sepatu PBG sepatu-pbg');
    }

    public function test_super_admin_branch_switcher_scopes_queries(): void
    {
        $this->product($this->purwokerto, 'sepatu-pur');
        $this->product($this->purbalingga, 'sepatu-pbg');

        $superAdmin = $this->admin(User::ROLE_ADMIN, null);

        $this->actingAs($superAdmin)
            ->withSession([BranchScope::ADMIN_SESSION_KEY => 'purbalingga'])
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Sepatu PBG sepatu-pbg')
            ->assertDontSee('Sepatu PUR sepatu-pur');
    }

    // ---------------------------------------------------------------- shipping

    public function test_shipping_origin_follows_the_carts_branch(): void
    {
        $purVariant = $this->product($this->purwokerto, 'sepatu-pur');
        $pbgVariant = $this->product($this->purbalingga, 'sepatu-pbg');

        $purCart = Cart::create(['branch_id' => $this->purwokerto->id, 'token' => 'c-pur', 'expires_at' => now()->addDay()]);
        $pbgCart = Cart::create(['branch_id' => $this->purbalingga->id, 'token' => 'c-pbg', 'expires_at' => now()->addDay()]);

        $service = app(ShippingService::class);

        $purOrigin = $service->originFor($purCart);
        $pbgOrigin = $service->originFor($pbgCart);

        $this->assertEqualsWithDelta(-7.416791134734331, $purOrigin['latitude'], 0.0001);
        $this->assertEqualsWithDelta(109.24327861071106, $purOrigin['longitude'], 0.0001);
        $this->assertEqualsWithDelta(-7.390294135230141, $pbgOrigin['latitude'], 0.0001);
        $this->assertEqualsWithDelta(109.36816395089798, $pbgOrigin['longitude'], 0.0001);

        $this->assertStringContainsString('Purwokerto', $purOrigin['address']);
        $this->assertStringContainsString('Purbalingga', $pbgOrigin['address']);
    }

    public function test_biteship_order_payload_uses_the_orders_branch_origin(): void
    {
        $variant = $this->product($this->purbalingga, 'sepatu-pbg');

        $order = Order::create([
            'branch_id' => $this->purbalingga->id,
            'order_number' => 'PS-PBG-20260101-CCCCCC',
            'access_token' => 'tok-pbg-ship',
            'recipient_name' => 'Pelanggan PBG',
            'recipient_phone' => '0822222222',
            'address' => 'Alamat PBG',
            'province' => 'Jawa Tengah',
            'city' => 'Purbalingga',
            'district' => 'Purbalingga',
            'shipping_service' => 'jne:reg',
            'shipping_cost' => 10000,
            'subtotal' => 100000,
            'discount_total' => 0,
            'grand_total' => 110000,
            'payment_status' => PaymentStatus::Paid,
            'order_status' => OrderStatus::Processing,
            'shipping_rate_snapshot' => ['courier' => 'jne', 'service' => 'reg'],
            'placed_at' => now(),
        ]);

        $order->items()->create([
            'product_variant_id' => $variant->id,
            'product_name' => 'Sepatu PBG',
            'sku' => $variant->sku,
            'variant_size' => '42',
            'variant_color' => 'Hitam',
            'unit_price' => 100000,
            'quantity' => 1,
            'line_total' => 100000,
        ]);

        Http::fake([
            'api.biteship.com/v1/orders' => Http::response([
                'success' => true,
                'id' => 'biteship-1',
                'courier' => ['waybill_id' => 'WB1'],
            ], 200),
        ]);

        config([
            'shipping.provider' => 'biteship',
            'shipping.biteship.api_key' => 'test-key',
            'shipping.biteship.base_url' => 'https://api.biteship.com',
            'shipping.biteship.shipper_name' => 'Planet Shoes Global (env)',
            'shipping.biteship.shipper_phone' => '0800000000',
            'shipping.biteship.shipper_address' => 'Env address',
            'shipping.biteship.shipper_postal_code' => '00000',
        ]);

        app(BiteshipShipmentService::class)->ensureShipmentForOrder($order);

        // The origin snapshot is persisted on the shipment for auditability.
        $shipment = $order->shipment()->first();
        $this->assertNotNull($shipment?->origin_snapshot);
        $this->assertStringContainsString('Purbalingga', (string) ($shipment->origin_snapshot['address'] ?? ''));
        $this->assertStringContainsString('53317', (string) ($shipment->origin_snapshot['postal_code'] ?? ''));
        $this->assertSame('Planet Shoes Purbalingga', $shipment->origin_snapshot['name'] ?? null);
    }

    // ------------------------------------------------------------------ branch

    public function test_branch_master_data_is_exposed_with_coordinates_and_maps(): void
    {
        $pur = Branch::query()->where('slug', 'purwokerto')->firstOrFail();
        $pbg = Branch::query()->where('slug', 'purbalingga')->firstOrFail();

        $this->assertSame('PUR', $pur->code());
        $this->assertSame('PBG', $pbg->code());
        $this->assertSame('53114', $pur->postalCode());
        $this->assertSame('53317', $pbg->postalCode());
        $this->assertNotNull($pur->coordinates());
        $this->assertNotNull($pbg->coordinates());
        $this->assertStringContainsString('maps.app.goo.gl/sxdBLd9Rt18hWR4Z8', (string) $pur->google_maps_url);
        $this->assertStringContainsString('maps.app.goo.gl/W7xuAe4ABowzvxXp6', (string) $pbg->google_maps_url);
    }

    // ------------------------------------------------------------ DOIT webhook

    private function paidOrderFor(Branch $branch, string $number): Order
    {
        return Order::create([
            'branch_id' => $branch->id,
            'branch_code' => $branch->code(),
            'order_number' => $number,
            'access_token' => 'tok-'.strtolower($number),
            'recipient_name' => 'Pelanggan '.$branch->code(),
            'recipient_phone' => '081200000000',
            'address' => 'Jalan Uji 1',
            'province' => 'Jawa Tengah',
            'city' => $branch->slug === 'purbalingga' ? 'Purbalingga' : 'Purwokerto',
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

    private function doitWebhook(array $payload)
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
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_PAYBRIDGE_SIGNATURE' => "t={$ts},v1={$sig}",
            ],
            $body,
        );
    }

    private function configureDoitWebhook(): void
    {
        config([
            'payment.doit.enabled' => true,
            'payment.doit.api_key' => 'pb_test_branch_key',
            'payment.doit.base_url' => 'https://doit.example.test',
            'payment.doit.webhook_secret' => 'doit-webhook-secret',
            'payment.doit.webhook_tolerance_seconds' => 300,
        ]);
    }

    public function test_doit_webhook_marks_payment_paid_and_keeps_the_branch(): void
    {
        $this->configureDoitWebhook();

        $order = $this->paidOrderFor($this->purbalingga, 'PS-PBG-20260101-DOIT01');

        $payment = Payment::create([
            'order_id' => $order->id,
            'branch_id' => $this->purbalingga->id,
            'provider' => 'doit',
            'method' => 'doit_qris',
            'provider_reference' => $order->order_number.'-'.$order->id,
            'amount' => '500000.00',
            'currency' => 'IDR',
            'status' => PaymentStatus::Pending,
        ]);

        $this->doitWebhook([
            'id' => 'evt-branch-1',
            'type' => 'payment.paid',
            'data' => [
                'id' => 'doit-pay-1',
                'reference' => $payment->provider_reference,
                'status' => 'paid',
                'amount' => 500000,
                'currency' => 'IDR',
            ],
        ])->assertOk();

        $payment->refresh();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame($this->purbalingga->id, (int) $payment->branch_id, 'Payment keeps the order branch.');

        $order->refresh();
        $this->assertSame($this->purbalingga->id, (int) $order->branch_id);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
    }

    public function test_doit_webhook_is_idempotent_for_duplicate_events(): void
    {
        $this->configureDoitWebhook();

        $order = $this->paidOrderFor($this->purwokerto, 'PS-PUR-20260101-DOIT02');

        $payment = Payment::create([
            'order_id' => $order->id,
            'branch_id' => $this->purwokerto->id,
            'provider' => 'doit',
            'method' => 'doit_qris',
            'provider_reference' => $order->order_number.'-'.$order->id,
            'amount' => '500000.00',
            'currency' => 'IDR',
            'status' => PaymentStatus::Pending,
        ]);

        $payload = [
            'id' => 'evt-branch-dup',
            'type' => 'payment.paid',
            'data' => [
                'id' => 'doit-pay-2',
                'reference' => $payment->provider_reference,
                'status' => 'paid',
                'amount' => 500000,
                'currency' => 'IDR',
            ],
        ];

        $this->doitWebhook($payload)->assertOk();
        $this->doitWebhook($payload)->assertOk();

        // Only one notification row may be recorded for that provider event id.
        $notifications = PaymentNotification::query()
            ->where('provider_event_id', 'evt-branch-dup')
            ->get();

        $this->assertCount(1, $notifications);
    }

    public function test_doit_webhook_with_an_invalid_signature_is_rejected(): void
    {
        $this->configureDoitWebhook();

        $order = $this->paidOrderFor($this->purwokerto, 'PS-PUR-20260101-DOIT03');

        $payment = Payment::create([
            'order_id' => $order->id,
            'branch_id' => $this->purwokerto->id,
            'provider' => 'doit',
            'method' => 'doit_qris',
            'provider_reference' => $order->order_number.'-'.$order->id,
            'amount' => '500000.00',
            'currency' => 'IDR',
            'status' => PaymentStatus::Pending,
        ]);

        $body = json_encode([
            'id' => 'evt-branch-bad-sig',
            'type' => 'payment.paid',
            'data' => [
                'id' => 'doit-pay-3',
                'reference' => $payment->provider_reference,
                'status' => 'paid',
                'amount' => 500000,
                'currency' => 'IDR',
            ],
        ], JSON_THROW_ON_ERROR);

        $this->call(
            'POST',
            route('webhooks.payment', ['provider' => 'doit']),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_PAYBRIDGE_SIGNATURE' => 'forged-signature',
            ],
            $body,
        )->assertStatus(400);

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
    }
}
