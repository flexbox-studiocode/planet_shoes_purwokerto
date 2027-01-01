<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Services\Shipping\BiteshipProvider;
use App\Services\Shipping\BiteshipShipmentService;
use App\Services\Shipping\InstantDeliveryProvider;
use App\Services\Shipping\RateMapper\ServiceCatalogue;
use App\Services\Shipping\ShippingAddress;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BiteshipJntCargoAndEtaTest extends TestCase
{
    private Branch $purwokerto;

    private Branch $purbalingga;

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
            'instant_delivery_enabled' => true,
            'instant_delivery_radius_km' => 15,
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
            'instant_delivery_enabled' => false,
            'instant_delivery_radius_km' => 15,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        config([
            'shipping.provider' => 'biteship',
            'shipping.biteship.api_key' => 'biteship_test_jntcargo_key',
            'shipping.biteship.base_url' => 'https://api.biteship.com',
            'shipping.biteship.couriers' => ['grab', 'jnt', 'jne', 'jntcargo', 'instant-planet-shoes'],
            'shipping.biteship.max_couriers' => 4,
            'shipping.biteship.shipper_name' => 'Planet Shoes Purwokerto',
            'shipping.biteship.shipper_phone' => '081200000000',
            'shipping.biteship.shipper_email' => 'store@example.test',
        ]);
    }

    public function test_jntcargo_is_requested_separately_from_jnt_express_and_instant_is_never_sent_to_biteship(): void
    {
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response([
                'success' => true,
                'pricing' => [
                    [
                        'courier_code' => 'jnt',
                        'courier_name' => 'J&T',
                        'courier_service_code' => 'ez',
                        'courier_service_name' => 'EZ',
                        'price' => 14000,
                        'duration' => '2 - 3 days',
                        'description' => 'Layanan reguler',
                    ],
                    [
                        'courier_code' => 'jne',
                        'courier_name' => 'JNE',
                        'courier_service_code' => 'reg',
                        'courier_service_name' => 'Reguler',
                        'price' => 17000,
                        'duration' => '1 - 2 days',
                        'description' => 'Layanan reguler',
                    ],
                    [
                        'courier_code' => 'jntcargo',
                        'courier_name' => 'J&T Cargo',
                        'courier_service_code' => 'ft',
                        'courier_service_name' => 'Standar',
                        'price' => 40000,
                        'duration' => '1 - 3 days',
                        'description' => 'Kargo Standar',
                        'shipping_type' => 'freight',
                        'available_for_insurance' => true,
                        'insurance_fee' => 7500,
                    ],
                ],
            ], 200),
        ]);

        $provider = new BiteshipProvider;
        $rates = $provider->rates(
            new ShippingAddress('DKI Jakarta', 'Jakarta Pusat', 'Gambir', '10110', 'Jl. Merdeka'),
            [['name' => 'Sepatu Grosir', 'weight_grams' => 12000, 'quantity' => 1, 'value' => 1500000]],
            $this->purwokerto->shippingOrigin(),
        );

        Http::assertSent(function (Request $request) {
            $couriers = explode(',', (string) $request['couriers']);

            return in_array('jntcargo', $couriers, true)
                && in_array('jnt', $couriers, true)
                && in_array('jne', $couriers, true)
                && ! in_array('instant-planet-shoes', $couriers, true)
                && ! in_array('instant', $couriers, true);
        });

        $grouped = ServiceCatalogue::group($rates);
        $byCode = collect($grouped['couriers'])->keyBy('code');

        // J&T Express and J&T Cargo remain strictly separate courier cards
        $this->assertTrue($byCode['jnt']['available']);
        $this->assertSame('J&T Express', $byCode['jnt']['name']);
        $this->assertTrue($byCode['jntcargo']['available']);
        $this->assertSame('J&T Cargo', $byCode['jntcargo']['name']);
        $this->assertSame('/assets/courier-jntcargo.svg', $byCode['jntcargo']['logo_url']);

        $cargoSvc = $byCode['jntcargo']['services'][0];
        $this->assertSame('jntcargo:ft', $cargoSvc['service']);
        $this->assertSame('Kargo Standar', $cargoSvc['service_name']);
        $this->assertSame(4000000, $cargoSvc['price']);
        $this->assertTrue($cargoSvc['requires_insurance']);
        $this->assertSame(7500, $cargoSvc['insurance_fee']);
        $this->assertSame('1–3 hari', $cargoSvc['etd']);
        $this->assertSame('biteship', $cargoSvc['eta_source']);
        $this->assertNotEmpty($cargoSvc['service_note']);
        $this->assertSame('freight', $cargoSvc['shipping_type']);
    }

    public function test_jntcargo_is_flagged_unavailable_without_fake_rate_when_weight_below_minimum_or_unsupported(): void
    {
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response([
                'success' => true,
                'pricing' => [
                    [
                        'courier_code' => 'jnt',
                        'courier_name' => 'J&T',
                        'courier_service_code' => 'ez',
                        'courier_service_name' => 'EZ',
                        'price' => 14000,
                        'duration' => '2 - 3 days',
                    ],
                ],
            ], 200),
        ]);

        $provider = new BiteshipProvider;
        $rates = $provider->rates(
            new ShippingAddress('DKI Jakarta', 'Jakarta Pusat', 'Gambir', '10110', 'Jl. Merdeka'),
            [['name' => 'Sepatu 1 pasang', 'weight_grams' => 1000, 'quantity' => 1, 'value' => 500000]],
            $this->purbalingga->shippingOrigin(),
        );

        $grouped = ServiceCatalogue::group($rates);
        $cargo = collect($grouped['couriers'])->firstWhere('code', 'jntcargo');

        $this->assertNotNull($cargo);
        $this->assertFalse($cargo['available']);
        $this->assertSame([], $cargo['services']);
        $this->assertContains('ft', $cargo['unavailable_services']);
    }

    public function test_jntcargo_order_booking_and_tracking_sync_work_for_both_branches(): void
    {
        $category = Category::create(['name' => 'Sepatu', 'slug' => 'sepatu-cargo', 'is_active' => true]);
        $product = Product::create([
            'branch_id' => $this->purbalingga->id,
            'category_id' => $category->id,
            'name' => 'Sepatu Grosir PBG',
            'slug' => 'sepatu-grosir-pbg',
            'status' => 'active',
        ]);
        $variant = $product->variants()->create([
            'branch_id' => $this->purbalingga->id,
            'sku' => 'PBG-CARGO-10',
            'size' => '42',
            'color' => 'Hitam',
            'price' => 500000,
            'weight_grams' => 10000,
            'is_active' => true,
        ]);

        $order = Order::create([
            'branch_id' => $this->purbalingga->id,
            'branch_code' => 'PBG',
            'order_number' => 'PS-PBG-20261230-CRG001',
            'access_token' => bin2hex(random_bytes(24)),
            'recipient_name' => 'Toko Reseller',
            'recipient_phone' => '081300001111',
            'address' => 'Jl. Raya Jakarta No. 1',
            'province' => 'DKI Jakarta',
            'city' => 'Jakarta Pusat',
            'district' => 'Gambir',
            'postal_code' => '10110',
            'subtotal' => 500000,
            'discount_total' => 0,
            'shipping_cost' => 40000,
            'grand_total' => 540000,
            'order_status' => OrderStatus::Processing,
            'payment_status' => PaymentStatus::Paid,
            'shipping_provider' => 'biteship',
            'shipping_service' => 'jntcargo:ft',
            'shipping_rate_snapshot' => [
                'provider' => 'biteship',
                'courier' => 'jntcargo',
                'service' => 'jntcargo:ft',
            ],
            'placed_at' => now(),
        ]);

        $order->items()->create([
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'sku' => $variant->sku,
            'variant_size' => '42',
            'variant_color' => 'Hitam',
            'unit_price' => 500000,
            'quantity' => 1,
            'line_total' => 500000,
        ]);

        Http::fake([
            'api.biteship.com/v1/orders' => Http::response([
                'success' => true,
                'id' => 'bs-order-cargo-1',
                'status' => 'confirmed',
                'price' => 40000,
                'courier' => [
                    'company' => 'jntcargo',
                    'type' => 'ft',
                    'name' => 'J&T Cargo',
                    'tracking_id' => 'trk-cargo-1',
                    'waybill_id' => 'JC123456789',
                ],
            ], 200),
            'api.biteship.com/v1/trackings/trk-cargo-1' => Http::response([
                'success' => true,
                'status' => 'dropping_off',
                'waybill_id' => 'JC123456789',
                'history' => [
                    ['status' => 'picked', 'note' => 'Paket dijemput J&T Cargo', 'updated_at' => now()->toIso8601String()],
                ],
            ], 200),
        ]);

        app(BiteshipShipmentService::class)->ensureShipmentForOrder($order);
        $shipment = $order->shipment()->firstOrFail();
        $this->assertSame('jntcargo', $shipment->courier_code);
        $this->assertSame('ft', $shipment->courier_service_code);
        $this->assertSame('JC123456789', $shipment->waybill_id);
        $this->assertSame('Planet Shoes Purbalingga', $shipment->origin_snapshot['name'] ?? null);

        app(BiteshipShipmentService::class)->syncTracking($shipment);
        $this->assertSame('dropping_off', $shipment->fresh()->shipping_status);
    }

    public function test_eta_duration_formatter_handles_hours_days_ranges_empty_and_keeps_instant_separate(): void
    {
        $this->travelTo(Carbon::parse('2026-12-30 10:00:00', 'Asia/Jakarta'));
        $this->purwokerto->update([
            'instant_open_time' => '09:00',
            'instant_close_time' => '21:00',
            'instant_cutoff_time' => '20:00',
        ]);

        $provider = new BiteshipProvider;

        $this->assertSame('1–3 jam', $provider->formatDuration('1 - 3 hours'));
        $this->assertSame('2 jam', $provider->formatDuration('2 hours'));
        $this->assertSame('2–3 hari', $provider->formatDuration('2 - 3 days'));
        $this->assertSame('1 hari', $provider->formatDuration('1 - 1 days'));
        $this->assertSame('30–60 menit', $provider->formatDuration('30 - 60 minutes'));
        $this->assertNull($provider->formatDuration(''));
        $this->assertNull($provider->formatDuration(null));

        // Instant ETA comes strictly from internal operational config, never Biteship
        $instant = app(InstantDeliveryProvider::class)->evaluate(
            new ShippingAddress('Jawa Tengah', 'Kabupaten Banyumas', 'Purwokerto Timur', '53114', 'Jl. Uji', -7.417, 109.244),
            ['slug' => 'purwokerto', 'name' => $this->purwokerto->name],
        );
        $this->assertSame('internal_operational', $instant['eta_source']);
        $this->assertSame('internal_operational', $instant['rate']['eta_source']);
    }
}
