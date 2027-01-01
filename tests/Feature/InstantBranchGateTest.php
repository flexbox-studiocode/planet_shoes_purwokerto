<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Models\Branch;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Inventory\InventoryService;
use App\Services\Shipping\InstantDeliveryProvider;
use App\Services\Shipping\ShippingAddress;
use App\Services\Shipping\ShippingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Instant Planet Shoes is Purwokerto-only (Milestone 5).
 *
 * A cart from Purbalingga (or any non-designated branch) must NEVER receive
 * an instant rate, even when that branch has coordinates and even if its
 * `instant_delivery_enabled` flag is on. The origin must be the verified
 * Purwokerto branch; no config-coordinate fallback is allowed.
 */
class InstantBranchGateTest extends TestCase
{
    use RefreshDatabase;

    private const PUR_LAT = -7.416791134734331;

    private const PUR_LNG = 109.24327861071106;

    private const PBG_LAT = -7.390294135230141;

    private const PBG_LNG = 109.36816395089798;

    private Branch $purwokerto;

    private Branch $purbalingga;

    private ProductVariant $purVariant;

    private ProductVariant $pbgVariant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCheckoutRegions();

        config([
            'shipping.provider' => 'biteship',
            'shipping.biteship.api_key' => 'biteship_test_abcdef',
            'shipping.biteship.base_url' => 'https://api.biteship.com',
            'shipping.biteship.couriers' => ['grab', 'jnt', 'jne'],
            'shipping.biteship.max_couriers' => 3,
            'shipping.biteship.shipper_name' => 'Planet Shoes Purwokerto',
            'shipping.biteship.shipper_phone' => '081200000000',
            'shipping.biteship.shipper_email' => 'store@example.test',
            'shipping.biteship.shipper_organization' => 'Planet Shoes Purwokerto',
            'shipping.biteship.shipper_address' => 'Jl. Contoh No. 1, Purwokerto',
            'shipping.biteship.shipper_postal_code' => '53111',
            'shipping.origin' => [
                'name' => 'Planet Shoes Purwokerto',
                'phone' => '081200000000',
                'address' => 'Jl. Contoh No. 1, Purwokerto',
                'postal_code' => '53111',
                'province' => 'Jawa Tengah',
                'city' => 'Purwokerto',
                'district' => 'Purwokerto Timur',
                'latitude' => self::PUR_LAT,
                'longitude' => self::PUR_LNG,
            ],
            'shipping.default_item_weight_grams' => 850,
            'shipping.instant.enabled' => true,
            'shipping.instant.radius_km' => 15,
            'shipping.instant.branch_slug' => 'purwokerto',
        ]);

        $this->purwokerto = Branch::create([
            'code' => 'PUR',
            'slug' => 'purwokerto',
            'name' => 'Planet Shoes Purwokerto',
            'address' => 'Glempang, Purwokerto Lor, Purwokerto Timur, Banyumas, Jawa Tengah 53114',
            'latitude' => self::PUR_LAT,
            'longitude' => self::PUR_LNG,
            'is_active' => true,
            'instant_delivery_enabled' => true,
            'instant_delivery_radius_km' => 15,
            'instant_open_time' => '09:00',
            'instant_close_time' => '21:00',
            'instant_cutoff_time' => '20:00',
        ]);
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::create(2026, 12, 31, 14, 0, 0, 'Asia/Jakarta'));

        $this->purbalingga = Branch::create([
            'code' => 'PBG',
            'slug' => 'purbalingga',
            'name' => 'Planet Shoes Purbalingga',
            'address' => 'Jl. Jend. Sudirman No.162, Purbalingga, Jawa Tengah 53317',
            'latitude' => self::PBG_LAT,
            'longitude' => self::PBG_LNG,
            'is_active' => true,
            // Deliberately ON: the branch gate must still reject PBG.
            'instant_delivery_enabled' => true,
            'instant_delivery_radius_km' => 15,
        ]);

        $category = Category::create(['name' => 'Sepatu Running', 'slug' => 'sepatu-running', 'is_active' => true]);

        $this->purVariant = $this->variant($category, $this->purwokerto, 'PUR-42');
        $this->pbgVariant = $this->variant($category, $this->purbalingga, 'PBG-42');
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Carbon::setTestNow();
        parent::tearDown();
    }

    private function variant(Category $category, Branch $branch, string $sku): ProductVariant
    {
        $product = Product::create([
            'branch_id' => $branch->id,
            'category_id' => $category->id,
            'name' => 'Sepatu '.$sku,
            'slug' => 'sepatu-'.strtolower($sku),
            'status' => 'active',
        ]);

        $variant = $product->variants()->create([
            'branch_id' => $branch->id,
            'sku' => $sku,
            'size' => '42',
            'color' => 'Hitam',
            'price' => '500000.00',
            'weight_grams' => 850,
            'is_active' => true,
        ]);

        app(InventoryService::class)->adjust($variant, 10, InventoryMovementType::InitialStock);

        return $variant;
    }

    private function cartFor(Branch $branch, ProductVariant $variant, string $token): Cart
    {
        $cart = Cart::create(['branch_id' => $branch->id, 'token' => $token, 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $variant->id, 'quantity' => 1]);

        return $cart;
    }

    private function destination(float $latitude, float $longitude): ShippingAddress
    {
        return new ShippingAddress('Jawa Tengah', 'Purwokerto', 'Purwokerto Timur', '53111', 'Jl. Tujuan 1', $latitude, $longitude);
    }

    public function test_purbalingga_cart_never_gets_instant_even_when_branch_flag_is_on(): void
    {
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response([
                'success' => true,
                'pricing' => [[
                    'courier_code' => 'jne',
                    'courier_name' => 'JNE',
                    'courier_service_code' => 'reg',
                    'courier_service_name' => 'Reguler',
                    'price' => 18000,
                    'duration' => '2 - 3 days',
                ]],
            ], 200),
        ]);

        $pbgCart = $this->cartFor($this->purbalingga, $this->pbgVariant, 'cart-pbg-instant');

        // Destination is right on top of the Purbalingga branch (distance 0).
        $rates = app(ShippingService::class)->rates($this->destination(self::PBG_LAT, self::PBG_LNG), $pbgCart);

        $this->assertNotContains('instant-planet-shoes', array_column($rates, 'service'));

        // instantInfo also reports unavailable with an explanation.
        $info = app(ShippingService::class)->instantInfo($this->destination(self::PBG_LAT, self::PBG_LNG), $pbgCart);
        $this->assertNotNull($info);
        $this->assertFalse($info['available']);
        $this->assertStringContainsString('Purwokerto', $info['reason']);
    }

    public function test_purwokerto_cart_still_gets_instant_inside_radius(): void
    {
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response(['success' => false, 'error' => 'boom'], 500),
        ]);

        $purCart = $this->cartFor($this->purwokerto, $this->purVariant, 'cart-pur-instant');

        $rates = app(ShippingService::class)->rates($this->destination(self::PUR_LAT, self::PUR_LNG), $purCart);

        $this->assertContains('instant-planet-shoes', array_column($rates, 'service'));
    }

    public function test_branch_gate_rejects_branch_with_instant_flag_off(): void
    {
        $this->purwokerto->update(['instant_delivery_enabled' => false]);

        $purCart = $this->cartFor($this->purwokerto, $this->purVariant, 'cart-pur-flagoff');

        $info = app(ShippingService::class)->instantInfo($this->destination(self::PUR_LAT, self::PUR_LNG), $purCart);

        $this->assertFalse($info['available']);
    }

    public function test_instant_disabled_when_branch_has_no_coordinates_and_no_config_fallback(): void
    {
        // No config fallback: an origin without verified coordinates must
        // disable instant rather than guess.
        $this->purwokerto->update(['latitude' => null, 'longitude' => null]);
        config(['shipping.origin.latitude' => null, 'shipping.origin.longitude' => null]);

        $purCart = $this->cartFor($this->purwokerto, $this->purVariant, 'cart-pur-nocoords');

        $info = app(ShippingService::class)->instantInfo($this->destination(self::PUR_LAT, self::PUR_LNG), $purCart);

        $this->assertFalse($info['available']);
        $this->assertStringContainsString('belum aktif', $info['reason']);
    }

    public function test_origin_without_branch_identity_is_rejected(): void
    {
        // Simulates the legacy config-only origin (no slug): the gate rejects.
        $result = app(InstantDeliveryProvider::class)->evaluate($this->destination(self::PUR_LAT, self::PUR_LNG), [
            'name' => 'Legacy Origin',
            'latitude' => self::PUR_LAT,
            'longitude' => self::PUR_LNG,
            'radius_km' => 15,
        ]);

        $this->assertFalse($result['available']);
        $this->assertNull($result['rate']);
    }

    public function test_cache_key_is_bound_to_origin_fingerprint(): void
    {
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response([
                'success' => true,
                'pricing' => [[
                    'courier_code' => 'jne',
                    'courier_name' => 'JNE',
                    'courier_service_code' => 'reg',
                    'courier_service_name' => 'Reguler',
                    'price' => 18000,
                    'duration' => '2 - 3 days',
                ]],
            ], 200),
        ]);

        $purCart = $this->cartFor($this->purwokerto, $this->purVariant, 'cart-pur-cachekey');
        $service = app(ShippingService::class);
        $address = $this->destination(self::PUR_LAT, self::PUR_LNG);

        $service->rates($address, $purCart);
        $this->assertNotNull($service->rateByService($purCart, 'jne:reg', $address));

        // Admin changes the instant radius: the fingerprint changes, so the
        // old cached rate set (with the old radius's instant availability) is
        // no longer reusable.
        $this->purwokerto->update(['instant_delivery_radius_km' => 5]);

        $this->assertNull($service->rateByService($purCart, 'jne:reg', $address));
    }

    public function test_checkout_endpoint_reports_instant_unavailable_for_purbalingga_cart(): void
    {
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response([
                'success' => true,
                'pricing' => [[
                    'courier_code' => 'jne',
                    'courier_name' => 'JNE',
                    'courier_service_code' => 'reg',
                    'courier_service_name' => 'Reguler',
                    'price' => 18000,
                    'duration' => '2 - 3 days',
                ]],
            ], 200),
        ]);

        $pbgCart = $this->cartFor($this->purbalingga, $this->pbgVariant, 'cart-pbg-endpoint');

        $customer = Customer::create([
            'name' => 'Pembeli Uji',
            'email' => 'pbg-'.uniqid().'@example.test',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($customer, 'customer')
            ->withSession([
                'guest_cart_token' => $pbgCart->token,
                'active_branch_slug' => 'purbalingga',
            ]);

        $response = $this->postJson(route('checkout.shipping-rates'), [
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Purwokerto Timur',
            'village' => 'Purwokerto',
            'postal_code' => '53111',
            'address' => 'Jl. Tujuan 1',
            'latitude' => self::PBG_LAT,
            'longitude' => self::PBG_LNG,
        ])->assertOk();

        $json = $response->json();

        $this->assertFalse($json['instant']['available']);
        $this->assertNull(collect($json['rates'])->firstWhere('service', 'instant-planet-shoes'));
    }
}
