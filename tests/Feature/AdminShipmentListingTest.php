<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\User;
use Tests\TestCase;

class AdminShipmentListingTest extends TestCase
{
    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'code' => 'PUR',
            'slug' => Branch::PURWOKERTO,
            'name' => 'Planet Shoes Purwokerto',
            'address' => 'Purwokerto',
            'is_active' => true,
        ]);
    }

    public function test_shipments_page_lists_paid_orders_and_requires_order_permission(): void
    {
        $order = $this->order();
        $order->update(['payment_status' => 'paid', 'order_status' => 'processing']);

        $this->actingAs($this->admin(User::ROLE_ORDER));
        $this->get(route('admin.shipments.index'))->assertOk()->assertSee($order->order_number);

        $this->actingAs($this->admin(User::ROLE_SERVICE));
        $this->get(route('admin.shipments.index'))->assertForbidden();
    }

    /**
     * Instant Planet Shoes is an internal courier with no carrier waybill, so
     * admin must be able to record dispatch and move the order to shipped
     * without entering a tracking number.
     */
    public function test_instant_order_can_be_marked_shipped_without_tracking_number(): void
    {
        $order = $this->order();
        $order->update([
            'payment_status' => 'paid',
            'order_status' => 'ready_to_ship',
            'shipping_provider' => 'planet-shoes-instant',
            'shipping_service' => 'Instant Planet Shoes',
            'shipping_cost' => 0,
            'shipping_rate_snapshot' => ['provider' => 'planet-shoes-instant'],
        ]);

        $this->actingAs($this->admin(User::ROLE_ORDER));

        $this->post(route('admin.orders.shipment', $order), [
            'provider' => 'planet-shoes-instant',
            'service' => 'Instant Planet Shoes',
        ])->assertRedirect();

        $this->assertSame('shipped', $order->fresh()->order_status->value);
        $this->assertDatabaseHas('shipments', ['order_id' => $order->id, 'provider' => 'planet-shoes-instant']);

        // The order detail page renders the internal-shipment note.
        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('Instant Planet Shoes');
    }

    /**
     * A regular courier order still requires a tracking number — the instant
     * exemption must not weaken the normal flow.
     */
    public function test_carrier_order_still_requires_tracking_number(): void
    {
        $order = $this->order();
        $order->update([
            'payment_status' => 'paid',
            'order_status' => 'ready_to_ship',
            'shipping_provider' => 'jne',
            'shipping_service' => 'jne:reg',
        ]);

        $this->actingAs($this->admin(User::ROLE_ORDER));

        $this->post(route('admin.orders.shipment', $order), [
            'provider' => 'jne',
            'service' => 'jne:reg',
        ])->assertSessionHasErrors('tracking_number');

        $this->assertSame('ready_to_ship', $order->fresh()->order_status->value);
    }

    private function admin(string $role, ?Branch $branch = null): User
    {
        $branch ??= $this->branch;
        $suffix = $branch->id === $this->branch->id ? '' : '-'.$branch->slug;

        return User::create(['name' => 'QA '.$role.$suffix, 'email' => $role.$suffix.'@qa.test', 'password' => 'password', 'role' => $role, 'branch_id' => $branch->id, 'is_active' => true]);
    }

    private function order(string $number = 'QA-SHIP-001', ?Branch $branch = null): Order
    {
        $branch ??= $this->branch;

        return Order::create([
            'branch_id' => $branch->id,
            'order_number' => $number, 'access_token' => hash('sha256', $number), 'recipient_name' => 'QA Recipient',
            'recipient_phone' => '0800000000', 'address' => 'QA address', 'province' => 'QA', 'city' => 'QA', 'district' => 'QA',
            'subtotal' => 100000, 'grand_total' => 100000, 'payment_status' => 'pending', 'order_status' => 'pending_payment', 'placed_at' => now(),
        ]);
    }

    public function test_history_shows_branch_scoped_stats_filters_badges_and_detail_timeline(): void
    {
        $pbg = Branch::create([
            'code' => 'PBG',
            'slug' => Branch::PURBALINGGA,
            'name' => 'Planet Shoes Purbalingga',
            'address' => 'Purbalingga',
            'is_active' => true,
        ]);

        $regularOrder = $this->order('QA-REG-001');
        $regularOrder->update([
            'payment_status' => 'paid',
            'order_status' => 'ready_to_ship',
            'shipping_cost' => 15000,
            'shipping_provider' => 'biteship',
            'shipping_service' => 'jne:reg',
        ]);
        $regular = Shipment::create([
            'order_id' => $regularOrder->id,
            'branch_id' => $this->branch->id,
            'provider' => 'biteship',
            'service' => 'jne:reg',
            'courier_name' => 'JNE',
            'courier_code' => 'jne',
            'courier_service_name' => 'Reguler',
            'tracking_number' => 'RESI-JNE-123',
            'waybill_id' => 'WB-123',
            'shipping_status' => 'picked',
            'shipping_fee' => 15000,
            'creation_status' => Shipment::CREATION_CREATED,
        ]);
        $regular->trackingHistories()->create([
            'status' => 'picked',
            'note' => 'Paket dijemput kurir JNE.',
            'occurred_at' => now()->subHour(),
        ]);

        $instantOrder = $this->order('QA-INS-001');
        $instantOrder->update([
            'payment_status' => 'paid',
            'order_status' => 'shipped',
            'shipping_provider' => 'planet-shoes-instant',
            'shipping_service' => 'Instant Planet Shoes',
        ]);
        $instant = Shipment::create([
            'order_id' => $instantOrder->id,
            'branch_id' => $this->branch->id,
            'provider' => 'planet-shoes-instant',
            'service' => 'Instant Planet Shoes',
            'courier_name' => 'Planet Shoes',
            'assigned_courier_name' => 'Mas Andi',
            'assigned_courier_phone' => '081200000001',
            'shipping_status' => Shipment::INSTANT_IN_TRANSIT,
            'shipping_fee' => 0,
            'creation_status' => Shipment::CREATION_MANUAL,
        ]);

        $failedOrder = $this->order('QA-FAIL-001');
        $failedOrder->update(['payment_status' => 'paid', 'order_status' => 'processing']);
        Shipment::create([
            'order_id' => $failedOrder->id,
            'branch_id' => $this->branch->id,
            'provider' => 'biteship',
            'service' => 'sicepat:reg',
            'shipping_status' => null,
            'creation_status' => Shipment::CREATION_FAILED,
            'creation_error' => 'Area tidak terlayani',
        ]);

        $otherBranchOrder = $this->order('QA-PBG-001', $pbg);
        $otherBranchOrder->update(['payment_status' => 'paid', 'order_status' => 'completed', 'shipping_provider' => 'biteship']);
        Shipment::create([
            'order_id' => $otherBranchOrder->id,
            'branch_id' => $pbg->id,
            'provider' => 'biteship',
            'service' => 'jne:reg',
            'shipping_status' => 'delivered',
            'creation_status' => Shipment::CREATION_CREATED,
        ]);

        $purAdmin = $this->admin(User::ROLE_ORDER);
        $this->actingAs($purAdmin);
        $history = $this->get(route('admin.shipments.history'));
        $history->assertOk()
            ->assertSee('Ringkasan status pengiriman', false)
            ->assertSee('QA-REG-001')
            ->assertSee('QA-INS-001')
            ->assertSee('QA-FAIL-001')
            ->assertDontSee('QA-PBG-001')
            ->assertSee('Biteship / Ekspedisi')
            ->assertSee('Instant Planet Shoes')
            ->assertSee('RESI-JNE-123')
            ->assertSee('Mas Andi')
            ->assertSee('Rp15.000')
            ->assertSee('admin-badge purple', false)
            ->assertSee('admin-badge red', false)
            ->assertSee('/admin/shipments/history/'.$regular->id, false);

        // Stats are branch-scoped: 3 Pur shipments, 2 shipping (picked + in_transit), 1 failed.
        $this->assertSame(3, $history->viewData('stats')['total']);
        $this->assertSame(2, $history->viewData('stats')['shipping']);
        $this->assertSame(1, $history->viewData('stats')['failed']);
        $this->assertSame(0, $history->viewData('stats')['waiting']);

        // Filters: type, status, courier, search, and date range.
        $this->get(route('admin.shipments.history', ['type' => 'instant']))
            ->assertOk()->assertSee('QA-INS-001')->assertDontSee('QA-REG-001');
        $this->get(route('admin.shipments.history', ['status' => 'failed']))
            ->assertOk()->assertSee('QA-FAIL-001')->assertDontSee('QA-REG-001')->assertDontSee('QA-INS-001');
        $this->get(route('admin.shipments.history', ['courier' => 'JNE']))
            ->assertOk()->assertSee('QA-REG-001')->assertDontSee('QA-INS-001')->assertDontSee('QA-FAIL-001');
        $this->get(route('admin.shipments.history', ['q' => 'RESI-JNE-123']))
            ->assertOk()->assertSee('QA-REG-001')->assertDontSee('QA-INS-001');
        $this->get(route('admin.shipments.history', [
            'date_from' => now()->addDay()->toDateString(),
            'date_to' => now()->addDays(2)->toDateString(),
        ]))->assertOk()->assertDontSee('QA-REG-001');

        // Detail page shows timeline and API log history.
        $this->get(route('admin.shipments.history.show', $regular))
            ->assertOk()
            ->assertSee('Detail Histori Pengiriman')
            ->assertSee('Timeline &amp; Histori Pengiriman', false)
            ->assertSee('Paket dijemput kurir JNE.')
            ->assertSee('Paket Dijemput')
            ->assertSee('Biteship')
            ->assertSee('RESI-JNE-123');

        $this->get(route('admin.shipments.history.show', $instant))
            ->assertOk()
            ->assertSee('Instant Planet Shoes')
            ->assertSee('Mas Andi')
            ->assertSee('Dalam Pengantaran');

        // Branch isolation on the detail route.
        $pbgAdmin = $this->admin(User::ROLE_ORDER, $pbg);
        $this->actingAs($pbgAdmin)->get(route('admin.shipments.history.show', $regular))->assertForbidden();
        $this->actingAs($pbgAdmin)->get(route('admin.shipments.history.show', $instant))->assertForbidden();
        $this->actingAs($purAdmin)->get(route('admin.shipments.history.show', $otherBranchOrder->shipment()->firstOrFail()))->assertForbidden();
    }
}
