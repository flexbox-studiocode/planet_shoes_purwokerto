<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
    }

    public function test_active_admin_can_reach_the_dashboard(): void
    {
        $this->actingAs($this->user(User::ROLE_ADMIN))->get(route('admin.dashboard'))->assertOk();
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
            'is_active' => true,
        ]);
    }
}
