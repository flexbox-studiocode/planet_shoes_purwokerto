<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Admin console user. Public customer registration is intentionally absent;
 * the storefront is guest checkout only.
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

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_ADMIN => 'Super Admin',
            self::ROLE_PRODUCT => 'Admin Produk',
            self::ROLE_ORDER => 'Admin Pesanan',
            self::ROLE_SERVICE => 'Admin Layanan',
            default => 'Staf',
        };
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
}
