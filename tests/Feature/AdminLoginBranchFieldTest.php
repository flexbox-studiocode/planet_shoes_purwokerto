<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Services\Branch\BranchScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression coverage for the admin login 500: the `branch` form field
 * (a UI selector holding a branch slug) must never reach Auth::attempt(),
 * where Eloquent would turn it into `WHERE branch is null` against the
 * non-existent users.branch column (SQLSTATE 42S22).
 *
 * Also covers branch identity rules from the recovery spec:
 * - Super Admin: role admin + branch_id NULL → any branch accepted.
 * - Branch admin PUR / PBG: pinned to their own branch.
 * - Mismatched branch selection is rejected with a clear message.
 */
class AdminLoginBranchFieldTest extends TestCase
{
    use RefreshDatabase;

    private Branch $purwokerto;

    private Branch $purbalingga;

    protected function setUp(): void
    {
        parent::setUp();

        $this->purwokerto = Branch::create([
            'name' => 'Planet Shoes Purwokerto', 'slug' => 'purwokerto', 'code' => 'PUR',
            'is_active' => true,
        ]);
        $this->purbalingga = Branch::create([
            'name' => 'Planet Shoes Purbalingga', 'slug' => 'purbalingga', 'code' => 'PBG',
            'is_active' => true,
        ]);
    }

    public function test_login_with_branch_selector_does_not_query_branch_column(): void
    {
        $admin = $this->superAdmin();

        // This exact payload produced `Unknown column 'branch' in 'where clause'`
        // before the fix: Auth::attempt() received the branch slug as a credential.
        $this->from(route('admin.login'))->post(route('admin.login.submit'), [
            'email' => $admin->email,
            'password' => 'password',
            'branch' => 'purwokerto',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_login_with_empty_branch_value_does_not_query_branch_column(): void
    {
        $admin = $this->superAdmin();

        // The form submits `branch` even when empty; `branch is null` hit the
        // missing column pre-fix.
        $this->from(route('admin.login'))->post(route('admin.login.submit'), [
            'email' => $admin->email,
            'password' => 'password',
            'branch' => '',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_super_admin_can_choose_any_branch(): void
    {
        $admin = $this->superAdmin();

        foreach (['purwokerto', 'purbalingga'] as $slug) {
            $this->post(route('admin.login.submit'), [
                'email' => $admin->email,
                'password' => 'password',
                'branch' => $slug,
            ])->assertRedirect(route('admin.dashboard'));

            $this->assertAuthenticatedAs($admin);
            $this->post(route('admin.logout'));
            $this->assertGuest();
        }
    }

    public function test_branch_admin_can_login_to_own_branch_only(): void
    {
        $purAdmin = $this->branchAdmin($this->purwokerto);
        $pbgAdmin = $this->branchAdmin($this->purbalingga);

        // Admin PUR selects PUR → OK
        $this->from(route('admin.login'))->post(route('admin.login.submit'), [
            'email' => $purAdmin->email,
            'password' => 'password',
            'branch' => 'purwokerto',
        ])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($purAdmin);
        $this->post(route('admin.logout'));

        // Admin PBG selects PBG → OK
        $this->from(route('admin.login'))->post(route('admin.login.submit'), [
            'email' => $pbgAdmin->email,
            'password' => 'password',
            'branch' => 'purbalingga',
        ])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($pbgAdmin);
        $this->post(route('admin.logout'));
    }

    public function test_branch_admin_cannot_login_through_foreign_branch_selector(): void
    {
        $purAdmin = $this->branchAdmin($this->purwokerto);

        // Admin PUR selects PBG → rejected, logged out, clear message
        $this->from(route('admin.login'))->post(route('admin.login.submit'), [
            'email' => $purAdmin->email,
            'password' => 'password',
            'branch' => 'purbalingga',
        ])->assertRedirect(route('admin.login'))
            ->assertSessionHasErrors('branch');

        $this->assertGuest();
    }

    public function test_branch_admin_with_unknown_branch_slug_is_rejected(): void
    {
        $purAdmin = $this->branchAdmin($this->purwokerto);

        $this->from(route('admin.login'))->post(route('admin.login.submit'), [
            'email' => $purAdmin->email,
            'password' => 'password',
            'branch' => 'bandung',
        ])->assertRedirect(route('admin.login'))
            ->assertSessionHasErrors('branch');

        $this->assertGuest();
    }

    public function test_super_admin_branch_choice_sets_branch_context(): void
    {
        $admin = $this->superAdmin();

        $this->post(route('admin.login.submit'), [
            'email' => $admin->email,
            'password' => 'password',
            'branch' => 'purbalingga',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertSame(
            'purbalingga',
            session(BranchScope::ADMIN_SESSION_KEY),
            'Super Admin branch selection must set the admin branch context.'
        );
    }

    public function test_invalid_credentials_do_not_disclose_email_existence(): void
    {
        $real = $this->superAdmin();

        // Wrong password for a real account …
        $responseA = $this->from(route('admin.login'))->post(route('admin.login.submit'), [
            'email' => $real->email,
            'password' => 'wrong-password',
            'branch' => 'purwokerto',
        ]);

        // … and a non-existent email produce the same generic message.
        $responseB = $this->from(route('admin.login'))->post(route('admin.login.submit'), [
            'email' => 'tidak-ada@uji.test',
            'password' => 'wrong-password',
            'branch' => 'purwokerto',
        ]);

        $errorsA = session('errors')?->get('email');
        $errorsB = session('errors')?->get('email');

        $this->assertSame($errorsA, $errorsB, 'Login failure messages must not reveal whether an email is registered.');
        $this->assertGuest();
    }

    private function superAdmin(): User
    {
        return User::create([
            'name' => 'Super Admin',
            'email' => 'super@uji.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'branch_id' => null,
            'is_active' => true,
        ]);
    }

    private function branchAdmin(Branch $branch): User
    {
        return User::create([
            'name' => 'Admin '.$branch->code,
            'email' => strtolower('admin-'.$branch->code.'@uji.test'),
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
    }
}
