<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Models\Branch;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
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
 * Instant Planet Shoes (internal courier) + shipping-rate caching tests.
 *
 * Covers the 15 km radius rule from the Purwokerto branch, missing-coordinate
 * behaviour, rate cache invalidation on address/cart change, and the JSON
 * shape the checkout card UI consumes.
 */
class InstantDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN_LAT = -7.41683976;

    private const ORIGIN_LNG = 109.24276048;

    private ProductVariant $variant;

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
                'latitude' => self::ORIGIN_LAT,
                'longitude' => self::ORIGIN_LNG,
            ],
            'shipping.default_item_weight_grams' => 850,
            'shipping.instant.enabled' => true,
            'shipping.instant.radius_km' => 15,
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
            'weight_grams' => 850,
            'is_active' => true,
        ]);
        app(InventoryService::class)->adjust($this->variant, 10, InventoryMovementType::InitialStock);

        // The designated Purwokerto branch with verified coordinates and the
        // 15 km instant radius enabled.
        Branch::create([
            'name' => 'Planet Shoes Purwokerto',
            'slug' => 'purwokerto',
            'address' => 'Jl. Contoh No. 1, Purwokerto',
            'city' => 'Purwokerto',
            'province' => 'Jawa Tengah',
            'postal_code' => '53111',
            'latitude' => self::ORIGIN_LAT,
            'longitude' => self::ORIGIN_LNG,
            'is_active' => true,
            'instant_delivery_enabled' => true,
            'instant_delivery_radius_km' => 15,
            'instant_open_time' => '09:00',
            'instant_close_time' => '21:00',
            'instant_cutoff_time' => '20:00',
        ]);
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::create(2026, 12, 31, 14, 0, 0, 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeCart(string $token = 'cart-instant'): Cart
    {
        $cart = Cart::create(['token' => $token, 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);

        return $cart;
    }

    private function destination(float $latitude, float $longitude): ShippingAddress
    {
        return new ShippingAddress(
            'Jawa Tengah',
            'Purwokerto',
            'Purwokerto Timur',
            '53111',
            'Jl. Tujuan 1',
            $latitude,
            $longitude,
        );
    }

    private function actingAsVerifiedCustomer(): Customer
    {
        $customer = Customer::create([
            'name' => 'Pembeli Uji',
            'email' => 'instant-'.uniqid().'@example.test',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->actingAs($customer, 'customer');

        return $customer;
    }

    public function test_instant_available_within_15km_radius(): void
    {
        // ~1 km north of the branch (inside 15 km).
        $result = app(InstantDeliveryProvider::class)->evaluate($this->destination(-7.4160, 109.2396));

        $this->assertTrue($result['available']);
        $this->assertLessThan(15, $result['distance_km']);
        $this->assertSame('planet-shoes-instant', $result['rate']['provider']);
        $this->assertSame('instant-planet-shoes', $result['rate']['service']);
        $this->assertSame(0, $result['rate']['cost_cents']);
        $this->assertStringContainsString('Gratis ongkir', $result['reason']);
    }

    public function test_instant_rejected_outside_15km_radius(): void
    {
        // ~30 km away (outside the 15 km radius).
        $result = app(InstantDeliveryProvider::class)->evaluate($this->destination(-7.15, 109.2396));

        $this->assertFalse($result['available']);
        $this->assertGreaterThan(15, $result['distance_km']);
        $this->assertNull($result['rate']);
        $this->assertStringContainsString('Di luar radius 15 km', $result['reason']);
    }

    public function test_instant_radius_is_inclusive_and_never_exceeds_15km(): void
    {
        Branch::where('slug', Branch::PURWOKERTO)->update(['instant_delivery_radius_km' => 50]);
        $provider = app(InstantDeliveryProvider::class);
        $boundary = self::ORIGIN_LAT + rad2deg(15 / 6371);
        $atLimit = $provider->evaluate($this->destination($boundary, self::ORIGIN_LNG));
        $pastLimit = $provider->evaluate($this->destination($boundary + 0.000001, self::ORIGIN_LNG));

        $this->assertTrue($atLimit['available']);
        $this->assertSame(15.0, $atLimit['distance_km']);
        $this->assertSame(0, $atLimit['rate']['cost_cents']);
        $this->assertFalse($pastLimit['available']);
        $this->assertSame(15, $pastLimit['max_radius_km']);
        $this->assertSame('out_of_radius', $pastLimit['reason_code']);
    }

    public function test_instant_requires_destination_coordinates(): void
    {
        $result = app(InstantDeliveryProvider::class)->evaluate(
            new ShippingAddress('Jawa Tengah', 'Purwokerto', 'Purwokerto Timur', '53111', 'Jl. Tujuan', null, null)
        );

        $this->assertFalse($result['available']);
        $this->assertNull($result['distance_km']);
        $this->assertStringContainsString('koordinat', $result['reason']);
    }

    public function test_instant_disabled_when_origin_coordinates_missing(): void
    {
        // Drop the branch row and unset the config fallback: no origin means
        // instant delivery is disabled rather than guessed.
        Branch::query()->delete();
        config([
            'shipping.origin.latitude' => null,
            'shipping.origin.longitude' => null,
        ]);

        $result = app(InstantDeliveryProvider::class)->evaluate($this->destination(-7.4249, 109.2396));

        $this->assertFalse($result['available']);
        $this->assertNull($result['rate']);
        $this->assertStringContainsString('belum aktif', $result['reason']);
    }

    public function test_rates_include_instant_even_when_biteship_fails(): void
    {
        // Instant is additive: a carrier API failure must not hide a free
        // internal instant rate that is inside the radius.
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response(['success' => false, 'error' => 'boom'], 500),
        ]);

        $cart = $this->makeCart();

        $rates = app(ShippingService::class)->rates($this->destination(-7.4249, 109.2396), $cart);

        $services = array_column($rates, 'service');
        $this->assertContains('instant-planet-shoes', $services);
    }

    public function test_rate_cache_is_invalidated_when_address_changes(): void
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

        $cart = $this->makeCart();
        $service = app(ShippingService::class);

        $service->rates($this->destination(-7.4249, 109.2396), $cart);

        // Same address → cached rate is reused.
        $this->assertNotNull($service->rateByService($cart, 'jne:reg', $this->destination(-7.4249, 109.2396)));

        // Different address → the cached rate set is rejected.
        $this->assertNull($service->rateByService($cart, 'jne:reg', $this->destination(-7.15, 109.2396)));
    }

    public function test_rate_cache_is_invalidated_when_cart_changes(): void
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

        $cart = $this->makeCart();
        $service = app(ShippingService::class);
        $address = $this->destination(-7.4249, 109.2396);

        $service->rates($address, $cart);
        $this->assertNotNull($service->rateByService($cart, 'jne:reg', $address));

        // Change quantity → cart fingerprint changes → cache rejected.
        CartItem::query()->where('cart_id', $cart->id)->update(['quantity' => 3]);

        $this->assertNull($service->rateByService($cart->fresh(), 'jne:reg', $address));
    }

    public function test_shipping_rates_endpoint_returns_grouped_instant_and_couriers(): void
    {
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::create(2026, 12, 31, 19, 55, 0, 'Asia/Jakarta'));
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response([
                'success' => true,
                'pricing' => [
                    [
                        'courier_code' => 'grab',
                        'courier_name' => 'GrabExpress',
                        'courier_service_code' => 'instant',
                        'courier_service_name' => 'Instant',
                        'price' => 10000,
                        'duration' => '1 - 3 hours',
                    ],
                    [
                        'courier_code' => 'jnt',
                        'courier_name' => 'J&T Express',
                        'courier_service_code' => 'ez',
                        'courier_service_name' => 'EZ',
                        'price' => 7000,
                        'duration' => '2 - 3 days',
                    ],
                    [
                        'courier_code' => 'jne',
                        'courier_name' => 'JNE',
                        'courier_service_code' => 'reg',
                        'courier_service_name' => 'Reguler',
                        'price' => 18000,
                        'duration' => '2 - 3 days',
                    ],
                ],
            ], 200),
        ]);

        $cart = $this->makeCart('cart-endpoint');
        $this->actingAsVerifiedCustomer();
        $this->withSession(['guest_cart_token' => $cart->token, 'checkout_token' => 'instant-checkout']);

        $destination = [
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Purwokerto Timur',
            'village' => 'Purwokerto',
            'postal_code' => '53111',
            'address' => 'Jl. Tujuan 1',
            'latitude' => self::ORIGIN_LAT,
            'longitude' => self::ORIGIN_LNG,
        ];
        $response = $this->postJson(route('checkout.shipping-rates'), $destination)->assertOk();

        $json = $response->json();

        // Instant Planet Shoes available (destination is at the origin).
        $this->assertTrue($json['instant']['available']);
        $this->assertSame(0.0, (float) $json['instant']['distance_km']);

        // Grouped couriers: Grab, J&T, JNE each carry their logo + services.
        $grouped = collect($json['grouped']['couriers'])->keyBy('code');
        $this->assertTrue($grouped['grab']['available']);
        $this->assertSame('/assets/courier-grab.svg', $grouped['grab']['logo_url']);
        $this->assertTrue($grouped['jnt']['available']);
        $this->assertTrue($grouped['jne']['available']);

        $grabInstant = collect($grouped['grab']['services'])->firstWhere('service_code', 'instant');
        $this->assertNotNull($grabInstant);
        $this->assertSame('grab:instant', $grabInstant['service']);
        $this->assertSame(1000000, $grabInstant['price']);
        $this->assertSame('1–3 jam', $grabInstant['etd']);
        $this->assertSame('/assets/service-grab-instant.svg', $grabInstant['icon_url']);
        $this->assertNotEmpty($grabInstant['description']);

        // The instant rate is also in the flat `rates` list, with the internal
        // provider so the checkout can route it correctly.
        $flatInstant = collect($json['rates'])->firstWhere('service', 'instant-planet-shoes');
        $this->assertNotNull($flatInstant);
        $this->assertSame('planet-shoes-instant', $flatInstant['provider']);
        $this->assertSame('instant', $flatInstant['courier']);

        // Checkout must re-evaluate the dispatch date even if the quote was fetched before cutoff.
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::create(2026, 12, 31, 20, 5, 0, 'Asia/Jakarta'));
        $this->post(route('checkout.store'), $destination + [
            'checkout_token' => 'instant-checkout',
            'terms' => '1',
            'recipient_name' => 'Pembeli Uji',
            'recipient_phone' => '081200000000',
            'shipping_service' => 'instant-planet-shoes',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->assertSame('planet-shoes-instant', $order->shipping_provider);
        $this->assertSame(0.0, (float) $order->shipping_cost);
        $this->assertStringContainsString('01 Jan 2027, pukul 09:00 WIB', $order->shipping_rate_snapshot['etd']);
    }

    public function test_shipping_rates_endpoint_marks_instant_unavailable_outside_radius(): void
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

        $cart = $this->makeCart('cart-far');
        $this->actingAsVerifiedCustomer();
        $this->withSession(['guest_cart_token' => $cart->token]);

        $response = $this->postJson(route('checkout.shipping-rates'), [
            'province' => 'Jawa Tengah',
            'city' => 'Cilacap',
            'district' => 'Cilacap Selatan',
            'village' => 'Cilacap',
            'postal_code' => '53211',
            'address' => 'Jl. Jauh 1',
            'latitude' => -7.70,
            'longitude' => 109.03,
        ])->assertOk();

        $json = $response->json();

        $this->assertFalse($json['instant']['available']);
        $this->assertStringContainsString('Di luar radius 15 km', $json['instant']['reason']);
        $this->assertNull(collect($json['rates'])->firstWhere('service', 'instant-planet-shoes'));
    }

    public function test_shipping_rates_endpoint_rejects_stale_address_on_submit(): void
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

        $cart = $this->makeCart('cart-stale');
        $this->actingAsVerifiedCustomer();
        $this->withSession(['guest_cart_token' => $cart->token, 'checkout_token' => 'tok-1']);

        $this->postJson(route('checkout.shipping-rates'), [
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Purwokerto Timur',
            'village' => 'Purwokerto',
            'postal_code' => '53111',
            'address' => 'Jl. Tujuan 1',
            'latitude' => self::ORIGIN_LAT,
            'longitude' => self::ORIGIN_LNG,
        ])->assertOk();

        // Submit with a different (but valid) destination than the one quoted → rejected.
        $this->post(route('checkout.store'), [
            'checkout_token' => 'tok-1',
            'terms' => '1',
            'recipient_name' => 'Pembeli Uji',
            'recipient_phone' => '081200000000',
            'address' => 'Jl. Tujuan 1',
            'province' => 'Jawa Tengah',
            'city' => 'Cilacap',
            'district' => 'Cilacap Selatan',
            'village' => 'Cilacap',
            'postal_code' => '53111',
            'latitude' => self::ORIGIN_LAT,
            'longitude' => self::ORIGIN_LNG,
            'shipping_service' => 'jne:reg',
        ])->assertSessionHasErrors('shipping_service');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_checkout_page_renders_shipping_ui_hooks(): void
    {
        $cart = $this->makeCart('cart-page');
        $this->actingAsVerifiedCustomer();
        $this->withSession(['guest_cart_token' => $cart->token]);

        $response = $this->get(route('checkout.show'))->assertOk();

        // The new shipping card UI, debounce/abort hooks and hidden coordinate
        // inputs are present in the rendered checkout page.
        $response->assertSee('shipping-status', false)
            ->assertSee('calculate-shipping', false)
            ->assertDontSee('id="refresh-shipping"', false)
            ->assertSee('Perbarui ongkir')
            ->assertSee('Total sementara')
            ->assertSee('AbortController', false)
            ->assertSee('/assets/courier-instant.svg', false)
            ->assertSee('name="latitude"', false)
            ->assertSee('name="longitude"', false);
    }
}
