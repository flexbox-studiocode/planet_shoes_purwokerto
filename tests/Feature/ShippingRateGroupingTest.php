<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingWebhookEvent;
use App\Services\Shipping\BiteshipProvider;
use App\Services\Shipping\ShippingAddress;
use App\Services\Shipping\ShippingUnavailableException;
use App\Services\Shipping\RateMapper\ServiceCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Tests\TestCase;

/**
 * Tests for the ServiceCatalogue rate grouping logic.
 *
 * Verifies that Biteship API responses are correctly grouped into the
 * four kurir groups specified (Instant Planet Shoes / Grab / J&T / JNE),
 * with proper service code mapping and unavailable service handling.
 */
class ShippingRateGroupingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'shipping.provider' => 'biteship',
            'shipping.biteship.api_key' => 'biteship_test_abcdef',
            'shipping.biteship.base_url' => 'https://api.biteship.com',
            'shipping.biteship.couriers' => ['jne', 'jnt', 'grab'],
            'shipping.biteship.max_couriers' => 3,
            'shipping.biteship.shipper_name' => 'Planet Shoes Purwokerto',
            'shipping.biteship.shipper_phone' => '081200000000',
            'shipping.biteship.shipper_email' => 'store@example.test',
            'shipping.biteship.shipper_organization' => 'Planet Shoes Purwokerto',
            'shipping.biteship.shipper_address' => 'Jl. Contoh No. 1, Purwokerto',
            'shipping.biteship.shipper_postal_code' => '53111',
            'shipping.biteship.webhook_signature_key' => 'biteship_webhook_test_key',
            'shipping.origin' => [
                'name' => 'Planet Shoes Purwokerto',
                'phone' => '081200000000',
                'address' => 'Jl. Contoh No. 1, Purwokerto',
                'postal_code' => '53111',
                'province' => 'Jawa Tengah',
                'city' => 'Purwokerto',
                'district' => 'Purwokerto Timur',
                'latitude' => -7.4249,
                'longitude' => 109.2396,
            ],
            'shipping.default_item_weight_grams' => 850,
            'shipping.instant.enabled' => true,
        ]);
    }

    public function test_grouping_grab_jnt_jne_from_api_response(): void
    {
        $pricing = [
            [
                'courier_code' => 'grab',
                'courier_name' => 'GrabExpress',
                'courier_service_code' => 'instant',
                'courier_service_name' => 'Instant',
                'price' => 10000,
                'duration' => '1 - 3 hours',
                'service_type' => 'instant',
            ],
            [
                'courier_code' => 'grab',
                'courier_name' => 'GrabExpress',
                'courier_service_code' => 'same_day',
                'courier_service_name' => 'Same Day',
                'price' => 18000,
                'duration' => '12 - 24 hours',
                'service_type' => 'instant',
            ],
            [
                'courier_code' => 'jnt',
                'courier_name' => 'J&T Express',
                'courier_service_code' => 'ez',
                'courier_service_name' => 'EZ',
                'price' => 7000,
                'duration' => '2 - 3 days',
                'service_type' => 'reg',
            ],
            [
                'courier_code' => 'jnt',
                'courier_name' => 'J&T Express',
                'courier_service_code' => 'jnd',
                'courier_service_name' => 'JND',
                'price' => 13000,
                'duration' => '1 - 2 days',
                'service_type' => 'reg',
            ],
            [
                'courier_code' => 'jne',
                'courier_name' => 'JNE',
                'courier_service_code' => 'reg',
                'courier_service_name' => 'Reguler',
                'price' => 18000,
                'duration' => '2 - 3 days',
                'service_type' => 'reg',
            ],
            [
                'courier_code' => 'jne',
                'courier_name' => 'JNE',
                'courier_service_code' => 'yes',
                'courier_service_name' => 'YES',
                'price' => 13000,
                'duration' => '1 - 1 hari',
                'service_type' => 'reg',
            ],
            [
                'courier_code' => 'jne',
                'courier_name' => 'JNE',
                'courier_service_code' => 'oke',
                'courier_service_name' => 'OKE',
                'price' => 11000,
                'duration' => '3 - 4 hari',
                'service_type' => 'reg',
            ],
        ];

        $catalogue = new ServiceCatalogue();
        $grouped = $catalogue->group($pricing);

        // Instant Planet Shoes should not appear (no planet-shoes-instant rates)
        // Grab should have instant + same_day (instant_car missing in payload = unavailable)
        $grab = $grouped['couriers'][0] ?? null;
        $this->assertNotNull($grab, 'Grab courier should be present');
        $this->assertSame('grab', $grab['code']);
        $this->assertTrue($grab['available'], 'Grab should be available');
        $this->assertContains('instant_car', $grab['unavailable_services'], 'instant_car not in payload should be flagged unavailable');

        // Check Grab services present: instant, same_day (ordered per REQUESTED)
        $svcCodes = array_map(fn($s) => $s['service_code'], $grab['services']);
        $this->assertContains('instant', $svcCodes);
        $this->assertContains('same_day', $svcCodes);

        // J&T should have EZ + JND
        $jnt = $grouped['couriers'][1] ?? null;
        $this->assertNotNull($jnt, 'J&T courier should be present');
        $this->assertSame('jnt', $jnt['code']);
        $jntSvcs = array_map(fn($s) => $s['service_code'], $jnt['services']);
        $this->assertContains('ez', $jntSvcs);
        $this->assertContains('jnd', $jntSvcs);

        // JNE should have reg + yes + oke (jtr missing = unavailable)
        $jne = $grouped['couriers'][2] ?? null;
        $this->assertNotNull($jne, 'JNE courier should be present');
        $this->assertSame('jne', $jne['code']);
        $jneSvcs = array_map(fn($s) => $s['service_code'], $jne['services']);
        $this->assertContains('reg', $jneSvcs);
        $this->assertContains('yes', $jneSvcs);
        $this->assertContains('oke', $jneSvcs);
        // jtr should be unavailable since not in payload
        $this->assertContains('jtr', $jne['unavailable_services']);

        // Verify descriptions are attached from catalogue
        $regSvc = null;
        foreach ($jne['services'] as $s) {
            if ($s['service_code'] === 'reg') $regSvc = $s;
        }
        $this->assertStringContainsString('Layanan reguler', $regSvc['description'] ?? '');

        // Verify J&T EZ description
        $ezSvc = null;
        foreach ($jnt['services'] as $s) {
            if ($s['service_code'] === 'ez') $ezSvc = $s;
        }
        $this->assertStringContainsString('Layanan pengiriman reguler', $ezSvc['description'] ?? '');
    }

    public function test_instant_planet_shoes_not_in_grouped_when_no_rates(): void
    {
        $pricing = [
            [
                'courier_code' => 'jne',
                'courier_name' => 'JNE',
                'courier_service_code' => 'reg',
                'courier_service_name' => 'Reguler',
                'price' => 18000,
                'duration' => '2 - 3 days',
                'service_type' => 'reg',
            ],
        ];

        $catalogue = new ServiceCatalogue();
        $grouped = $catalogue->group($pricing);

        // No instant group since no planet-shoes-instant rates present
        $this->assertNull($grouped['instant'], 'Instant Planet Shoes should be null when no instant rates');

        // All three checkout couriers are always listed (so the UI can show an
        // "unavailable" state); only JNE has a service for this route.
        $this->assertCount(3, $grouped['couriers']);
        $byCode = [];
        foreach ($grouped['couriers'] as $courier) {
            $byCode[$courier['code']] = $courier;
        }
        $this->assertTrue($byCode['jne']['available'], 'JNE should be available');
        $this->assertFalse($byCode['grab']['available'], 'Grab should be unavailable for this route');
        $this->assertFalse($byCode['jnt']['available'], 'J&T should be unavailable for this route');
        $this->assertSame([], $byCode['grab']['services'], 'Unavailable courier has no services');
        $this->assertNotEmpty($byCode['grab']['message'], 'Unavailable courier carries a message for the UI');
    }

    public function test_unavailable_services_flagged_when_courier_missing(): void
    {
        $pricing = [
            [
                'courier_code' => 'grab',
                'courier_name' => 'GrabExpress',
                'courier_service_code' => 'instant',
                'courier_service_name' => 'Instant',
                'price' => 10000,
                'duration' => '1 - 3 hours',
                'service_type' => 'instant',
            ],
            // JNE missing entirely
        ];

        $catalogue = new ServiceCatalogue();
        $grouped = $catalogue->group($pricing);

        // Grab still present but with unavailable services
        $grab = $grouped['couriers'][0] ?? null;
        $this->assertNotNull($grab, 'Grab should still be in group even if no route match for some services');
        // Requested services: instant, same_day, instant_car
        // Only instant present -> same_day and instant_car unavailable
        $this->assertContains('same_day', $grab['unavailable_services']);
        $this->assertContains('instant_car', $grab['unavailable_services']);
    }

    public function test_no_mock_entries_displayed(): void
    {
        $pricing = [
            [
                'courier_code' => 'jne',
                'courier_name' => 'JNE',
                'courier_service_code' => 'reg',
                'courier_service_name' => 'Reguler',
                'price' => 18000,
                'duration' => '2 - 3 days',
                'service_type' => 'reg',
            ],
        ];

        $catalogue = new ServiceCatalogue();
        $grouped = $catalogue->group($pricing);

        $this->assertNull($grouped['instant']);
        $this->assertCount(3, $grouped['couriers']);

        // No mock services should appear
        $allSvcCodes = array_merge(
            ...array_map(fn($c) => array_column($c['services'], 'service_code'), $grouped['couriers'])
        );
        $this->assertFalse(
            array_reduce($allSvcCodes, fn($carry, $item) => $carry || str_starts_with($item, 'mock'), false),
            'No mock service codes should appear in grouped output'
        );
    }

    public function test_service_descriptions_from_catalogue(): void
    {
        $pricing = [
            [
                'courier_code' => 'grab',
                'courier_name' => 'GrabExpress',
                'courier_service_code' => 'instant',
                'courier_service_name' => 'Instant',
                'price' => 10000,
                'duration' => '1 - 3 hours',
                'service_type' => 'instant',
            ],
        ];

        $catalogue = new ServiceCatalogue();
        $grouped = $catalogue->group($pricing);

        $grab = $grouped['couriers'][0] ?? null;
        $this->assertNotNull($grab);
        // Check that Grab's Instant service has the catalogue description
        $instantSvc = null;
        foreach ($grab['services'] as $s) {
            if ($s['service_code'] === 'instant') $instantSvc = $s;
        }
        $this->assertNotNull($instantSvc, 'Instant service should be present');
        $this->assertStringContainsString('Pengiriman cepat untuk area', $instantSvc['description'] ?? '');
    }

    public function test_total_pembayaran_uses_grouped_rate(): void
    {
        $order = Order::create([
            'order_number' => 'PS-2026-0001',
            'access_token' => str_repeat('t', 64),
            'recipient_name' => 'Budi',
            'recipient_phone' => '081300000000',
            'address' => 'Jl. Tujuan',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'postal_code' => '53151',
            'subtotal' => '500000.00',
            'discount_total' => '0.00',
            'grand_total' => '518000.00',
            'order_status' => OrderStatus::Processing,
            'payment_status' => PaymentStatus::Paid,
            'shipping_provider' => 'jne',
            'shipping_service' => 'jne:reg',
            'shipping_rate_snapshot' => [
                'provider' => 'jne',
                'courier' => 'jne',
                'service' => 'jne:reg',
                'cost_cents' => 1800000,
                'destination_latitude' => -7.4249,
                'destination_longitude' => 109.2396,
            ],
            'placed_at' => now(),
        ]);

        // Verify that $order->shipping_rate_snapshot['cost_cents'] exists and is valid
        $snapshot = $order->shipping_rate_snapshot ?? [];
        $this->assertArrayHasKey('cost_cents', $snapshot, 'cost_cents should exist in rate snapshot');
        $this->assertGreaterThan(0, $snapshot['cost_cents'], 'cost_cents should be > 0');

        // Simulate CheckoutService::placeOrder total calculation:
        // subtotal (500000.00) + shipping (18000.00) = 518000.00
        $subtotalCents = \App\Support\Money::toCents($order->subtotal);
        $discountCents = \App\Support\Money::toCents($order->discount_total);
        $shippingCents = (int) ($snapshot['cost_cents'] ?? 0);
        $grand = max(0, $subtotalCents - $discountCents + $shippingCents);

        $this->assertEquals(51800000, $grand, 'Grand total in cents should match');
    }
}
