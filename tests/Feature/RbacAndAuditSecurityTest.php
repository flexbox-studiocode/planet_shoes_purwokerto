<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\User;
use App\Services\Audit\SystemActivityLogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RbacAndAuditSecurityTest extends TestCase
{
    use RefreshDatabase;

    private Branch $pur;

    private Branch $pbg;

    private User $superAdmin;

    private User $purAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pur = Branch::query()->firstOrCreate(
            ['slug' => Branch::PURWOKERTO],
            ['code' => 'PUR', 'name' => 'Planet Shoes Purwokerto', 'address' => 'Purwokerto', 'is_active' => true],
        );
        $this->pbg = Branch::query()->firstOrCreate(
            ['slug' => Branch::PURBALINGGA],
            ['code' => 'PBG', 'name' => 'Planet Shoes Purbalingga', 'address' => 'Purbalingga', 'is_active' => true],
        );

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'sec-super@example.test',
            'password' => 'StrongPass123!',
            'role' => User::ROLE_ADMIN,
            'branch_id' => null,
            'is_active' => true,
        ]);

        $this->purAdmin = User::create([
            'name' => 'Admin PUR',
            'email' => 'sec-pur@example.test',
            'password' => 'StrongPass123!',
            'role' => User::ROLE_ADMIN,
            'branch_id' => $this->pur->id,
            'is_active' => true,
        ]);
    }

    public function test_admin_login_and_logout_are_recorded_in_audit_logs(): void
    {
        $this->post(route('admin.login.submit'), [
            'email' => 'sec-super@example.test',
            'password' => 'StrongPass123!',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.login',
            'actor_id' => $this->superAdmin->id,
        ]);

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.logout',
            'actor_id' => $this->superAdmin->id,
        ]);
    }

    public function test_super_admin_can_create_and_update_branch_admin_while_branch_admin_cannot(): void
    {
        $this->actingAs($this->purAdmin, 'web')
            ->post(route('admin.settings.roles.store'), [
                'name' => 'Escalated',
                'email' => 'esc@example.test',
                'password' => 'StrongPass123!',
                'role' => User::ROLE_ADMIN,
                'branch_id' => null,
            ])
            ->assertForbidden();

        $this->actingAs($this->superAdmin, 'web')
            ->post(route('admin.settings.roles.store'), [
                'name' => 'Staff PBG',
                'email' => 'staff-pbg@example.test',
                'password' => 'StrongPass123!',
                'role' => User::ROLE_ORDER,
                'branch_id' => $this->pbg->id,
            ])
            ->assertRedirect();

        $created = User::query()->where('email', 'staff-pbg@example.test')->firstOrFail();
        $this->assertSame($this->pbg->id, $created->branch_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.role_created', 'auditable_id' => $created->id]);

        // Super admin cannot accidentally deactivate themselves.
        $this->actingAs($this->superAdmin, 'web')
            ->put(route('admin.settings.roles.update', $this->superAdmin), [
                'role' => User::ROLE_ADMIN,
                'branch_id' => null,
                // is_active omitted -> false
            ])
            ->assertSessionHasErrors('is_active');

        $this->assertTrue($this->superAdmin->fresh()->is_active);

        // Super admin can deactivate another admin.
        $this->actingAs($this->superAdmin, 'web')
            ->put(route('admin.settings.roles.update', $created), [
                'role' => User::ROLE_ORDER,
                'branch_id' => $this->pbg->id,
            ])
            ->assertRedirect();

        $this->assertFalse($created->fresh()->is_active);
        $this->assertGreaterThanOrEqual(1, AuditLog::query()->where('action', 'admin.role_updated')->count());
    }

    public function test_system_activity_log_is_redacted_and_append_only(): void
    {
        $log = app(SystemActivityLogService::class)->record(
            severity: 'warning',
            component: 'backup',
            event: 'backup.failed',
            message: 'Export gagal',
            result: 'failed',
            executionId: 'PS-BKP-TEST',
            context: ['api_key' => 'secret-value', 'filename' => 'backup.zip'],
        );

        $this->assertSame('[redacted]', $log->context['api_key']);
        $this->assertSame('backup.zip', $log->context['filename']);

        $this->expectException(\LogicException::class);
        $log->update(['message' => 'diubah']);
    }

    public function test_dashboard_and_reports_render_with_new_metrics_for_all_roles(): void
    {
        $this->actingAs($this->superAdmin, 'web')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Pembayaran menunggu verifikasi')
            ->assertSee('Tiket pengaduan terbuka')
            ->assertSee('Pengajuan retur / penukaran aktif');

        $this->actingAs($this->superAdmin, 'web')
            ->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Ringkasan pembayaran');

        $this->actingAs($this->purAdmin, 'web')
            ->get(route('admin.dashboard'))
            ->assertOk();

        $this->actingAs($this->purAdmin, 'web')
            ->get(route('admin.reports.index'))
            ->assertOk();
    }
}
