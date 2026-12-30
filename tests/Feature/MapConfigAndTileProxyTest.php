<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\Branch;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\District;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use App\Services\Maps\MapConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MapConfigAndTileProxyTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_map_config_never_uses_volunteer_osm_tile_server(): void
    {
        $config = app(MapConfigService::class)->clientConfig();

        $this->assertSame('esri', $config['provider']);
        $this->assertStringNotContainsString('tile.openstreetmap.org', $config['tileUrl']);
        $this->assertStringContainsString('arcgisonline.com', $config['tileUrl']);
        $this->assertSame(10000, $config['timeoutMs']);
        $this->assertSame(19, $config['maxZoom']);
    }

    public function test_blocked_osm_tile_url_in_env_is_rejected_and_falls_back_safely(): void
    {
        config([
            'maps.provider' => 'custom',
            'maps.tile_url' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
        ]);

        $config = app(MapConfigService::class)->clientConfig();

        $this->assertSame('esri', $config['provider']);
        $this->assertStringNotContainsString('tile.openstreetmap.org', $config['tileUrl']);
    }

    public function test_server_api_key_routes_through_proxy_and_never_leaks_to_client_config(): void
    {
        config([
            'maps.provider' => 'maptiler',
            'maps.api_key' => 'secret-maptiler-private-key-999',
            'maps.public_api_key' => '',
            'maps.proxy_enabled' => false,
        ]);

        $config = app(MapConfigService::class)->clientConfig();

        $this->assertTrue($config['usesProxy']);
        $this->assertStringContainsString('/peta/tile/{z}/{x}/{y}', $config['tileUrl']);
        $this->assertStringNotContainsString('secret-maptiler-private-key-999', json_encode($config));
    }

    public function test_keyed_provider_without_key_falls_back_to_esri_safely(): void
    {
        config([
            'maps.provider' => 'maptiler',
            'maps.api_key' => '',
            'maps.public_api_key' => '',
        ]);

        $config = app(MapConfigService::class)->clientConfig();

        $this->assertSame('esri', $config['provider']);
        $this->assertStringContainsString('arcgisonline.com', $config['tileUrl']);
    }

    public function test_tile_proxy_streams_valid_image_and_maps_error_statuses(): void
    {
        config([
            'maps.provider' => 'maptiler',
            'maps.api_key' => 'secret-key-abc',
            'maps.proxy_enabled' => true,
        ]);

        $pngStub = "\x89PNG\r\n\x1a\nfake-png-bytes";

        Http::fake([
            'api.maptiler.com/maps/streets-v2/256/15/26327/17060.png*' => Http::response($pngStub, 200, ['Content-Type' => 'image/png']),
            'api.maptiler.com/maps/streets-v2/256/15/26327/17061.png*' => Http::response('Forbidden', 403),
            'api.maptiler.com/maps/streets-v2/256/15/26327/17062.png*' => Http::response('Rate limit', 429),
            'api.maptiler.com/maps/streets-v2/256/15/26327/17063.png*' => Http::response('Blocked', 200, ['Content-Type' => 'image/png', 'x-blocked' => 'Access denied']),
            'api.maptiler.com/maps/streets-v2/256/15/26327/17064.png*' => Http::response('Error', 500),
        ]);

        $ok = $this->get('/peta/tile/15/26327/17060');
        $ok->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame($pngStub, $ok->getContent());

        $this->get('/peta/tile/15/26327/17061')->assertStatus(403)->assertDontSee('secret-key-abc');
        $this->get('/peta/tile/15/26327/17062')->assertStatus(429)->assertDontSee('secret-key-abc');
        $this->get('/peta/tile/15/26327/17063')->assertStatus(403)->assertDontSee('secret-key-abc');
        $this->get('/peta/tile/15/26327/17064')->assertStatus(502)->assertDontSee('secret-key-abc');
        $this->get('/peta/tile/25/0/0')->assertStatus(404);
    }

    public function test_reverse_geocode_proxy_validates_coordinates_and_sends_compliant_user_agent(): void
    {
        $this->getJson('/peta/reverse-geocode?lat=999&lng=109')->assertStatus(422);
        $this->getJson('/peta/reverse-geocode?lat=-7.41679&lng=999')->assertStatus(422);

        Http::fake([
            'nominatim.openstreetmap.org/reverse*' => Http::response([
                'display_name' => 'Glempang, Purwokerto Lor, Purwokerto Timur, Banyumas, Jawa Tengah, 53114',
                'address' => [
                    'road' => 'Jl. Dr. Angka',
                    'village' => 'Purwokerto Lor',
                    'county' => 'Banyumas',
                    'postcode' => '53114',
                ],
            ], 200),
        ]);

        $this->getJson('/peta/reverse-geocode?lat=-7.41679&lng=109.24328')
            ->assertOk()
            ->assertJsonPath('data.postcode', '53114')
            ->assertJsonPath('data.suburb', 'Purwokerto Lor');

        Http::assertSent(fn ($request) => str_contains($request->header('User-Agent')[0] ?? '', 'PlanetShoesPurwokerto'));
    }

    public function test_permissions_policy_allows_self_geolocation_only_on_account_and_checkout(): void
    {
        $customer = Customer::create([
            'name' => 'Pemilik Akun',
            'email' => 'geo-policy@test.id',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->get('/')
            ->assertOk()
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $this->actingAs($customer, 'customer')
            ->get(route('customer.profile'))
            ->assertOk()
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self)')
            ->assertSee('id="map-config"', false);
    }

    public function test_order_preserves_destination_coordinate_snapshot_when_saved_address_changes_later(): void
    {
        $branch = Branch::create([
            'code' => 'PUR',
            'name' => 'Planet Shoes Purwokerto',
            'slug' => 'purwokerto',
            'address' => 'Glempang, Purwokerto Lor, Purwokerto Timur, Banyumas, Jawa Tengah 53114',
            'latitude' => -7.41679113,
            'longitude' => 109.24327861,
            'is_active' => true,
            'instant_delivery_enabled' => true,
            'instant_delivery_radius_km' => 15,
        ]);

        $province = Province::create(['code' => '33', 'name' => 'Jawa Tengah']);
        $regency = Regency::create(['province_id' => $province->id, 'code' => '3302', 'name' => 'Kabupaten Banyumas']);
        $district = District::create(['regency_id' => $regency->id, 'code' => '330224', 'name' => 'Purwokerto Timur']);
        $village = Village::create(['district_id' => $district->id, 'code' => '3302241001', 'name' => 'Purwokerto Lor', 'postal_code' => '53114']);

        $customer = Customer::create([
            'name' => 'Pelanggan Peta',
            'email' => 'snap@test.id',
            'phone' => '081234567890',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $address = CustomerAddress::create([
            'customer_id' => $customer->id,
            'label' => 'Rumah',
            'recipient_name' => 'Pelanggan Peta',
            'recipient_phone' => '081234567890',
            'province_id' => $province->id,
            'regency_id' => $regency->id,
            'district_id' => $district->id,
            'village_id' => $village->id,
            'postal_code' => '53114',
            'address' => 'Jl. Dr. Angka No. 10',
            'latitude' => -7.42000000,
            'longitude' => 109.24500000,
            'location_source' => CustomerAddress::SOURCE_GPS,
            'location_accuracy_meters' => 18,
            'location_confirmed_at' => now(),
            'is_primary' => true,
        ]);

        $category = Category::create(['name' => 'Running', 'slug' => 'running', 'is_active' => true]);
        $product = Product::create(['branch_id' => $branch->id, 'category_id' => $category->id, 'name' => 'Sepatu Snapshot', 'slug' => 'sepatu-snapshot', 'status' => ProductStatus::Active]);
        $variant = ProductVariant::create(['branch_id' => $branch->id, 'product_id' => $product->id, 'sku' => 'SNAP-42', 'size' => '42', 'color' => 'Hitam', 'price' => '500000.00', 'weight_grams' => 800, 'is_active' => true]);
        Inventory::create(['branch_id' => $branch->id, 'product_variant_id' => $variant->id, 'quantity_on_hand' => 5]);

        $cart = Cart::create(['customer_id' => $customer->id, 'branch_id' => $branch->id, 'token' => 'tok-snap-1', 'expires_at' => now()->addDays(7)]);
        $cart->items()->create(['product_variant_id' => $variant->id, 'quantity' => 1]);

        $this->actingAs($customer, 'customer')
            ->withSession(['active_branch_slug' => 'purwokerto'])
            ->get(route('checkout.show'))
            ->assertOk()
            ->assertSee('-7.42', false);

        $this->actingAs($customer, 'customer')
            ->withSession(['active_branch_slug' => 'purwokerto'])
            ->postJson(route('checkout.shipping-rates'), [
                'province' => 'Jawa Tengah',
                'city' => 'Kabupaten Banyumas',
                'district' => 'Purwokerto Timur',
                'village' => 'Purwokerto Lor',
                'postal_code' => '53114',
                'address' => 'Jl. Dr. Angka No. 10',
                'latitude' => -7.42000000,
                'longitude' => 109.24500000,
            ])->assertOk();

        $checkoutToken = session('checkout_token');
        $selectedService = session('checkout_rates')[0]['service'];

        $this->actingAs($customer, 'customer')
            ->post(route('checkout.store'), [
                'checkout_token' => $checkoutToken,
                'terms' => '1',
                'saved_address_id' => $address->id,
                'recipient_name' => 'Pelanggan Peta',
                'recipient_phone' => '081234567890',
                'address' => 'Jl. Dr. Angka No. 10',
                'province' => 'Jawa Tengah',
                'city' => 'Kabupaten Banyumas',
                'district' => 'Purwokerto Timur',
                'village' => 'Purwokerto Lor',
                'postal_code' => '53114',
                'latitude' => -7.42000000,
                'longitude' => 109.24500000,
                'shipping_service' => $selectedService,
            ])->assertRedirect();

        $order = Order::query()->latest('id')->firstOrFail();
        $this->assertSame(-7.42, (float) ($order->shipping_rate_snapshot['destination_latitude'] ?? 0));
        $this->assertSame(109.245, (float) ($order->shipping_rate_snapshot['destination_longitude'] ?? 0));

        // Editing saved address afterwards MUST NOT alter the historical order snapshot.
        $address->update(['latitude' => -7.50000000, 'longitude' => 109.30000000]);
        $order->refresh();
        $this->assertSame(-7.42, (float) ($order->shipping_rate_snapshot['destination_latitude'] ?? 0));
        $this->assertSame(109.245, (float) ($order->shipping_rate_snapshot['destination_longitude'] ?? 0));
    }
}
