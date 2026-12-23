<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class CustomerAuthenticationTest extends TestCase
{
    public function test_customer_can_register_login_profile_update_profile_change_password_and_logout(): void
    {
        $this->post(route('customer.register.submit'), [
            'name' => 'Customer QA', 'email' => 'customer@example.test',
            'password' => 'Password123!', 'password_confirmation' => 'Password123!',
            'terms' => '1',
        ])->assertRedirect(route('customer.verify.show'));

        $customer = Customer::firstOrFail();
        $this->assertSame(config('policies.version'), $customer->policy_version);
        $this->assertNotNull($customer->policy_accepted_at);
        $this->assertAuthenticated('customer');

        // Complete the OTP verification required before the account is usable.
        $customer->forceFill(['email_verified_at' => now()])->save();
        // The guard caches the pre-verification model; re-authenticate fresh.
        $this->actingAs($customer->fresh(), 'customer');
        $this->get(route('customer.profile'))->assertOk()->assertSee('Customer QA');
        $this->put(route('customer.profile.update'), [
            'name' => 'Updated QA', 'email' => $customer->email, 'phone' => '08123456789',
        ])->assertRedirect();
        $this->put(route('customer.password.change'), [
            'current_password' => 'Password123!', 'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertRedirect();
        $this->post(route('customer.logout'))->assertRedirect(route('home'));
        $this->assertGuest('customer');

        $this->post(route('customer.login.submit'), [
            'email' => $customer->email, 'password' => 'NewPassword123!',
        ])->assertRedirect(route('customer.profile'));
        $this->assertAuthenticatedAs($customer->fresh(), 'customer');
    }

    public function test_customer_password_reset_request_builds_a_valid_customer_reset_link(): void
    {
        config(['mail.default' => 'array']);
        $customer = Customer::create([
            'name' => 'Customer QA', 'email' => 'reset-request@example.test',
            'password' => 'Password123!', 'is_active' => true,
        ]);

        $this->from(route('customer.password.request'))
            ->post(route('customer.password.email'), ['email' => $customer->email])
            ->assertRedirect(route('customer.password.request'))
            ->assertSessionHas('status');
        $this->get(route('customer.password.request'))->assertOk()->assertSee('Periksa emailmu');
        $this->assertDatabaseHas('customer_password_reset_tokens', ['email' => $customer->email]);
    }

    public function test_customer_password_reset_token_expires_and_cannot_be_reused(): void
    {
        $customer = Customer::create(['name' => 'Customer QA', 'email' => 'reset@example.test', 'password' => 'Password123!', 'is_active' => true, 'email_verified_at' => now()]);
        $token = Password::broker('customers')->createToken($customer);

        $this->post(route('customer.password.update'), [
            'token' => $token, 'email' => $customer->email,
            'password' => 'ResetPassword123!', 'password_confirmation' => 'ResetPassword123!',
        ])->assertRedirect(route('customer.login'));
        $this->assertTrue(Hash::check('ResetPassword123!', $customer->fresh()->password));

        $this->post(route('customer.password.update'), [
            'token' => $token, 'email' => $customer->email,
            'password' => 'ReusePassword123!', 'password_confirmation' => 'ReusePassword123!',
        ])->assertSessionHasErrors('email');

        $expired = Password::broker('customers')->createToken($customer->fresh());
        $this->travel(61)->minutes();
        $this->post(route('customer.password.update'), [
            'token' => $expired, 'email' => $customer->email,
            'password' => 'ExpiredPassword123!', 'password_confirmation' => 'ExpiredPassword123!',
        ])->assertSessionHasErrors('email');
    }

    public function test_customer_login_rejects_inactive_customer(): void
    {
        $customer = Customer::create(['name' => 'Inactive', 'email' => 'customer@example.test', 'password' => 'Password123!', 'is_active' => false]);
        $this->post(route('customer.login.submit'), ['email' => $customer->email, 'password' => 'Password123!'])
            ->assertSessionHasErrors('email');
    }

    public function test_admin_user_cannot_login_via_customer_login(): void
    {
        $admin = User::create(['name' => 'Admin QA', 'email' => 'admin@example.test', 'password' => 'Password123!', 'role' => User::ROLE_ADMIN, 'is_active' => true]);
        $this->post(route('customer.login.submit'), ['email' => $admin->email, 'password' => 'Password123!'])
            ->assertSessionHasErrors('email');
    }

    public function test_customer_profile_displays_customer_name_and_related_orders(): void
    {
        $customer = Customer::create(['name' => 'Customer QA', 'email' => 'customer@example.test', 'password' => 'Password123!', 'is_active' => true, 'email_verified_at' => now()]);
        Order::create(['customer_id' => $customer->id, 'order_number' => 'CUS-001', 'access_token' => str_repeat('c', 64), 'recipient_name' => 'QA', 'recipient_phone' => '0800', 'address' => 'QA', 'province' => 'QA', 'city' => 'QA', 'district' => 'QA', 'subtotal' => 100, 'grand_total' => 100, 'payment_status' => 'pending', 'order_status' => 'pending_payment', 'placed_at' => now()]);
        $response = $this->actingAs($customer, 'customer')->get(route('customer.profile'))->assertOk();
        $response->assertSee('Customer QA')
            ->assertSee('CUS-001')
            ->assertSee('Profil saya')
            ->assertSee('Pesanan saya')
            ->assertSee('Alamat tersimpan')
            ->assertSee('Member Planet Shoes')
            ->assertSee('Detail hadiah member')
            ->assertSee('Pengaduan saya')
            ->assertSee('Pengaturan akun')
            ->assertSee('Keluar akun')
            ->assertSee(route('customer.profile.update'), false)
            ->assertSee(route('customer.password.change'), false)
            ->assertSee(route('customer.logout'), false);
    }

    public function test_invalid_password_change_opens_settings_section(): void
    {
        $customer = Customer::create(['name' => 'Customer QA', 'email' => 'pw@example.test', 'password' => 'Password123!', 'is_active' => true, 'email_verified_at' => now()]);
        $this->actingAs($customer, 'customer')
            ->from(route('customer.profile'))
            ->put(route('customer.password.change'), [
                'current_password' => 'WrongPassword!',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])
            ->assertRedirect(route('customer.profile'))
            ->assertSessionHasErrors('current_password');

        $this->actingAs($customer, 'customer')
            ->get(route('customer.profile'))
            ->assertOk()
            ->assertSee('data-initial-section="pengaturan"', false);
    }
}
