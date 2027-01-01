<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\ShipmentApiLog;
use App\Models\ShippingWebhookEvent;
use App\Models\User;
use App\Services\Shipping\BiteshipShipmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BiteshipHardeningTest extends TestCase
{
    use RefreshDatabase;

    private Branch $pur;

    private Branch $pbg;

    private User $purAdmin;

    private User $pbgAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'shipping.provider' => 'biteship',
            'shipping.biteship.api_key' => 'biteship_test_fake_key_123',
            'shipping.biteship.base_url' => 'https://api.biteship.com',
            'shipping.biteship.webhook_signature_key' => 'X-Biteship-Signature',
            'shipping.biteship.webhook_signature_secret' => 'whsec_test_123',
        ]);

        $this->pur = Branch::query()->firstOrCreate(
            ['slug' => Branch::PURWOKERTO],
            [
                'code' => 'PUR',
                'name' => 'Planet Shoes Purwokerto',
                'address' => 'Glempang, Purwokerto Lor 53114',
                'phone' => '081200000001',
                'latitude' => -7.416791134734331,
                'longitude' => 109.24327861071106,
                'instant_delivery_enabled' => true,
                'is_active' => true,
            ],
        );

        $this->pbg = Branch::query()->firstOrCreate(
            ['slug' => Branch::PURBALINGGA],
            [
                'code' => 'PBG',
                'name' => 'Planet Shoes Purbalingga',
                'address' => 'Jl. Jend. Sudirman No.162, Purbalingga 53317',
                'phone' => '081200000002',
                'latitude' => -7.390294135230141,
                'longitude' => 109.36816395089798,
                'instant_delivery_enabled' => false,
                'is_active' => true,
            ],
        );

        $this->purAdmin = User::create([
            'name' => 'Admin PUR',
            'email' => 'pur-ship@example.test',
            'password' => 'StrongPass123!',
            'role' => User::ROLE_ADMIN,
            'branch_id' => $this->pur->id,
            'is_active' => true,
        ]);

        $this->pbgAdmin = User::create([
            'name' => 'Admin PBG',
            'email' => 'pbg-ship@example.test',
            'password' => 'StrongPass123!',
            'role' => User::ROLE_ADMIN,
            'branch_id' => $this->pbg->id,
            'is_active' => true,
        ]);
    }

    private function makePaidOrder(Branch $branch, string $number): Order
    {
        $order = Order::create([
            'branch_id' => $branch->id,
            'branch_code' => $branch->code(),
            'order_number' => $number,
            'access_token' => str_pad($number, 48, 'x'),
            'recipient_name' => 'Penerima Test',
            'recipient_phone' => '081234567890',
            'address' => 'Jl. Alamat Tujuan 99',
            'province' => 'Jawa Tengah',
            'city' => 'Banyumas',
            'district' => 'Purwokerto Selatan',
            'village' => 'Karanglesem',
            'postal_code' => '53144',
            'subtotal' => 400000,
            'discount_total' => 0,
            'shipping_cost' => 18000,
            'grand_total' => 418000,
            'order_status' => OrderStatus::Processing,
            'payment_status' => PaymentStatus::Paid,
            'shipping_provider' => 'biteship',
            'shipping_service' => 'jne:reg',
            'shipping_rate_snapshot' => [
                'provider' => 'biteship',
                'courier' => 'jne',
                'courier_code' => 'jne',
                'service' => 'jne:reg',
                'destination_latitude' => -7.4310,
                'destination_longitude' => 109.2500,
            ],
            'placed_at' => now(),
        ]);

        $order->items()->create([
            'product_name' => 'Sepatu Test',
            'sku' => 'TST-42',
            'variant_size' => '42',
            'unit_price' => 400000,
            'quantity' => 1,
            'line_total' => 400000,
        ]);

        return $order;
    }

    public function test_scenario_g_biteship_failure_keeps_order_paid_logs_api_and_retry_is_idempotent(): void
    {
        Http::fakeSequence()
            ->push(['success' => false, 'error' => 'Temporary Biteship outage'], 503)
            ->push([
                'success' => true,
                'id' => 'bs_order_001',
                'status' => 'confirmed',
                'price' => 21000,
                'courier' => [
                    'company' => 'jne',
                    'type' => 'reg',
                    'tracking_id' => 'TRK001',
                    'waybill_id' => 'AWB001',
                ],
            ], 200);

        $order = $this->makePaidOrder($this->pur, 'PS-PUR-BS-001');

        // 1. First attempt fails: payment MUST remain Paid, API log recorded.
        $res1 = app(BiteshipShipmentService::class)->ensureShipmentForOrder($order);
        $this->assertFalse($res1['created']);
        $this->assertNotNull($res1['error']);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame(Shipment::CREATION_FAILED, $res1['shipment']->creation_status);
        $this->assertSame(1, ShipmentApiLog::query()->where('order_id', $order->id)->where('is_success', false)->count());

        // 2. Admin retries shipment: succeeds, stores origin+destination snapshots & actual cost.
        $this->actingAs($this->purAdmin, 'web')
            ->post(route('admin.orders.shipment.retry', $order))
            ->assertRedirect();

        $shipment = $order->fresh()->shipment;
        $this->assertSame('bs_order_001', $shipment->biteship_order_id);
        $this->assertSame(Shipment::CREATION_CREATED, $shipment->creation_status);
        $this->assertSame('21000.00', $shipment->actual_shipping_cost);
        $this->assertEqualsWithDelta(-7.416791134734331, $shipment->origin_snapshot['latitude'], 0.0001);
        $this->assertEqualsWithDelta(109.24327861071106, $shipment->origin_snapshot['longitude'], 0.0001);
        $this->assertSame('Jl. Alamat Tujuan 99', $shipment->destination_snapshot['address']);

        // 3. Second retry is strictly idempotent: returns existing shipment with no extra API call.
        $res3 = app(BiteshipShipmentService::class)->ensureShipmentForOrder($order->fresh());
        $this->assertFalse($res3['created']);
        $this->assertNull($res3['error']);
        $this->assertSame(2, ShipmentApiLog::query()->where('order_id', $order->id)->count());

        // 4. Cross-branch admin cannot retry PUR shipment.
        $this->actingAs($this->pbgAdmin, 'web')
            ->post(route('admin.orders.shipment.retry', $order))
            ->assertForbidden();
    }

    public function test_purbalingga_order_uses_purbalingga_coordinates_never_purwokerto(): void
    {
        Http::fake([
            'api.biteship.com/v1/orders' => Http::response([
                'success' => true,
                'id' => 'bs_pbg_001',
                'status' => 'confirmed',
                'price' => 19000,
                'courier' => ['company' => 'jne', 'type' => 'reg', 'tracking_id' => 'TRKPBG', 'waybill_id' => 'AWBPBG'],
            ], 200),
        ]);

        $order = $this->makePaidOrder($this->pbg, 'PS-PBG-BS-001');
        $res = app(BiteshipShipmentService::class)->ensureShipmentForOrder($order);

        $this->assertTrue($res['created']);
        $this->assertEqualsWithDelta(-7.390294135230141, $res['shipment']->origin_snapshot['latitude'], 0.0001);
        $this->assertEqualsWithDelta(109.36816395089798, $res['shipment']->origin_snapshot['longitude'], 0.0001);
        $this->assertFalse((bool) $this->pbg->fresh()->instant_delivery_enabled);
    }

    public function test_unknown_biteship_webhook_event_is_safely_logged_and_ignored(): void
    {
        $response = $this->postJson(
            route('webhooks.shipping.biteship'),
            ['id' => 'deliv_unk_1', 'event' => 'order.future_unknown', 'order_id' => 'bs_x'],
            ['X-Biteship-Signature' => 'whsec_test_123'],
        );

        $response->assertOk();
        $this->assertDatabaseHas('shipping_webhook_events', [
            'delivery_id' => 'deliv_unk_1',
            'processing_status' => 'unknown_event',
        ]);
        $this->assertSame(1, ShippingWebhookEvent::query()->where('delivery_id', 'deliv_unk_1')->count());
    }
}
