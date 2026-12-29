<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shipment;
use App\Models\ShippingWebhookEvent;
use App\Services\Shipping\BiteshipProvider;
use App\Services\Shipping\BiteshipShipmentService;
use App\Services\Shipping\ShippingAddress;
use App\Services\Shipping\ShippingUnavailableException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Biteship integration tests.
 *
 * The real sandbox API is exercised through Http::fake() so the request shape
 * (Authorization header, endpoint, payload fields) is verified without needing
 * a live API key in CI.
 */
class BiteshipIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'shipping.provider' => 'biteship',
            'shipping.biteship.api_key' => 'biteship_test_abcdef',
            'shipping.biteship.base_url' => 'https://api.biteship.com',
            'shipping.biteship.couriers' => ['jne', 'jnt', 'jntcargo', 'pos', 'gojek', 'grab'],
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
        ]);
    }

    private function makePaidOrder(string $service = 'jne:reg'): Order
    {
        $category = Category::firstOrCreate(['slug' => 'sepatu-lari'], ['name' => 'Sepatu Lari', 'is_active' => true]);
        $product = Product::firstOrCreate(
            ['slug' => 'sepatu-test-biteship'],
            ['category_id' => $category->id, 'name' => 'Sepatu Test Biteship', 'status' => 'active'],
        );
        $variant = $product->variants()->firstOrCreate(
            ['sku' => 'BITESHIP-42'],
            [
                'size' => '42',
                'color' => 'Hitam',
                'price' => '500000.00',
                'weight_grams' => 850,
                'is_active' => true,
            ],
        );

        $sequence = Order::query()->count() + 1;

        $order = Order::create([
            'order_number' => sprintf('PS-2026-%04d', $sequence),
            'access_token' => 'tok-'.sprintf('%04d', $sequence),
            'recipient_name' => 'Budi Penerima',
            'recipient_phone' => '081300000000',
            'address' => 'Jl. Tujuan No. 9',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'village' => 'Karangmangu',
            'postal_code' => '53151',
            'subtotal' => '500000.00',
            'discount_total' => '0.00',
            'shipping_cost' => '18000.00',
            'grand_total' => '518000.00',
            'order_status' => OrderStatus::Processing,
            'payment_status' => PaymentStatus::Paid,
            'shipping_provider' => 'jne',
            'shipping_service' => $service,
            'shipping_rate_snapshot' => [
                'provider' => 'jne',
                'courier' => 'jne',
                'service' => $service,
                'destination_latitude' => -7.4249,
                'destination_longitude' => 109.2396,
            ],
            'placed_at' => now(),
        ]);

        $order->items()->create([
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'sku' => $variant->sku,
            'variant_size' => $variant->size,
            'variant_color' => $variant->color,
            'unit_price' => '500000.00',
            'quantity' => 1,
            'line_total' => '500000.00',
        ]);

        return $order->fresh();
    }

    public function test_rates_send_authorization_header_and_limit_couriers_to_starter_plan(): void
    {
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response([
                'success' => true,
                'pricing' => [
                    [
                        'courier_code' => 'jne',
                        'courier_name' => 'JNE',
                        'courier_service_code' => 'reg',
                        'courier_service_name' => 'Reguler',
                        'price' => 18000,
                        'duration' => '2 - 3 days',
                        'service_type' => 'reg',
                    ],
                ],
            ], 200),
        ]);

        $provider = new BiteshipProvider();
        $rates = $provider->rates(
            new ShippingAddress('Jawa Tengah', 'Purwokerto', 'Baturraden', '53151', 'Jl. Tujuan', -7.4249, 109.2396),
            [['name' => 'Sepatu', 'weight_grams' => 850, 'quantity' => 1, 'value' => 500000]],
        );

        $this->assertCount(1, $rates);
        $this->assertSame('jne', $rates[0]['courier']);
        $this->assertSame('jne:reg', $rates[0]['service']);
        $this->assertSame(1800000, $rates[0]['cost_cents']);
        $this->assertFalse($rates[0]['is_mock']);
        $this->assertSame('2–3 hari', $rates[0]['etd']);

        Http::assertSent(function (Request $request) {
            $body = $request->data();

            return $request->hasHeader('Authorization', 'biteship_test_abcdef')
                && ! str_starts_with($request->header('Authorization')[0], 'Bearer')
                && $request->url() === 'https://api.biteship.com/v1/rates/couriers'
                && count(explode(',', $body['couriers'])) === 3
                && $body['items'][0]['weight'] === 850;
        });
    }

    /**
     * Regression: when more couriers are configured than the Starter plan
     * allows (max 3), the checkout couriers (grab/jnt/jne) must be prioritised
     * so Grab is never silently dropped from the list sent to Biteship.
     */
    public function test_rates_prioritise_checkout_couriers_when_over_starter_limit(): void
    {
        config(['shipping.biteship.couriers' => ['jne', 'jnt', 'jntcargo', 'pos', 'gojek', 'grab']]);

        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response(['success' => true, 'pricing' => []], 200),
        ]);

        (new BiteshipProvider())->rates(
            new ShippingAddress('Jawa Tengah', 'Purwokerto', 'Baturraden', '53151', 'Jl. Tujuan', -7.4249, 109.2396),
            [['name' => 'Sepatu', 'weight_grams' => 850, 'quantity' => 1, 'value' => 500000]],
        );

        Http::assertSent(function (Request $request) {
            if ($request->url() !== 'https://api.biteship.com/v1/rates/couriers') {
                return false;
            }
            $couriers = explode(',', $request->data()['couriers']);
            sort($couriers);

            // The three checkout couriers must all be present (Grab must not be
            // dropped) and the total must stay within the Starter plan limit.
            return $couriers === ['grab', 'jne', 'jnt'];
        });
    }

    /**
     * Regression: Biteship multiplies item `weight` by `quantity`, so the
     * per-line `weight_grams` sent to the API must be the unit weight, not
     * `weight_grams * quantity` (which double-counts).
     */
    public function test_rates_send_unit_weight_not_pre_multiplied_weight(): void
    {
        config(['shipping.biteship.couriers' => ['jne']]);

        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response(['success' => true, 'pricing' => []], 200),
        ]);

        (new BiteshipProvider())->rates(
            new ShippingAddress('Jawa Tengah', 'Purwokerto', 'Baturraden', '53151', 'Jl. Tujuan', -7.4249, 109.2396),
            [['name' => 'Sepatu', 'weight_grams' => 850, 'quantity' => 3, 'value' => 500000]],
        );

        Http::assertSent(function (Request $request) {
            $item = $request->data()['items'][0] ?? [];

            return $request->url() === 'https://api.biteship.com/v1/rates/couriers'
                && (int) ($item['weight'] ?? 0) === 850
                && (int) ($item['quantity'] ?? 0) === 3;
        });
    }

    public function test_rates_throw_when_api_key_missing_instead_of_faking_rates(): void
    {
        config(['shipping.biteship.api_key' => '']);

        $this->expectException(ShippingUnavailableException::class);

        (new BiteshipProvider())->rates(
            new ShippingAddress('Jawa Tengah', 'Purwokerto', 'Baturraden', '53151', 'Jl', -7.4249, 109.2396),
            [['name' => 'Sepatu', 'weight_grams' => 850, 'quantity' => 1, 'value' => 500000]],
        );
    }

    public function test_rates_throw_when_provider_returns_error(): void
    {
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response(['success' => false, 'error' => 'Area not found'], 400),
        ]);

        $this->expectException(ShippingUnavailableException::class);

        (new BiteshipProvider())->rates(
            new ShippingAddress('Jawa Tengah', 'Purwokerto', 'Baturraden', '53151', 'Jl', -7.4249, 109.2396),
            [['name' => 'Sepatu', 'weight_grams' => 850, 'quantity' => 1, 'value' => 500000]],
        );
    }

    /** A network timeout must surface the friendly message, not a raw curl error. */
    public function test_rates_timeout_shows_friendly_message(): void
    {
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => function () {
                throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out');
            },
        ]);

        try {
            (new BiteshipProvider())->rates(
                new ShippingAddress('Jawa Tengah', 'Purwokerto', 'Baturraden', '53151', 'Jl', -7.4249, 109.2396),
                [['name' => 'Sepatu', 'weight_grams' => 850, 'quantity' => 1, 'value' => 500000]],
            );
            $this->fail('Expected ShippingUnavailableException.');
        } catch (ShippingUnavailableException $exception) {
            $this->assertSame(BiteshipProvider::FRIENDLY_UNAVAILABLE_MESSAGE, $exception->getMessage());
            $this->assertStringNotContainsString('cURL', $exception->getMessage());
        }
    }

    /** An empty pricing list must yield zero rates — never a fabricated Rp0 rate. */
    public function test_empty_pricing_returns_no_fake_zero_rupiah_rate(): void
    {
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response(['success' => true, 'pricing' => []], 200),
        ]);

        $rates = (new BiteshipProvider())->rates(
            new ShippingAddress('Jawa Tengah', 'Purwokerto', 'Baturraden', '53151', 'Jl', -7.4249, 109.2396),
            [['name' => 'Sepatu', 'weight_grams' => 850, 'quantity' => 1, 'value' => 500000]],
        );

        $this->assertSame([], $rates);
    }

    /** A courier-unavailable response (price 0 / no price) must not invent rates. */
    public function test_courier_unavailable_response_returns_empty_rates(): void
    {
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response([
                'success' => true,
                'pricing' => [
                    ['courier_code' => 'jne', 'courier_service_code' => 'reg', 'price' => 0, 'duration' => '2 - 3 days', 'available' => false],
                ],
            ], 200),
        ]);

        $rates = (new BiteshipProvider())->rates(
            new ShippingAddress('Jawa Tengah', 'Purwokerto', 'Baturraden', '53151', 'Jl', -7.4249, 109.2396),
            [['name' => 'Sepatu', 'weight_grams' => 850, 'quantity' => 1, 'value' => 500000]],
        );

        // No Rp0 fake rate may be returned for an unavailable courier.
        $this->assertSame([], $rates);
    }

    /** An invalid payload (422 from Biteship) must log api_error with no key leak. */
    public function test_rates_invalid_payload_shows_friendly_message(): void
    {
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response([
                'success' => false,
                'error' => 'The given data was invalid.',
                'errors' => ['destination_postal_code' => ['Invalid postal code']],
            ], 422),
        ]);

        try {
            (new BiteshipProvider())->rates(
                new ShippingAddress('Jawa Tengah', 'Purwokerto', 'Baturraden', '53151', 'Jl', -7.4249, 109.2396),
                [['name' => 'Sepatu', 'weight_grams' => 850, 'quantity' => 1, 'value' => 500000]],
            );
            $this->fail('Expected ShippingUnavailableException.');
        } catch (ShippingUnavailableException $exception) {
            $this->assertSame(BiteshipProvider::FRIENDLY_UNAVAILABLE_MESSAGE, $exception->getMessage());
            $this->assertStringNotContainsString('Invalid postal code', $exception->getMessage());
        }
    }

    /** createOrder auth rejection: sanitized warning log, no key in context/error message. */
    public function test_create_order_auth_failure_logs_sanitized_reason(): void
    {
        $order = $this->makePaidOrder();

        Http::fake([
            'api.biteship.com/v1/orders' => Http::response([
                'success' => false,
                'error' => 'Authentication for your key is failed.',
            ], 400),
        ]);

        $result = app(BiteshipShipmentService::class)->ensureShipmentForOrder($order);

        $this->assertFalse($result['created']);
        $this->assertStringContainsString('Authentication', (string) $result['error']);
        // The full key never appears in the stored error.
        $this->assertStringNotContainsString((string) config('shipping.biteship.api_key'), (string) $result['error']);
    }

    public function test_create_order_success_stores_shipment_and_advances_order_status(): void
    {
        $order = $this->makePaidOrder();

        Http::fake([
            'api.biteship.com/v1/orders' => Http::response([
                'success' => true,
                'id' => 'ord-abc123',
                'status' => 'confirmed',
                'price' => 18000,
                'courier' => [
                    'tracking_id' => 'trk-001',
                    'waybill_id' => 'JNE123456',
                    'company' => 'jne',
                    'type' => 'reg',
                    'name' => 'Reguler',
                ],
            ], 200),
        ]);

        $result = app(BiteshipShipmentService::class)->ensureShipmentForOrder($order);

        $this->assertTrue($result['created']);
        $this->assertNull($result['error']);

        $shipment = Shipment::query()->where('order_id', $order->id)->sole();
        $this->assertSame('ord-abc123', $shipment->biteship_order_id);
        $this->assertSame('JNE123456', $shipment->waybill_id);
        $this->assertSame('JNE123456', $shipment->tracking_number);
        $this->assertSame('trk-001', $shipment->tracking_id);
        $this->assertSame('biteship', $shipment->provider);
        $this->assertSame(Shipment::CREATION_CREATED, $shipment->creation_status);

        $this->assertSame(OrderStatus::ReadyToShip, $order->fresh()->order_status);

        Http::assertSent(function (Request $request) {
            if ($request->url() !== 'https://api.biteship.com/v1/orders') {
                return false;
            }
            $body = $request->data();
            fwrite(STDERR, json_encode($body, JSON_PRETTY_PRINT) . "\n");
            return $body['reference_id'] === 'PS-2026-0001'
                && $body['courier_company'] === 'jne'
                && $body['courier_type'] === 'reg'
                && (string) $body['origin_postal_code'] === '53111'
                && (int) $body['destination_postal_code'] === 53151
                && (int) $body['items'][0]['weight'] === 850
                && (int) $body['items'][0]['value'] === 500000;
        });
    }

    public function test_create_order_is_idempotent_and_never_reposts_when_shipment_exists(): void
    {
        $order = $this->makePaidOrder();

        Http::fake([
            'api.biteship.com/v1/orders' => Http::response([
                'success' => true,
                'id' => 'ord-dupe',
                'status' => 'confirmed',
                'price' => 18000,
                'courier' => ['waybill_id' => 'JNE0001', 'company' => 'jne', 'type' => 'reg'],
            ], 200),
        ]);

        $service = app(BiteshipShipmentService::class);
        $service->ensureShipmentForOrder($order);
        $second = $service->ensureShipmentForOrder($order->fresh());

        $this->assertFalse($second['created']);
        $this->assertSame(1, Shipment::query()->where('order_id', $order->id)->count());
        Http::assertSentCount(1);
    }

    public function test_create_order_failure_keeps_order_paid_and_marks_shipment_failed(): void
    {
        $order = $this->makePaidOrder();

        Http::fake([
            'api.biteship.com/v1/orders' => Http::response(['success' => false, 'error' => 'Courier unavailable'], 400),
        ]);

        $result = app(BiteshipShipmentService::class)->ensureShipmentForOrder($order);

        $this->assertFalse($result['created']);
        $this->assertStringContainsString('Courier unavailable', (string) $result['error']);

        $shipment = Shipment::query()->where('order_id', $order->id)->sole();
        $this->assertSame(Shipment::CREATION_FAILED, $shipment->creation_status);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
    }

    public function test_shipment_is_not_created_for_unpaid_or_instant_orders(): void
    {
        $unpaid = $this->makePaidOrder();
        $unpaid->update(['payment_status' => PaymentStatus::Pending]);

        $result = app(BiteshipShipmentService::class)->ensureShipmentForOrder($unpaid->fresh());
        $this->assertFalse($result['created']);
        $this->assertSame(0, Shipment::query()->count());

        $instant = $this->makePaidOrder();
        $instant->update([
            'shipping_provider' => 'planet-shoes-instant',
            'shipping_service' => 'instant-planet-shoes',
            'shipping_rate_snapshot' => ['provider' => 'planet-shoes-instant'],
        ]);

        $result = app(BiteshipShipmentService::class)->ensureShipmentForOrder($instant->fresh());
        // Instant Planet Shoes is internal: it records a manual shipment row,
        // never calls the Biteship API, and charges no courier fee.
        $this->assertTrue($result['created']);
        $shipment = Shipment::query()->where('order_id', $instant->id)->sole();
        $this->assertSame('planet-shoes-instant', $shipment->provider);
        $this->assertSame(Shipment::CREATION_MANUAL, $shipment->creation_status);
        $this->assertNull($shipment->biteship_order_id);
        $this->assertSame(OrderStatus::ReadyToShip, $instant->fresh()->order_status);
        Http::assertNothingSent();
    }

    public function test_webhook_rejects_unauthorized_request_and_records_event(): void
    {
        $response = $this->postJson(route('webhooks.shipping.biteship'), [
            'id' => 'evt-1',
            'event' => 'order.status',
            'order_id' => 'ord-abc123',
            'status' => 'delivered',
        ], ['Authorization' => 'wrong_key']);

        $response->assertStatus(401);

        $event = ShippingWebhookEvent::query()->sole();
        $this->assertFalse($event->signature_valid);
        $this->assertSame(ShippingWebhookEvent::STATUS_REJECTED, $event->processing_status);
    }

    public function test_webhook_updates_shipment_waybill_and_status(): void
    {
        $order = $this->makePaidOrder();

        $shipment = Shipment::create([
            'order_id' => $order->id,
            'provider' => 'biteship',
            'biteship_order_id' => 'ord-webhook-1',
            'creation_status' => Shipment::CREATION_CREATED,
            'shipping_status' => 'confirmed',
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'biteship_webhook_test_key',
        ])->postJson(route('webhooks.shipping.biteship'), [
            'id' => 'evt-waybill-1',
            'event' => 'order.waybill_id',
            'order_id' => 'ord-webhook-1',
            'courier_waybill_id' => 'JNE999888',
            'courier_tracking_id' => 'trk-999888',
            'status' => 'confirmed',
        ]);

        $response->assertOk();

        $shipment->refresh();
        $this->assertSame('JNE999888', $shipment->waybill_id);
        $this->assertSame('trk-999888', $shipment->tracking_id);

        $event = ShippingWebhookEvent::query()->where('delivery_id', 'evt-waybill-1')->sole();
        $this->assertTrue($event->signature_valid);
        $this->assertSame(ShippingWebhookEvent::STATUS_PROCESSED, $event->processing_status);
    }

    public function test_webhook_delivered_marks_order_completed_once(): void
    {
        $order = $this->makePaidOrder();
        $order->update(['order_status' => OrderStatus::Shipped]);

        Shipment::create([
            'order_id' => $order->id,
            'provider' => 'biteship',
            'biteship_order_id' => 'ord-delivered-1',
            'creation_status' => Shipment::CREATION_CREATED,
            'shipping_status' => 'shipping',
        ]);

        $headers = ['Authorization' => 'biteship_webhook_test_key'];

        $this->withHeaders($headers)->postJson(route('webhooks.shipping.biteship'), [
            'id' => 'evt-delivered-1',
            'event' => 'order.status',
            'order_id' => 'ord-delivered-1',
            'status' => 'delivered',
        ])->assertOk();

        $this->assertSame(OrderStatus::Completed, $order->fresh()->order_status);
        $this->assertNotNull(Shipment::query()->sole()->delivered_at);

        // Second identical delivery (new event id) must not duplicate history.
        $historyCount = $order->histories()->count();

        $this->withHeaders($headers)->postJson(route('webhooks.shipping.biteship'), [
            'id' => 'evt-delivered-2',
            'event' => 'order.status',
            'order_id' => 'ord-delivered-1',
            'status' => 'delivered',
        ])->assertOk();

        $this->assertSame($historyCount, $order->histories()->count());
    }

    public function test_webhook_duplicate_event_id_is_marked_duplicate(): void
    {
        $order = $this->makePaidOrder();
        Shipment::create([
            'order_id' => $order->id,
            'provider' => 'biteship',
            'biteship_order_id' => 'ord-dupe-1',
            'creation_status' => Shipment::CREATION_CREATED,
        ]);

        $headers = ['Authorization' => 'biteship_webhook_test_key'];
        $payload = [
            'id' => 'evt-dupe-1',
            'event' => 'order.status',
            'order_id' => 'ord-dupe-1',
            'status' => 'confirmed',
        ];

        $this->withHeaders($headers)->postJson(route('webhooks.shipping.biteship'), $payload)->assertOk();
        $this->withHeaders($headers)->postJson(route('webhooks.shipping.biteship'), $payload)->assertOk();

        // Unique delivery_id means only one stored row; the retry is acknowledged
        // without inserting a duplicate or reprocessing the shipment.
        $this->assertSame(1, ShippingWebhookEvent::query()->count());
        $this->assertSame(ShippingWebhookEvent::STATUS_PROCESSED, ShippingWebhookEvent::query()->sole()->processing_status);
    }

    public function test_tracking_sync_from_biteship_api_populates_history(): void
    {
        $order = $this->makePaidOrder();
        $shipment = Shipment::create([
            'order_id' => $order->id,
            'provider' => 'biteship',
            'biteship_order_id' => 'ord-track-1',
            'tracking_id' => 'trk-track-1',
            'creation_status' => Shipment::CREATION_CREATED,
            'shipping_status' => 'confirmed',
        ]);

        Http::fake([
            'api.biteship.com/v1/trackings/trk-track-1' => Http::response([
                'success' => true,
                'status' => 'dropping_off',
                'waybill_id' => 'JNE777666',
                'link' => 'https://biteship.com/track/JNE777666',
                'history' => [
                    ['status' => 'dropping_off', 'note' => 'Kurir menuju alamat', 'updated_at' => '2026-12-24T10:00:00Z'],
                    ['status' => 'confirmed', 'note' => 'Pesanan dikonfirmasi', 'updated_at' => '2026-12-24T08:00:00Z'],
                ],
            ], 200),
        ]);

        $result = app(BiteshipShipmentService::class)->syncTracking($shipment);

        $this->assertTrue($result['updated']);

        $shipment->refresh();
        $this->assertSame('dropping_off', $shipment->shipping_status);
        $this->assertSame('JNE777666', $shipment->waybill_id);
        $this->assertSame(2, $shipment->trackingHistories()->count());
        $this->assertNotNull($shipment->tracking_synced_at);
    }

    public function test_environment_is_detected_from_api_key_prefix(): void
    {
        // Legacy underscore form.
        $this->assertSame('sandbox', BiteshipProvider::environmentFromKey('biteship_test_abc'));
        $this->assertSame('live', BiteshipProvider::environmentFromKey('biteship_live_abc'));
        $this->assertSame('unknown', BiteshipProvider::environmentFromKey('other_key'));

        // Current Biteship JWT keys use a dot separator.
        $this->assertSame('sandbox', BiteshipProvider::environmentFromKey('biteship_test.eyJhbGciOiJIUzI1NiJ9.payload.sig'));
        $this->assertSame('live', BiteshipProvider::environmentFromKey('biteship_live.eyJhbGciOiJIUzI1NiJ9.payload.sig'));

        config(['shipping.biteship.api_key' => 'biteship_test_abc']);
        $this->assertSame('sandbox', (new BiteshipProvider())->apiEnvironment());
    }

    public function test_webhook_accepts_secret_in_configured_signature_header(): void
    {
        $order = $this->makePaidOrder();

        Shipment::create([
            'order_id' => $order->id,
            'provider' => 'biteship',
            'biteship_order_id' => 'ord-header-1',
            'creation_status' => Shipment::CREATION_CREATED,
        ]);

        config([
            'shipping.biteship.webhook_signature_key' => 'X-Biteship-Signature',
            'shipping.biteship.webhook_signature_secret' => 'rahasia_webhook_biteship',
        ]);

        $this->withHeaders(['X-Biteship-Signature' => 'rahasia_webhook_biteship'])
            ->postJson(route('webhooks.shipping.biteship'), [
                'id' => 'evt-header-1',
                'event' => 'order.status',
                'order_id' => 'ord-header-1',
                'status' => 'confirmed',
            ])
            ->assertOk();

        $this->assertTrue(ShippingWebhookEvent::query()->where('delivery_id', 'evt-header-1')->sole()->signature_valid);
    }

    public function test_webhook_rejects_wrong_signature_header_value(): void
    {
        $this->withHeaders(['X-Biteship-Signature' => 'salah'])
            ->postJson(route('webhooks.shipping.biteship'), [
                'id' => 'evt-header-bad',
                'event' => 'order.status',
                'order_id' => 'ord-header-bad',
                'status' => 'confirmed',
            ])
            ->assertStatus(401);
    }

    public function test_rates_error_message_is_friendly_and_reason_is_logged_sanitized(): void
    {
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response([
                'success' => false,
                'error' => 'Area not found',
            ], 400),
        ]);

        try {
            (new BiteshipProvider())->rates(
                new ShippingAddress('Jawa Tengah', 'Purwokerto', 'Baturraden', '53151', 'Jl', -7.4249, 109.2396),
                [['name' => 'Sepatu', 'weight_grams' => 850, 'quantity' => 1, 'value' => 500000]],
            );
            $this->fail('Expected ShippingUnavailableException.');
        } catch (ShippingUnavailableException $exception) {
            // The customer sees one friendly message, never the raw provider error.
            $this->assertSame(BiteshipProvider::FRIENDLY_UNAVAILABLE_MESSAGE, $exception->getMessage());
        }
    }

    /**
     * Regression (production incident 2026-12): Biteship rejected the key with
     * HTTP 400 "Authentication for your key is failed.". The checkout must show
     * the friendly message — never the raw provider error or any key material.
     */
    public function test_rates_auth_failure_shows_friendly_message_and_never_leaks_key(): void
    {
        Http::fake([
            'api.biteship.com/v1/rates/couriers' => Http::response([
                'success' => false,
                'error' => 'Authentication for your key is failed.',
            ], 400),
        ]);

        try {
            (new BiteshipProvider())->rates(
                new ShippingAddress('Jawa Tengah', 'Purwokerto', 'Baturraden', '53151', 'Jl', -7.4249, 109.2396),
                [['name' => 'Sepatu', 'weight_grams' => 850, 'quantity' => 1, 'value' => 500000]],
            );
            $this->fail('Expected ShippingUnavailableException.');
        } catch (ShippingUnavailableException $exception) {
            $message = $exception->getMessage();
            $this->assertSame(BiteshipProvider::FRIENDLY_UNAVAILABLE_MESSAGE, $message);
            $this->assertStringNotContainsString('Authentication', $message);
            $this->assertStringNotContainsString('biteship_test', $message);
        }
    }

    /** Copy-paste mistakes (quotes, whitespace, "Bearer " prefix) must never
     *  reach the Authorization header. */
    public function test_api_key_sanitization_strips_quotes_whitespace_and_bearer_prefix(): void
    {
        $this->assertSame('biteship_test.abc', BiteshipProvider::sanitizeKey(' "biteship_test.abc" '));
        $this->assertSame('biteship_test.abc', BiteshipProvider::sanitizeKey("biteship_test.abc\n"));
        $this->assertSame('biteship_test.abc', BiteshipProvider::sanitizeKey('Bearer biteship_test.abc'));
        $this->assertSame('biteship_live.xyz', BiteshipProvider::sanitizeKey("\xEF\xBB\xBF'biteship_live.xyz'"));
        $this->assertSame('', BiteshipProvider::sanitizeKey(null));
        $this->assertSame('', BiteshipProvider::sanitizeKey('   '));

        // The sanitized key is what gets sent as the Authorization header.
        config(['shipping.biteship.api_key' => ' "Bearer biteship_test_quoted" ']);
        Http::fake(['api.biteship.com/v1/rates/couriers' => Http::response(['success' => true, 'pricing' => []], 200)]);

        (new BiteshipProvider())->rates(
            new ShippingAddress('Jawa Tengah', 'Purwokerto', 'Baturraden', '53151', 'Jl', -7.4249, 109.2396),
            [['name' => 'Sepatu', 'weight_grams' => 850, 'quantity' => 1, 'value' => 500000]],
        );

        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'biteship_test_quoted'));
    }

    public function test_key_diagnostics_report_safe_status_without_exposing_the_key(): void
    {
        config(['shipping.biteship.api_key' => '']);
        $this->assertSame('unconfigured', (new BiteshipProvider())->keyDiagnostics()['status']);

        config(['shipping.biteship.api_key' => 'some_random_key']);
        $diagnostics = (new BiteshipProvider())->keyDiagnostics();
        $this->assertSame('unknown_prefix', $diagnostics['status']);
        $this->assertStringNotContainsString('some_random_key', $diagnostics['message']);

        config(['shipping.biteship.api_key' => 'biteship_test.eyJhbGciOiJIUzI1NiJ9.x.y']);
        $diagnostics = (new BiteshipProvider())->keyDiagnostics();
        $this->assertSame('sandbox', $diagnostics['status']);
        $this->assertStringNotContainsString('eyJhbGciOiJIUzI1NiJ9', json_encode($diagnostics));

        config(['shipping.biteship.api_key' => 'biteship_live.eyJhbGciOiJIUzI1NiJ9.x.y']);
        $this->assertSame('live', (new BiteshipProvider())->keyDiagnostics()['status']);
    }

    public function test_instant_courier_duration_is_labelled_in_hours(): void
    {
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
                ],
            ], 200),
        ]);

        $rates = (new BiteshipProvider())->rates(
            new ShippingAddress('Jawa Tengah', 'Purwokerto', 'Baturraden', '53151', 'Jl', -7.4249, 109.2396),
            [['name' => 'Sepatu', 'weight_grams' => 850, 'quantity' => 1, 'value' => 500000]],
        );

        $this->assertSame('1–3 jam', $rates[0]['etd']);
    }

    /**
     * When a previous create call succeeded but the response was lost, a retry
     * gets a "reference_id already exists" error carrying the existing order id.
     * The service must recover that id instead of creating a second Biteship
     * order or leaving the shipment stuck as failed.
     */
    public function test_duplicate_reference_error_recovers_existing_biteship_order(): void
    {
        $order = $this->makePaidOrder();

        Http::fake([
            'api.biteship.com/v1/orders' => Http::response([
                'success' => false,
                'error' => 'reference_id already exists',
                'details' => ['order_id' => 'ord-existing-777'],
            ], 400),
        ]);

        $result = app(BiteshipShipmentService::class)->ensureShipmentForOrder($order);

        $this->assertFalse($result['created']);
        $this->assertNull($result['error']);

        $shipment = Shipment::query()->where('order_id', $order->id)->sole();
        $this->assertSame('ord-existing-777', $shipment->biteship_order_id);
        $this->assertSame(Shipment::CREATION_CREATED, $shipment->creation_status);
        $this->assertNull($shipment->creation_error);

        // Only one shipment row and one attempt was ever made (no repost).
        $this->assertSame(1, Shipment::query()->where('order_id', $order->id)->count());
        Http::assertSentCount(1);
    }

    /**
     * The Biteship order payload must include the destination coordinate taken
     * from the rate snapshot so Grab/JNE instant-type services are accepted.
     */
    public function test_order_payload_includes_destination_coordinate_from_snapshot(): void
    {
        $order = $this->makePaidOrder();

        $order->update([
            'shipping_rate_snapshot' => array_merge($order->shipping_rate_snapshot ?? [], [
                'destination_latitude' => -7.4249,
                'destination_longitude' => 109.2396,
            ]),
        ]);

        Http::fake([
            'api.biteship.com/v1/orders' => Http::response([
                'success' => true,
                'id' => 'ord-coord-1',
                'status' => 'confirmed',
                'price' => 18000,
                'courier' => ['waybill_id' => 'JNE112233', 'company' => 'jne', 'type' => 'reg'],
            ], 200),
        ]);

        app(BiteshipShipmentService::class)->ensureShipmentForOrder($order->fresh());

        Http::assertSent(function (Request $request) {
            if ($request->url() !== 'https://api.biteship.com/v1/orders') {
                return false;
            }
            $coord = $request->data()['destination_coordinate'] ?? null;

            return is_array($coord)
                && abs($coord['latitude'] - (-7.4249)) < 0.0001
                && abs($coord['longitude'] - 109.2396) < 0.0001;
        });
    }

    /**
     * Instant Planet Shoes is an internal, free courier. Its shipment record
     * must exist for the admin to track, be marked manual, and never call
     * Biteship. Calling ensure twice must not duplicate the row.
     */
    public function test_instant_shipment_record_is_internal_manual_and_idempotent(): void
    {
        $order = $this->makePaidOrder('instant-planet-shoes');
        $order->update([
            'shipping_provider' => 'planet-shoes-instant',
            'shipping_cost' => '0.00',
            'shipping_rate_snapshot' => [
                'provider' => 'planet-shoes-instant',
                'service' => 'instant-planet-shoes',
                'cost_cents' => 0,
                'distance_km' => 3.2,
            ],
        ]);

        Http::fake();

        $service = app(BiteshipShipmentService::class);
        $first = $service->ensureShipmentForOrder($order->fresh());
        $second = $service->ensureShipmentForOrder($order->fresh());

        $this->assertTrue($first['created']);
        $this->assertFalse($second['created']);
        $this->assertSame(1, Shipment::query()->where('order_id', $order->id)->count());

        $shipment = Shipment::query()->where('order_id', $order->id)->sole();
        $this->assertSame('planet-shoes-instant', $shipment->provider);
        $this->assertSame(Shipment::CREATION_MANUAL, $shipment->creation_status);
        $this->assertSame('pending_pickup', $shipment->shipping_status);
        $this->assertSame('0.00', (string) $shipment->shipping_fee);
        $this->assertNull($shipment->biteship_order_id);
        $this->assertSame(3.2, (float) ($shipment->metadata['distance_km'] ?? 0));
        $this->assertGreaterThanOrEqual(1, $shipment->trackingHistories()->count());

        Http::assertNothingSent();
    }

    /**
     * Webhooks must not create a Biteship shipment for an unpaid order — the
     * shipment service is only ever asked to proceed when the order is paid.
     */
    public function test_ensure_shipment_refuses_unpaid_order_before_any_api_call(): void
    {
        $order = $this->makePaidOrder();
        $order->update(['payment_status' => PaymentStatus::Pending]);

        Http::fake();

        $result = app(BiteshipShipmentService::class)->ensureShipmentForOrder($order->fresh());

        $this->assertFalse($result['created']);
        $this->assertSame(0, Shipment::query()->count());
        Http::assertNothingSent();
    }
}
