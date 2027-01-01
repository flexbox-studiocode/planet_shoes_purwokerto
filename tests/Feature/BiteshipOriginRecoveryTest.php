<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\Branch;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Customer;
use App\Models\District;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use App\Services\Branch\BranchContext;
use App\Services\Shipping\BiteshipProvider;
use App\Services\Shipping\ShippingAddress;
use App\Services\Shipping\ShippingService;
use App\Services\Shipping\ShippingUnavailableException;
use Database\Seeders\BranchSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Milestones 5, 6 & 7: Biteship Origin Recovery, Instant Delivery Regression,
 * and 4-Quadrant Checkout Shipping Matrix.
 */
class BiteshipOriginRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private Province $province;

    private Regency $regency;

    private District $district;

    private Village $village;

    protected function setUp(): void
    {
        parent::setUp();

        $this->province = Province::create(['code' => '33', 'name' => 'Jawa Tengah']);
        $this->regency = Regency::create(['province_id' => $this->province->id, 'code' => '3302', 'name' => 'Kabupaten Banyumas']);
        $this->district = District::create(['regency_id' => $this->regency->id, 'code' => '330224', 'name' => 'Purwokerto Timur']);
        $this->village = Village::create(['district_id' => $this->district->id, 'code' => '3302241001', 'name' => 'Purwokerto Lor', 'postal_code' => '53114']);
    }

    public function test_backfill_migration_repairs_null_and_invalid_branch_coordinates_without_overwriting_admin_fields(): void
    {
        $pur = Branch::create([
            'code' => null,
            'name' => 'Planet Shoes Purwokerto',
            'slug' => 'purwokerto',
            'address' => '',
            'phone' => '0812-ADMIN-CUSTOM',
            'whatsapp' => '0898-ADMIN-WA',
            'opening_hours' => '08.00 – 22.00 WIB',
            'latitude' => null,
            'longitude' => null,
            'is_active' => true,
        ]);

        $pbg = Branch::create([
            'code' => null,
            'name' => 'Planet Shoes Purbalingga',
            'slug' => 'purbalingga',
            'address' => '',
            'phone' => '0813-PBG-PHONE',
            'latitude' => 0,
            'longitude' => 0,
            'instant_delivery_enabled' => true,
            'is_active' => true,
        ]);

        $migration = require database_path('migrations/2026_12_31_000005_backfill_official_branch_origin_coordinates.php');
        $migration->up();

        $pur->refresh();
        $pbg->refresh();

        $this->assertSame('PUR', $pur->code);
        $this->assertEqualsWithDelta(-7.41679113, (float) $pur->latitude, 0.000001);
        $this->assertEqualsWithDelta(109.24327861, (float) $pur->longitude, 0.000001);
        $this->assertSame('0812-ADMIN-CUSTOM', $pur->phone);
        $this->assertSame('0898-ADMIN-WA', $pur->whatsapp);
        $this->assertSame('08.00 – 22.00 WIB', $pur->opening_hours);
        $this->assertStringContainsString('53114', $pur->address);

        $this->assertSame('PBG', $pbg->code);
        $this->assertEqualsWithDelta(-7.39029414, (float) $pbg->latitude, 0.000001);
        $this->assertEqualsWithDelta(109.36816395, (float) $pbg->longitude, 0.000001);
        $this->assertSame('0813-PBG-PHONE', $pbg->phone);
        $this->assertFalse($pbg->instant_delivery_enabled);
    }

    public function test_branch_seeder_preserves_existing_phone_whatsapp_and_hours(): void
    {
        $this->seed(BranchSeeder::class);

        Branch::query()->where('slug', 'purwokerto')->update([
            'phone' => '08111111111',
            'whatsapp' => '08222222222',
            'opening_hours' => '10.00 – 20.00 WIB',
        ]);

        $this->seed(BranchSeeder::class);

        $pur = Branch::query()->where('slug', 'purwokerto')->firstOrFail();
        $this->assertSame('08111111111', $pur->phone);
        $this->assertSame('08222222222', $pur->whatsapp);
        $this->assertSame('10.00 – 20.00 WIB', $pur->opening_hours);
    }

    public function test_shipping_service_origin_never_falls_back_to_other_branch_or_legacy_env_for_branch_cart(): void
    {
        $pur = Branch::create([
            'code' => 'PUR',
            'name' => 'Planet Shoes Purwokerto',
            'slug' => 'purwokerto',
            'address' => 'Purwokerto 53114',
            'latitude' => -7.41679113,
            'longitude' => 109.24327861,
            'is_active' => true,
        ]);

        $pbg = Branch::create([
            'code' => 'PBG',
            'name' => 'Planet Shoes Purbalingga',
            'slug' => 'purbalingga',
            'address' => 'Purbalingga 53317',
            'latitude' => null,
            'longitude' => null,
            'is_active' => true,
        ]);

        config(['shipping.origin.latitude' => -7.41679113, 'shipping.origin.longitude' => 109.24327861]);

        $purCart = Cart::create(['branch_id' => $pur->id, 'token' => 'c-pur', 'expires_at' => now()->addDay()]);
        $pbgCart = Cart::create(['branch_id' => $pbg->id, 'token' => 'c-pbg', 'expires_at' => now()->addDay()]);

        $shipping = app(ShippingService::class);
        $purOrigin = $shipping->originFor($purCart);
        $pbgOrigin = $shipping->originFor($pbgCart);

        $this->assertSame('purwokerto', $purOrigin['slug']);
        $this->assertEqualsWithDelta(-7.41679113, $purOrigin['latitude'], 0.000001);

        $this->assertSame('purbalingga', $pbgOrigin['slug']);
        $this->assertNull($pbgOrigin['latitude'], 'Missing PBG origin MUST NOT fall back to PUR or legacy env.');
        $this->assertNull($pbgOrigin['longitude']);
    }

    public function test_checkout_four_quadrant_shipping_matrix_pur_and_pbg_with_and_without_gps(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-31 14:00:00', 'Asia/Jakarta'));
        $this->seed(BranchSeeder::class);
        $pur = Branch::query()->where('slug', 'purwokerto')->firstOrFail();
        $pbg = Branch::query()->where('slug', 'purbalingga')->firstOrFail();
        $pur->update(['instant_delivery_enabled' => true, 'instant_delivery_radius_km' => 15]);

        config([
            'shipping.provider' => 'biteship',
            'shipping.instant.enabled' => true,
            'shipping.biteship.api_key' => 'biteship_test_matrix_key',
            'shipping.biteship.couriers' => ['grab', 'jnt', 'jne', 'jntcargo'],
        ]);

        $customer = Customer::create([
            'name' => 'Matrix Buyer',
            'email' => 'matrix@test.id',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $category = Category::create(['name' => 'Running', 'slug' => 'running', 'is_active' => true]);
        $purProd = Product::create(['branch_id' => $pur->id, 'category_id' => $category->id, 'name' => 'Sepatu PUR', 'slug' => 'sepatu-pur', 'status' => ProductStatus::Active]);
        $purVar = ProductVariant::create(['branch_id' => $pur->id, 'product_id' => $purProd->id, 'sku' => 'PUR-1', 'size' => '42', 'price' => '500000', 'weight_grams' => 900, 'is_active' => true]);
        Inventory::create(['branch_id' => $pur->id, 'product_variant_id' => $purVar->id, 'quantity_on_hand' => 5]);

        $pbgProd = Product::create(['branch_id' => $pbg->id, 'category_id' => $category->id, 'name' => 'Sepatu PBG', 'slug' => 'sepatu-pbg', 'status' => ProductStatus::Active]);
        $pbgVar = ProductVariant::create(['branch_id' => $pbg->id, 'product_id' => $pbgProd->id, 'sku' => 'PBG-1', 'size' => '42', 'price' => '500000', 'weight_grams' => 900, 'is_active' => true]);
        Inventory::create(['branch_id' => $pbg->id, 'product_variant_id' => $pbgVar->id, 'quantity_on_hand' => 5]);

        $purCart = Cart::create(['customer_id' => $customer->id, 'branch_id' => $pur->id, 'token' => 'tok-q-pur', 'expires_at' => now()->addDay()]);
        $purCart->items()->create(['product_variant_id' => $purVar->id, 'quantity' => 1]);

        $pbgCart = Cart::create(['customer_id' => $customer->id, 'branch_id' => $pbg->id, 'token' => 'tok-q-pbg', 'expires_at' => now()->addDay()]);
        $pbgCart->items()->create(['product_variant_id' => $pbgVar->id, 'quantity' => 1]);

        $capturedPayloads = [];
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => function ($request) use (&$capturedPayloads) {
                $capturedPayloads[] = $request->data();

                return Http::response([
                    'success' => true,
                    'pricing' => [
                        [
                            'courier_code' => 'jne',
                            'courier_name' => 'JNE',
                            'courier_service_code' => 'reg',
                            'courier_service_name' => 'REG',
                            'price' => 15000,
                            'duration' => '2 - 3 days',
                        ],
                    ],
                ], 200);
            },
        ]);

        // Quadrant 1: PUR + valid coords inside 15km → Biteship + Instant Rp0
        $q1 = $this->actingAs($customer, 'customer')
            ->withSession([BranchContext::SESSION_KEY => 'purwokerto'])
            ->postJson(route('checkout.shipping-rates'), [
                'province' => 'Jawa Tengah',
                'city' => 'Kabupaten Banyumas',
                'district' => 'Purwokerto Timur',
                'village' => 'Purwokerto Lor',
                'address' => 'Jl. Dr. Angka',
                'latitude' => -7.4200,
                'longitude' => 109.2450,
            ])->assertOk();
        $this->assertTrue($q1->json('instant.available'));
        $this->assertNotEmpty($q1->json('rates'));

        // Quadrant 2: PUR + empty coords & empty postal_code → village postal_code fallback for Biteship; Instant unavailable
        $q2 = $this->actingAs($customer, 'customer')
            ->withSession([BranchContext::SESSION_KEY => 'purwokerto'])
            ->postJson(route('checkout.shipping-rates'), [
                'province' => 'Jawa Tengah',
                'city' => 'Kabupaten Banyumas',
                'district' => 'Purwokerto Timur',
                'village' => 'Purwokerto Lor',
                'address' => 'Jl. Dr. Angka',
            ])->assertOk();
        $this->assertFalse($q2->json('instant.available'));
        $this->assertNotEmpty($q2->json('rates'));
        $this->assertSame(53114, $capturedPayloads[1]['destination_postal_code']);

        // Quadrant 3: PBG + valid coords → Biteship uses PBG origin; Instant unavailable
        $q3 = $this->actingAs($customer, 'customer')
            ->withSession([BranchContext::SESSION_KEY => 'purbalingga'])
            ->postJson(route('checkout.shipping-rates'), [
                'province' => 'Jawa Tengah',
                'city' => 'Kabupaten Banyumas',
                'district' => 'Purwokerto Timur',
                'village' => 'Purwokerto Lor',
                'address' => 'Jl. Sudirman',
                'latitude' => -7.3910,
                'longitude' => 109.3690,
            ])->assertOk();
        $this->assertFalse($q3->json('instant.available'));
        $this->assertNotEmpty($q3->json('rates'));
        $this->assertEqualsWithDelta(-7.39029414, (float) $capturedPayloads[2]['origin_latitude'], 0.0001);
        $this->assertEqualsWithDelta(109.36816395, (float) $capturedPayloads[2]['origin_longitude'], 0.0001);

        // Quadrant 4: PBG + empty coords → Biteship uses PBG origin + postal fallback; Instant unavailable
        $q4 = $this->actingAs($customer, 'customer')
            ->withSession([BranchContext::SESSION_KEY => 'purbalingga'])
            ->postJson(route('checkout.shipping-rates'), [
                'province' => 'Jawa Tengah',
                'city' => 'Kabupaten Banyumas',
                'district' => 'Purwokerto Timur',
                'village' => 'Purwokerto Lor',
                'address' => 'Jl. Sudirman',
            ])->assertOk();
        $this->assertFalse($q4->json('instant.available'));
        $this->assertNotEmpty($q4->json('rates'));
        $this->assertSame(53114, $capturedPayloads[3]['destination_postal_code']);

        // Instant internal courier code is NEVER sent to Biteship
        foreach ($capturedPayloads as $payload) {
            $this->assertStringNotContainsString('instant', (string) $payload['couriers']);
        }
    }

    public function test_biteship_area_lookup_fallback_when_both_coords_and_postal_code_missing(): void
    {
        config([
            'shipping.biteship.api_key' => 'biteship_test_area_key',
            'shipping.biteship.couriers' => ['jne'],
        ]);

        Http::fake([
            'api.biteship.com/v1/maps/areas*' => Http::response([
                'success' => true,
                'areas' => [['id' => 'IDNP10IDNC35IDND277', 'name' => 'Purwokerto Timur']],
            ], 200),
            'api.biteship.com/v1/rates/couriers' => Http::response([
                'success' => true,
                'pricing' => [[
                    'courier_code' => 'jne',
                    'courier_name' => 'JNE',
                    'courier_service_code' => 'reg',
                    'courier_service_name' => 'REG',
                    'price' => 14000,
                    'duration' => '2 - 3 days',
                ]],
            ], 200),
        ]);

        $provider = new BiteshipProvider;
        $rates = $provider->rates(
            new ShippingAddress('Jawa Tengah', 'Kabupaten Banyumas', 'Purwokerto Timur', null, 'Jl. Tanpa Kode Pos', null, null),
            [['weight_grams' => 900, 'quantity' => 1, 'value' => 500000]],
            ['latitude' => -7.41679113, 'longitude' => 109.24327861, 'postal_code' => '53114', 'slug' => 'purwokerto'],
        );

        $this->assertCount(1, $rates);
        $this->assertSame(1400000, $rates[0]['cost_cents']);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/v1/rates/couriers')
            && ($req->data()['destination_area_id'] ?? null) === 'IDNP10IDNC35IDND277');
    }

    public function test_invalid_origin_throws_safe_error_without_exposing_raw_exception_or_api_key(): void
    {
        config(['shipping.biteship.api_key' => 'biteship_test_secret_do_not_leak']);

        $provider = new BiteshipProvider;

        try {
            $provider->rates(
                new ShippingAddress('Jawa Tengah', 'Banyumas', 'Purwokerto Timur', '53114'),
                [['weight_grams' => 900, 'quantity' => 1, 'value' => 500000]],
                ['latitude' => null, 'longitude' => null, 'slug' => 'purwokerto'],
            );
            $this->fail('Expected ShippingUnavailableException');
        } catch (ShippingUnavailableException $e) {
            $this->assertStringNotContainsString('biteship_test_secret_do_not_leak', $e->getMessage());
            $this->assertStringContainsString('koordinat asal cabang', strtolower($e->getMessage()));
        }
    }

    public function test_partial_carrier_failure_preserves_instant_and_exposes_carrier_notice_without_fake_rates(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-31 14:00:00', 'Asia/Jakarta'));
        $this->seed(BranchSeeder::class);
        $pur = Branch::query()->where('slug', 'purwokerto')->firstOrFail();
        $pur->update(['instant_delivery_enabled' => true, 'instant_delivery_radius_km' => 15]);

        config([
            'shipping.provider' => 'biteship',
            'shipping.instant.enabled' => true,
            'shipping.biteship.api_key' => 'biteship_test_down',
        ]);

        $customer = Customer::create([
            'name' => 'Partial Buyer',
            'email' => 'partial@test.id',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $category = Category::create(['name' => 'Running', 'slug' => 'running', 'is_active' => true]);
        $prod = Product::create(['branch_id' => $pur->id, 'category_id' => $category->id, 'name' => 'Sepatu Partial', 'slug' => 'sepatu-partial', 'status' => ProductStatus::Active]);
        $var = ProductVariant::create(['branch_id' => $pur->id, 'product_id' => $prod->id, 'sku' => 'PART-1', 'size' => '42', 'price' => '500000', 'weight_grams' => 900, 'is_active' => true]);
        Inventory::create(['branch_id' => $pur->id, 'product_variant_id' => $var->id, 'quantity_on_hand' => 5]);

        $cart = Cart::create(['customer_id' => $customer->id, 'branch_id' => $pur->id, 'token' => 'tok-partial', 'expires_at' => now()->addDay()]);
        $cart->items()->create(['product_variant_id' => $var->id, 'quantity' => 1]);

        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response(['error' => 'Service down'], 500),
        ]);

        $res = $this->actingAs($customer, 'customer')
            ->withSession([BranchContext::SESSION_KEY => 'purwokerto'])
            ->postJson(route('checkout.shipping-rates'), [
                'province' => 'Jawa Tengah',
                'city' => 'Kabupaten Banyumas',
                'district' => 'Purwokerto Timur',
                'village' => 'Purwokerto Lor',
                'postal_code' => '53114',
                'latitude' => -7.4200,
                'longitude' => 109.2450,
            ])->assertOk();

        $this->assertTrue($res->json('instant.available'));
        $this->assertNotEmpty($res->json('carrier_notice'));
        // Only Instant rate is present — NEVER a fake Biteship Rp0 rate!
        $this->assertCount(1, $res->json('rates'));
        $this->assertSame('instant-planet-shoes', $res->json('rates.0.service'));
    }
}
