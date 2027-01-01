<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->getJson(route('admin.notifications'))->assertUnauthorized();
    }

    public function test_active_admin_can_reach_the_dashboard(): void
    {
        $this->actingAs($this->user(User::ROLE_ADMIN))->get(route('admin.dashboard'))->assertOk();
    }

    public function test_dashboard_separates_daily_orders_at_midnight_from_current_tasks(): void
    {
        $this->travelTo(now()->setDate(2026, 1, 1)->setTime(10, 0));
        $this->actingAs($this->user(User::ROLE_ADMIN));
        $midnight = now()->startOfDay();
        foreach ([
            [$midnight->copy()->subDay()->subSecond(), 'completed', 'paid'],
            [$midnight->copy()->subDay(), 'processing', 'paid'],
            [$midnight->copy()->subHour(), 'cancelled', 'paid'],
            [$midnight->copy()->subSecond(), 'pending_payment', 'pending'],
            [$midnight, 'ready_to_ship', 'paid'],
        ] as $index => [$placedAt, $status, $payment]) {
            Order::create([
                'order_number' => 'DAY-'.$index, 'access_token' => str_repeat((string) $index, 64),
                'recipient_name' => 'QA', 'recipient_phone' => '0800000000',
                'address' => 'QA', 'province' => 'QA', 'city' => 'QA', 'district' => 'QA',
                'subtotal' => 100000, 'grand_total' => 100000, 'order_status' => $status,
                'payment_status' => $payment, 'placed_at' => $placedAt,
            ]);
        }

        $this->get(route('admin.dashboard', ['period' => 'yesterday']))
            ->assertOk()->assertViewHas('orderCount', 3)->assertViewHas('ordersPendingPayment', 1)
            ->assertViewHas('ordersReadyToShip', 1)->assertSee('Rp100.000')
            ->assertSee('DAY-1')->assertSee('DAY-3')->assertDontSee('DAY-0')->assertDontSee('DAY-4')
            ->assertSee(route('admin.orders.index', ['from' => '2025-12-31', 'to' => '2025-12-31']));

        $this->get(route('admin.dashboard'))
            ->assertOk()->assertViewHas('orderCount', 1)->assertViewHas('ordersPendingPayment', 0)
            ->assertViewHas('ordersProcessing', 1)->assertSee('DAY-4')->assertDontSee('DAY-3');

        $range = ['from' => '2023-01-01', 'to' => '2025-12-31'];
        $this->get(route('admin.dashboard', $range))
            ->assertOk()->assertViewHas('orderCount', 4)->assertViewHas('ordersPendingPayment', 1)
            ->assertSee('Rp200.000')->assertSee('DAY-0')->assertDontSee('DAY-4')
            ->assertSee(route('admin.orders.index', $range));
    }

    public function test_dashboard_rejects_invalid_ranges(): void
    {
        $this->actingAs($this->user(User::ROLE_ADMIN));
        $this->travelTo(now()->setDate(2026, 1, 1));
        foreach ([
            ['from' => '2025-02-29', 'to' => '2025-03-01'],
            ['from' => '2025-01-01'],
            ['from' => '2025-12-31', 'to' => '2024-01-01'],
            ['from' => '2025-12-31', 'to' => '2026-01-02'],
        ] as $range) {
            $this->from(route('admin.dashboard'))->get(route('admin.dashboard', $range))
                ->assertRedirect(route('admin.dashboard'))->assertSessionHasErrors();
        }
    }

    public function test_notifications_only_show_events_allowed_for_the_admin_role(): void
    {
        $order = Order::create([
            'branch_id' => $this->branch()->id,
            'order_number' => 'QA-NOTIF', 'access_token' => str_repeat('a', 64),
            'recipient_name' => 'QA', 'recipient_phone' => '0800000000',
            'address' => 'QA', 'province' => 'QA', 'city' => 'QA', 'district' => 'QA',
            'subtotal' => 100000, 'grand_total' => 100000, 'order_status' => 'processing',
            'payment_status' => 'paid', 'placed_at' => now(),
        ]);
        $order->histories()->create(['to_status' => 'pending_payment']);
        $order->histories()->create(['from_status' => 'pending_payment', 'to_status' => 'pending_payment']);
        $order->histories()->create(['from_status' => 'pending_payment', 'to_status' => 'processing']);

        $this->actingAs($this->user(User::ROLE_ORDER))->getJson(route('admin.notifications'))
            ->assertOk()->assertJsonCount(2)->assertJsonFragment(['title' => 'Pesanan baru'])
            ->assertJsonFragment(['title' => 'Pembayaran lunas', 'detail' => 'QA-NOTIF'])
            ->assertJsonFragment(['url' => route('admin.orders.show', $order, false)])
            ->assertDontSee('0800000000');
        $this->actingAs($this->user(User::ROLE_PRODUCT))->getJson(route('admin.notifications'))
            ->assertOk()->assertExactJson([]);
        $this->actingAs($this->user(User::ROLE_SERVICE))->getJson(route('admin.notifications'))
            ->assertOk()->assertExactJson([]);
    }

    public function test_staff_role_is_forbidden(): void
    {
        $this->actingAs($this->user(User::ROLE_STAFF))->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_inactive_admin_is_forbidden(): void
    {
        $admin = $this->user(User::ROLE_ADMIN);
        $admin->update(['is_active' => false]);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_login_accepts_valid_credentials_and_regenerates_session(): void
    {
        $user = $this->user(User::ROLE_ADMIN);

        $this->post(route('admin.login.submit'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_rejects_inactive_account(): void
    {
        $user = $this->user(User::ROLE_ADMIN);
        $user->update(['is_active' => false]);

        $this->from(route('admin.login'))->post(route('admin.login.submit'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_is_rate_limited_after_five_failures(): void
    {
        $user = $this->user(User::ROLE_ADMIN);

        foreach (range(1, 5) as $attempt) {
            $this->post(route('admin.login.submit'), [
                'email' => $user->email,
                'password' => 'salah',
            ])->assertSessionHasErrors('email');
        }

        $this->post(route('admin.login.submit'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => ucfirst($role).' Uji',
            'email' => $role.'@uji.test',
            'password' => 'password',
            'role' => $role,
            'branch_id' => $role === User::ROLE_ADMIN ? null : $this->branch()->id,
            'is_active' => true,
        ]);
    }

    private function branch(): Branch
    {
        return Branch::query()->firstOrCreate(
            ['slug' => Branch::PURWOKERTO],
            ['code' => 'PUR', 'name' => 'Planet Shoes Purwokerto', 'address' => 'Purwokerto', 'is_active' => true],
        );
    }
}
