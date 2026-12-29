<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Admin console user. Public customer registration is intentionally absent;
 * the storefront is guest checkout only.
 *
 * Multi-branch:
 *  - A user with role ROLE_ADMIN and branch_id = null is a Super Admin and
 *    can access every branch.
 *  - Any other user (or an admin with a branch_id) is constrained to their
 *    assigned branch by BranchScope / the admin middleware.
 */
class User extends Authenticatable
{
    use HasFactory;
    use Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_STAFF = 'staff';

    public const ROLE_PRODUCT = 'admin_produk';

    public const ROLE_ORDER = 'admin_pesanan';

    public const ROLE_SERVICE = 'admin_layanan';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'branch_id',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /**
     * Super Admin: admin role not pinned to a branch → all branches.
     */
    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN && $this->branch_id === null;
    }

    /**
     * True when this user may operate on the given branch. Super Admins can
     * touch every branch; branch users only their own assigned branch.
     */
    public function belongsToBranch(Branch|int|null $branch): bool
    {
        // Super Admin, or a legacy admin with no branch assignment, is
        // unrestricted (pre-multi-branch behaviour). Branch-assigned users are
        // pinned to their branch and may never touch another branch's data.
        if ($this->isSuperAdmin() || $this->branch_id === null) {
            return true;
        }

        if ($branch === null) {
            return false;
        }

        $branchId = $branch instanceof Branch ? $branch->id : $branch;

        return (int) $this->branch_id === (int) $branchId;
    }

    /**
     * The branch id that scopes this user's data. null means all branches.
     */
    public function branchScopeId(): ?int
    {
        if ($this->isSuperAdmin()) {
            return null;
        }

        return $this->branch_id !== null ? (int) $this->branch_id : null;
    }

    public function roleLabel(): string
    {
        if ($this->isSuperAdmin()) {
            return 'Super Admin';
        }

        $branch = $this->branch?->name;

        $base = match ($this->role) {
            self::ROLE_ADMIN => 'Admin Cabang',
            self::ROLE_PRODUCT => 'Admin Produk',
            self::ROLE_ORDER => 'Admin Pesanan',
            self::ROLE_SERVICE => 'Admin Layanan',
            default => 'Staf',
        };

        return $branch ? $base.' — '.$branch : $base;
    }

    public function canManage(string $ability): bool
    {
        $permissions = match ($this->role) {
            self::ROLE_ADMIN => ['dashboard', 'view-catalog', 'manage-catalog', 'view-inventory', 'manage-inventory', 'view-orders', 'manage-orders', 'view-payments', 'manage-payments', 'manage-promotions', 'manage-reviews', 'manage-branches', 'manage-content', 'view-reports', 'view-order-reports', 'view-customers', 'manage-support', 'manage-settings', 'manage-ai', 'view-logs', 'view-order-logs', 'manage-members'],
            self::ROLE_PRODUCT => ['dashboard', 'view-catalog', 'manage-catalog', 'view-inventory', 'manage-inventory'],
            self::ROLE_ORDER => ['dashboard', 'view-catalog', 'view-inventory', 'view-orders', 'manage-orders', 'view-payments', 'view-order-reports', 'view-order-logs', 'view-customers'],
            self::ROLE_SERVICE => ['dashboard', 'manage-support', 'manage-reviews'],
            default => [],
        };

        return $this->is_active && in_array($ability, $permissions, true);
    }

    /**
     * Everything that is inherently global only belongs to Super Admin even
     * though a branch admin has the CRUD permission: settings, roles,
     * integrations, AI config, branch management.
     */
    public function canManageBranchScoped(string $ability, Branch|int|null $branch): bool
    {
        return $this->canManage($ability) && $this->belongsToBranch($branch);
    }
}
