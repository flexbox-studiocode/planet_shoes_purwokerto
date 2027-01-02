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
     * Branch Admin: admin role strictly pinned to one physical branch.
     */
    public function isBranchAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN && $this->branch_id !== null;
    }

    public function isPurwokertoAdmin(): bool
    {
        return $this->branch_id !== null && $this->branch?->slug === Branch::PURWOKERTO;
    }

    public function isPurbalinggaAdmin(): bool
    {
        return $this->branch_id !== null && $this->branch?->slug === Branch::PURBALINGGA;
    }

    /**
     * Fixed identity badge displayed in the admin header. Never driven by a
     * browser dropdown or query string.
     */
    public function identityBadge(): string
    {
        if ($this->isSuperAdmin()) {
            return 'SUPER ADMIN';
        }

        if ($this->isPurwokertoAdmin()) {
            return match ($this->role) {
                self::ROLE_ADMIN => 'ADMIN PURWOKERTO',
                self::ROLE_PRODUCT => 'ADMIN PRODUK PURWOKERTO',
                self::ROLE_ORDER => 'ADMIN PESANAN PURWOKERTO',
                self::ROLE_SERVICE => 'ADMIN LAYANAN PURWOKERTO',
                default => 'STAF PURWOKERTO',
            };
        }

        if ($this->isPurbalinggaAdmin()) {
            return match ($this->role) {
                self::ROLE_ADMIN => 'ADMIN PURBALINGGA',
                self::ROLE_PRODUCT => 'ADMIN PRODUK PURBALINGGA',
                self::ROLE_ORDER => 'ADMIN PESANAN PURBALINGGA',
                self::ROLE_SERVICE => 'ADMIN LAYANAN PURBALINGGA',
                default => 'STAF PURBALINGGA',
            };
        }

        $branchName = $this->branch?->name;

        return $branchName
            ? mb_strtoupper('ADMIN '.$branchName)
            : mb_strtoupper($this->roleLabel());
    }

    public function identityBadgeTone(): string
    {
        if ($this->isSuperAdmin()) {
            return 'super';
        }

        if ($this->isPurwokertoAdmin()) {
            return 'pur';
        }

        if ($this->isPurbalinggaAdmin()) {
            return 'pbg';
        }

        return 'default';
    }

    public function identityBranchSummary(): string
    {
        if ($this->isSuperAdmin()) {
            return 'Semua Cabang (Purwokerto & Purbalingga)';
        }

        if ($this->branch) {
            return $this->branch->name.' ('.$this->branch->code().')';
        }

        return 'Planet Shoes';
    }

    /**
     * True when this user may operate on the given branch. Super Admins can
     * touch every branch; branch users only their own assigned branch.
     */
    public function belongsToBranch(Branch|int|null $branch): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($this->branch_id === null) {
            return false;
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

        if ($this->role === self::ROLE_ADMIN && $this->isPurwokertoAdmin()) {
            return 'Admin Purwokerto';
        }

        if ($this->role === self::ROLE_ADMIN && $this->isPurbalinggaAdmin()) {
            return 'Admin Purbalingga';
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
        if (! $this->is_active) {
            return false;
        }

        // Global system administration belongs exclusively to Super Admin.
        if (in_array($ability, ['manage-branches', 'manage-settings', 'manage-ai', 'view-logs', 'delete-backups'], true)) {
            return $this->isSuperAdmin();
        }

        // Backup & Restore permissions: Super Admin has full access; Branch Admins
        // are strictly limited to their own branch scope inside backup services.
        if (in_array($ability, ['view-backups', 'export-backups', 'import-backups', 'download-backups', 'restore-backups'], true)) {
            return $this->role === self::ROLE_ADMIN && ($this->isSuperAdmin() || $this->branch_id !== null);
        }

        // Instant Planet Shoes is strictly Purwokerto-only; Purbalingga admins
        // must never view or manage Instant delivery settings or orders.
        if (in_array($ability, ['view-instant-delivery', 'manage-instant-delivery'], true)) {
            if ($this->isSuperAdmin()) {
                return true;
            }

            if ($this->isPurbalinggaAdmin()) {
                return false;
            }

            if ($this->isPurwokertoAdmin()) {
                return in_array($this->role, [self::ROLE_ADMIN, self::ROLE_ORDER], true);
            }

            return false;
        }

        $permissions = match ($this->role) {
            self::ROLE_ADMIN => [
                'dashboard',
                'view-catalog', 'manage-catalog',
                'view-inventory', 'manage-inventory',
                'view-orders', 'manage-orders',
                'view-payments', 'manage-payments',
                'manage-promotions', 'manage-reviews',
                'manage-content',
                'view-reports', 'view-order-reports',
                'view-customers', 'manage-support',
                'view-order-logs', 'manage-members',
            ],
            self::ROLE_PRODUCT => ['dashboard', 'view-catalog', 'manage-catalog', 'view-inventory', 'manage-inventory'],
            self::ROLE_ORDER => ['dashboard', 'view-catalog', 'view-inventory', 'view-orders', 'manage-orders', 'view-payments', 'view-order-reports', 'view-order-logs', 'view-customers'],
            self::ROLE_SERVICE => ['dashboard', 'manage-support', 'manage-reviews'],
            default => [],
        };

        return in_array($ability, $permissions, true);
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
