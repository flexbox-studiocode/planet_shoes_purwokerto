<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Tests\TestCase;

class AdminShipmentListingTest extends TestCase
{
    public function test_shipments_page_lists_paid_orders_and_requires_order_permission(): void
    {
        $order = $this->order();
        $order->update(['payment_status' => 'paid', 'order_status' => 'processing']);

        $this->actingAs($this->admin(User::ROLE_ORDER));
        $this->get(route('admin.shipments.index'))->assertOk()->assertSee($order->order_number);

        $this->actingAs($this->admin(User::ROLE_SERVICE));
        $this->get(route('admin.shipments.index'))->assertForbidden();
    }

    private function admin(string $role): User
    {
        return User::create(['name' => 'QA '.$role, 'email' => $role.'@qa.test', 'password' => 'password', 'role' => $role, 'is_active' => true]);
    }

    private function order(): Order
    {
        return Order::create([
            'order_number' => 'QA-SHIP-001', 'access_token' => str_repeat('s', 64), 'recipient_name' => 'QA Recipient',
            'recipient_phone' => '0800000000', 'address' => 'QA address', 'province' => 'QA', 'city' => 'QA', 'district' => 'QA',
            'subtotal' => 100000, 'grand_total' => 100000, 'payment_status' => 'pending', 'order_status' => 'pending_payment', 'placed_at' => now(),
        ]);
    }
}
