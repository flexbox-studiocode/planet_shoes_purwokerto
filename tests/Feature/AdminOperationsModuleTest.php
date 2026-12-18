<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\SupportTicket;
use App\Models\User;
use Tests\TestCase;

class AdminOperationsModuleTest extends TestCase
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

    public function test_admin_can_list_open_support_ticket_reply_and_update_status(): void
    {
        $customer = Customer::create([
            'name' => 'QA Customer', 'email' => 'qa-customer@example.test', 'password' => 'password', 'is_active' => true,
        ]);
        $ticket = SupportTicket::create([
            'ticket_number' => 'TKT-0001', 'customer_id' => $customer->id, 'category' => 'order',
            'subject' => 'QA ticket', 'status' => SupportTicket::STATUS_OPEN, 'priority' => 'normal',
        ]);

        $this->actingAs($this->admin(User::ROLE_SERVICE));
        $this->get(route('admin.tickets.index'))->assertOk()->assertSee('TKT-0001');
        $this->get(route('admin.tickets.show', $ticket))->assertOk()->assertSee('QA ticket');

        $this->post(route('admin.tickets.reply', $ticket), ['body' => 'Kami bantu cek pesanan.'])->assertRedirect();
        $this->assertDatabaseHas('support_ticket_messages', ['support_ticket_id' => $ticket->id, 'is_internal' => false]);
        $this->assertSame(SupportTicket::STATUS_WAITING_CUSTOMER, $ticket->fresh()->status);

        $this->post(route('admin.tickets.status', $ticket), ['status' => SupportTicket::STATUS_RESOLVED])->assertRedirect();
        $this->assertSame(SupportTicket::STATUS_RESOLVED, $ticket->fresh()->status);
        $this->assertNotNull($ticket->fresh()->closed_at);

        $this->post(route('admin.tickets.reply', $ticket), ['body' => 'Balasan setelah ditutup.'])->assertSessionHasErrors('body');
        $this->assertDatabaseCount('support_ticket_messages', 1);
    }

    public function test_support_tickets_require_support_permission(): void
    {
        $this->actingAs($this->admin(User::ROLE_PRODUCT));
        $this->get(route('admin.tickets.index'))->assertForbidden();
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
