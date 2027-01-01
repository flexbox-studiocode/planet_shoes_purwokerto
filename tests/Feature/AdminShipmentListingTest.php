<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Branch;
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

    private function admin(string $role): User
    {
        return User::create(['name' => 'QA '.$role, 'email' => $role.'@qa.test', 'password' => 'password', 'role' => $role, 'branch_id' => $this->branch->id, 'is_active' => true]);
    }

    private function order(): Order
    {
        return Order::create([
            'branch_id' => $this->branch->id,
            'order_number' => 'QA-SHIP-001', 'access_token' => str_repeat('s', 64), 'recipient_name' => 'QA Recipient',
            'recipient_phone' => '0800000000', 'address' => 'QA address', 'province' => 'QA', 'city' => 'QA', 'district' => 'QA',
            'subtotal' => 100000, 'grand_total' => 100000, 'payment_status' => 'pending', 'order_status' => 'pending_payment', 'placed_at' => now(),
        ]);
    }
}
