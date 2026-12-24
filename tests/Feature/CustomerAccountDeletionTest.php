<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerDeletionRequest;
use App\Models\Order;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CustomerAccountDeletionTest extends TestCase
{
    private function customer(array $overrides = []): Customer
    {
        return Customer::create(array_merge([
            'name' => 'Pelanggan Hapus',
            'email' => 'hapus@example.test',
            'password' => 'PlanetShoes@2026',
            'is_active' => true,
            'email_verified_at' => now(),
        ], $overrides));
    }

    private function order(Customer $customer): Order
    {
        return Order::create([
            'customer_id' => $customer->id,
            'order_number' => 'PS-DEL-001',
            'access_token' => str_repeat('d', 64),
            'recipient_name' => 'Pelanggan Hapus',
            'recipient_phone' => '08123456789',
            'address' => 'Jl. Test 1',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Purwokerto Barat',
            'subtotal' => 100000,
            'grand_total' => 100000,
            'payment_status' => 'paid',
            'order_status' => 'completed',
            'placed_at' => now(),
        ]);
    }

    private function confirm(Customer $customer): void
    {
        $this->actingAs($customer, 'customer')
            ->post(route('customer.account.destroy.confirm'))
            ->assertOk()
            ->assertJsonPath('confirmed', true);
    }

    private function deleteRequest(Customer $customer, string $password)
    {
        // withSession mirrors the active server-side confirmation window that
        // the browser keeps in its session cookie between the two requests.
        // The frontend countdown is UX; the server enforces the same 5-second
        // window. Simulate the user having waited for it to finish.
        $this->travel(6)->seconds();

        return $this->actingAs($customer, 'customer')
            ->delete(route('customer.account.destroy'), ['password' => $password]);
    }

    public function test_deletion_with_correct_password_anonymises_account_and_retains_orders(): void
    {
        Queue::fake();
        $customer = $this->customer();
        $order = $this->order($customer);

        $this->confirm($customer);

        $this->deleteRequest($customer, 'PlanetShoes@2026')
            ->assertRedirect(route('home'));

        $this->app['auth']->forgetGuards();
        $this->assertGuest('customer');
        $this->assertSoftDeleted('customers', ['id' => $customer->id]);

        // Order + financial record untouched.
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'grand_total' => 100000]);
        $this->assertSame($customer->id, $order->fresh()->customer_id);

        // Personal data anonymised.
        $trashed = Customer::withTrashed()->find($customer->id);
        $this->assertSame('Akun dihapus', $trashed->name);
        $this->assertNull($trashed->phone);
        $this->assertFalse($trashed->is_active);
        $this->assertStringEndsWith('@deleted.invalid', $trashed->email);
        $this->assertNotSame('PlanetShoes@2026', $trashed->password);

        $this->assertDatabaseHas('customer_deletion_requests', [
            'customer_id' => $customer->id,
            'orders_retained_count' => 1,
        ]);
    }

    public function test_deletion_with_wrong_password_is_rejected(): void
    {
        $customer = $this->customer();
        $this->confirm($customer);

        $this->deleteRequest($customer, 'WrongPassword@1')
            ->assertSessionHasErrors('password');

        $this->assertNotSoftDeleted('customers', ['id' => $customer->id]);
        $this->assertAuthenticated('customer');
    }

    public function test_deletion_requires_five_second_server_confirmation(): void
    {
        $customer = $this->customer();

        // Skip confirmation endpoint entirely.
        $this->actingAs($customer, 'customer')
            ->delete(route('customer.account.destroy'), ['password' => 'PlanetShoes@2026'])
            ->assertSessionHasErrors('delete_account');

        $this->assertNotSoftDeleted('customers', ['id' => $customer->id]);

        // Confirmation still within cooldown window.
        $this->actingAs($customer, 'customer')
            ->withSession(['account_delete_confirmed_until' => now()->addSeconds(3)->timestamp])
            ->delete(route('customer.account.destroy'), ['password' => 'PlanetShoes@2026'])
            ->assertSessionHasErrors('delete_account');

        $this->assertNotSoftDeleted('customers', ['id' => $customer->id]);
    }

    public function test_cancel_leaves_account_untouched(): void
    {
        $customer = $this->customer();
        $this->confirm($customer);

        // User cancels: no delete request is sent, nothing changes.
        $this->actingAs($customer, 'customer')->get(route('customer.profile'))->assertOk();

        $this->assertNotSoftDeleted('customers', ['id' => $customer->id]);
        $this->assertDatabaseCount('customer_deletion_requests', 0);
        $this->assertSame('Pelanggan Hapus', $customer->fresh()->name);
    }

    public function test_deleted_account_cannot_login_again(): void
    {
        Queue::fake();
        $customer = $this->customer();
        $this->confirm($customer);
        $this->deleteRequest($customer, 'PlanetShoes@2026');

        $this->post(route('customer.login.submit'), [
            'email' => $customer->email,
            'password' => 'PlanetShoes@2026',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('customer');
    }

    public function test_deletion_email_notification_is_queued(): void
    {
        Queue::fake();
        $customer = $this->customer();
        $this->confirm($customer);

        $this->deleteRequest($customer, 'PlanetShoes@2026');

        Queue::assertPushed(\App\Jobs\SendTransactionalEmail::class, function ($job) use ($customer) {
            return $job->template === 'account-deleted'
                && $job->toEmail === $customer->email
                && $job->subject === 'Pemberitahuan Penghapusan Akun Planet Shoes';
        });
    }

    public function test_email_failure_does_not_roll_back_deletion(): void
    {
        config(['services.brevo.enabled' => true, 'services.brevo.api_key' => 'test-key']);
        \Illuminate\Support\Facades\Http::fake([
            'api.brevo.com/*' => \Illuminate\Support\Facades\Http::response(['message' => 'down'], 500),
        ]);

        $customer = $this->customer();
        $this->confirm($customer);

        $this->deleteRequest($customer, 'PlanetShoes@2026')
            ->assertRedirect(route('home'));

        $this->assertSoftDeleted('customers', ['id' => $customer->id]);
    }

    public function test_session_and_tokens_are_revoked(): void
    {
        Queue::fake();
        $customer = $this->customer();
        $customer->forceFill(['remember_token' => 'old-token'])->save();

        $this->confirm($customer);
        $this->deleteRequest($customer, 'PlanetShoes@2026');

        $this->app['auth']->forgetGuards();
        $this->assertGuest('customer');
        $this->assertNotSame('old-token', $customer->fresh()->remember_token);
    }

    public function test_retention_purge_removes_tombstone_after_window(): void
    {
        Queue::fake();
        $customer = $this->customer();
        $order = $this->order($customer);
        $this->confirm($customer);
        $this->deleteRequest($customer, 'PlanetShoes@2026');

        // Not due yet.
        $this->artisan('account:purge-deleted')->assertExitCode(0);
        $this->assertNotNull(Customer::withTrashed()->find($customer->id));

        $this->travel(91)->days();
        $this->artisan('account:purge-deleted')->assertExitCode(0);

        $this->assertNull(Customer::withTrashed()->find($customer->id));
        $this->assertDatabaseHas('customer_deletion_requests', ['purged_at' => CustomerDeletionRequest::first()->purged_at]);
        // Orders still retained with null customer link.
        $this->assertDatabaseHas('orders', ['order_number' => 'PS-DEL-001', 'customer_id' => null]);
    }

    public function test_profile_shows_danger_zone_and_modal(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer, 'customer')
            ->get(route('customer.profile'))
            ->assertOk()
            ->assertSee('Zona Berbahaya')
            ->assertSee('Hapus akun saya')
            ->assertSee('Yakin ingin menghapus akun?')
            ->assertSee(route('customer.account.destroy'), false)
            ->assertSee(route('customer.account.destroy.confirm'), false);
    }
}
