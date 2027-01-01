<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Shipping\InstantDeliveryProvider;
use App\Services\Shipping\ShippingAddress;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstantDeliveryAdminCmsTest extends TestCase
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
            'instant_eta_text' => 'Estimasi 1–3 jam pada jam operasional toko',
            'instant_config_version' => 1,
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
    }

    private function admin(?Branch $branch, string $email): User
    {
        return User::create([
            'name' => $branch ? 'Admin '.$branch->code() : 'Super Admin',
            'email' => $email,
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'branch_id' => $branch?->id,
            'is_active' => true,
        ]);
    }

    private function instantOrder(): Order
    {
        return Order::create([
            'branch_id' => $this->purwokerto->id,
            'branch_code' => 'PUR',
            'order_number' => 'PS-PUR-20261230-INS001',
            'access_token' => bin2hex(random_bytes(24)),
            'recipient_name' => 'Pelanggan Instant',
            'recipient_phone' => '081234567890',
            'address' => 'Jl. Sudirman Purwokerto No. 88',
            'province' => 'Jawa Tengah',
            'city' => 'Kabupaten Banyumas',
            'district' => 'Purwokerto Timur',
            'postal_code' => '53114',
            'shipping_provider' => 'planet-shoes-instant',
            'shipping_service' => InstantDeliveryProvider::SERVICE,
            'shipping_cost' => 0,
            'shipping_rate_snapshot' => [
                'provider' => 'planet-shoes-instant',
                'service' => InstantDeliveryProvider::SERVICE,
                'distance_km' => 2.4,
                'destination_latitude' => -7.4240,
                'destination_longitude' => 109.2350,
            ],
            'subtotal' => 450000,
            'discount_total' => 0,
            'grand_total' => 450000,
            'order_status' => OrderStatus::Processing,
            'payment_status' => PaymentStatus::Paid,
            'placed_at' => now(),
        ]);
    }

    public function test_operational_hours_and_exact_15km_boundary_are_enforced_server_side(): void
    {
        $provider = app(InstantDeliveryProvider::class);
        $origin = ['slug' => 'purwokerto', 'name' => $this->purwokerto->name];

        $this->purwokerto->update([
            'instant_open_time' => '09:00',
            'instant_close_time' => '20:00',
            'instant_cutoff_time' => '19:30',
        ]);
        Carbon::setTestNow(Carbon::create(2026, 12, 30, 14, 0, 0, 'Asia/Jakarta'));

        // ~14.95 km north of Purwokerto origin (inside 15 km inclusive boundary)
        $insideAddress = new ShippingAddress('Jawa Tengah', 'Kabupaten Banyumas', 'Purwokerto Timur', '53114', 'Jl. Uji', -7.2823, 109.24327861);
        $inside = $provider->evaluate($insideAddress, $origin);
        $this->assertTrue($inside['available']);
        $this->assertLessThanOrEqual(15.0, $inside['distance_km']);
        $this->assertSame(0, $inside['rate']['cost_cents']);
        $this->assertSame(InstantDeliveryProvider::DESCRIPTION, $inside['description']);

        // ~16.5 km north (outside 15 km boundary)
        $outsideAddress = new ShippingAddress('Jawa Tengah', 'Kabupaten Banyumas', 'Baturraden', '53151', 'Jl. Jauh', -7.2680, 109.24327861);
        $outside = $provider->evaluate($outsideAddress, $origin);
        $this->assertFalse($outside['available']);
        $this->assertGreaterThan(15.0, $outside['distance_km']);

        // Unconfigured hours must NOT silently allow 24/7 delivery
        $this->purwokerto->update([
            'instant_open_time' => null,
            'instant_close_time' => null,
            'instant_cutoff_time' => null,
        ]);
        $unconfigured = $provider->evaluate($insideAddress, $origin);
        $this->assertFalse($unconfigured['available']);
        $this->assertSame('hours_unconfigured', $unconfigured['reason_code']);

        // After the same-day cutoff, checkout accepts the order for the next opening.
        $this->purwokerto->update([
            'instant_open_time' => '09:00',
            'instant_close_time' => '20:00',
            'instant_cutoff_time' => '19:30',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 30, 14, 0, 0, 'Asia/Jakarta'));
        $this->assertTrue($provider->evaluate($insideAddress, $origin)['available']);

        Carbon::setTestNow(Carbon::create(2026, 12, 30, 19, 45, 0, 'Asia/Jakarta'));
        $afterCutoff = $provider->evaluate($insideAddress, $origin);
        $this->assertTrue($afterCutoff['available']);
        $this->assertSame(0, $afterCutoff['rate']['cost_cents']);
        $this->assertStringContainsString('31 Des 2026, pukul 09:00 WIB', $afterCutoff['eta']);
        $this->assertSame($afterCutoff['eta'], $afterCutoff['rate']['etd']);
        $this->assertSame('out_of_radius', $provider->evaluate($outsideAddress, $origin)['reason_code']);

        Carbon::setTestNow(Carbon::create(2026, 12, 30, 7, 0, 0, 'Asia/Jakarta'));
        $beforeOpen = $provider->evaluate($insideAddress, $origin);
        $this->assertTrue($beforeOpen['available']);
        $this->assertStringContainsString('30 Des 2026, pukul 09:00 WIB', $beforeOpen['eta']);

        Carbon::setTestNow();
    }

    public function test_admin_purbalingga_is_strictly_blocked_from_instant_cms_while_pur_and_super_admin_can_manage_it(): void
    {
        $superAdmin = $this->admin(null, 'super-instant@qa.test');
        $purAdmin = $this->admin($this->purwokerto, 'pur-instant@qa.test');
        $pbgAdmin = $this->admin($this->purbalingga, 'pbg-instant@qa.test');
        $order = $this->instantOrder();

        // Admin PBG -> 403 on every Instant endpoint
        $this->actingAs($pbgAdmin)->get(route('admin.instant.index'))->assertForbidden();
        $this->actingAs($pbgAdmin)->get(route('admin.instant.show', $order))->assertForbidden();
        $this->actingAs($pbgAdmin)->post(route('admin.instant.settings.update'), [
            'instant_delivery_enabled' => 1,
            'instant_delivery_radius_km' => 15,
        ])->assertForbidden();
        $this->actingAs($pbgAdmin)->post(route('admin.instant.status', $order), [
            'status' => Shipment::INSTANT_PREPARING,
        ])->assertForbidden();

        // Super Admin & Admin PUR -> 200 and can save operational settings (bumping config_version)
        $this->actingAs($superAdmin)->get(route('admin.instant.index'))->assertOk()->assertSee('Instant Planet Shoes');
        $this->actingAs($purAdmin)->get(route('admin.instant.index'))->assertOk()->assertSee($order->order_number);

        $this->actingAs($purAdmin)->post(route('admin.instant.settings.update'), [
            'instant_delivery_enabled' => 1,
            'instant_delivery_radius_km' => 12,
            'instant_open_time' => '09:00',
            'instant_close_time' => '20:00',
            'instant_cutoff_time' => '19:30',
            'instant_eta_text' => 'Estimasi 1–2 jam (Purwokerto)',
        ])->assertRedirect()->assertSessionHas('success');

        $this->purwokerto->refresh();
        $this->assertSame(12, $this->purwokerto->instant_delivery_radius_km);
        $this->assertSame(2, $this->purwokerto->instant_config_version);
        $this->assertSame('19:30', $this->purwokerto->instant_cutoff_time);

        $this->actingAs($purAdmin)->post(route('admin.instant.settings.update'), [
            'instant_delivery_radius_km' => 16,
            'instant_open_time' => '09:00',
            'instant_close_time' => '20:00',
        ])->assertSessionHasErrors('instant_delivery_radius_km');
    }

    public function test_instant_state_machine_enforces_valid_transitions_handover_proof_and_customer_tracking(): void
    {
        Storage::fake('local');
        $purAdmin = $this->admin($this->purwokerto, 'pur-flow@qa.test');
        $order = $this->instantOrder();

        // Invalid direct jump pending -> delivered must be rejected
        $this->actingAs($purAdmin)->post(route('admin.instant.status', $order), [
            'status' => Shipment::INSTANT_DELIVERED,
        ])->assertSessionHasErrors('instant');

        // Valid progression: pending -> preparing -> courier_assigned -> picked_up -> in_transit -> delivered
        $this->actingAs($purAdmin)->post(route('admin.instant.status', $order), [
            'status' => Shipment::INSTANT_PREPARING,
            'note' => 'Pesanan sedang dikemas di gudang Purwokerto.',
        ])->assertRedirect();

        // Assigning courier requires courier name
        $this->actingAs($purAdmin)->post(route('admin.instant.status', $order), [
            'status' => Shipment::INSTANT_COURIER_ASSIGNED,
        ])->assertSessionHasErrors('instant');

        $this->actingAs($purAdmin)->post(route('admin.instant.status', $order), [
            'status' => Shipment::INSTANT_COURIER_ASSIGNED,
            'assigned_courier_name' => 'Mas Budi',
            'assigned_courier_phone' => '081299988877',
            'note' => 'Petugas siap menjemput paket.',
        ])->assertRedirect();

        $this->actingAs($purAdmin)->post(route('admin.instant.status', $order), [
            'status' => Shipment::INSTANT_PICKED_UP,
            'note' => 'Paket sudah dibawa petugas.',
        ])->assertRedirect();

        $this->assertSame(OrderStatus::Shipped, $order->fresh()->order_status);

        $this->actingAs($purAdmin)->post(route('admin.instant.status', $order), [
            'status' => Shipment::INSTANT_IN_TRANSIT,
            'note' => 'Petugas menuju lokasi rumah pelanggan.',
        ])->assertRedirect();

        $proof = UploadedFile::fake()->image('serah-terima.jpg', 640, 480);
        $this->actingAs($purAdmin)->post(route('admin.instant.status', $order), [
            'status' => Shipment::INSTANT_DELIVERED,
            'note' => 'Diterima langsung oleh pelanggan.',
            'handover_proof' => $proof,
        ])->assertRedirect();

        $order->refresh();
        $shipment = $order->shipment()->with('trackingHistories')->firstOrFail();

        $this->assertSame(OrderStatus::Completed, $order->order_status);
        $this->assertSame(Shipment::INSTANT_DELIVERED, $shipment->shipping_status);
        $this->assertNotNull($shipment->handover_at);
        $this->assertNotNull($shipment->handover_proof_path);
        Storage::disk('local')->assertExists($shipment->handover_proof_path);
        $this->assertCount(5, $shipment->trackingHistories);
        $this->assertSame($purAdmin->id, $shipment->trackingHistories->last()->actor_id);

        // Private handover proof accessible to PUR admin, forbidden to PBG admin
        $this->actingAs($purAdmin)->get(route('admin.instant.proof', $order))->assertOk();
        $pbgAdmin = $this->admin($this->purbalingga, 'pbg-proof@qa.test');
        $this->actingAs($pbgAdmin)->get(route('admin.instant.proof', $order))->assertForbidden();

        // Customer order tracking page renders Instant status, officer, and timeline
        $this->get(route('order.status', ['order' => $order, 'lacak' => 1]))
            ->assertOk()
            ->assertSee('Instant Planet Shoes')
            ->assertSee('Terkirim')
            ->assertSee('Mas Budi')
            ->assertSee('Diterima langsung oleh pelanggan.');

        // Terminal state cannot transition back
        $this->actingAs($purAdmin)->post(route('admin.instant.status', $order), [
            'status' => Shipment::INSTANT_PREPARING,
        ])->assertSessionHasErrors('instant');
    }
}
