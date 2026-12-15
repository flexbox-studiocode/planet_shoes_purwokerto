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

    /**
     * Only a confirmed admin can manage the console. Staff accounts are kept
     * for future read-only roles and must not silently gain write access.
     */
    public function canManage(string $ability): bool
    {
        return $this->is_active && $this->isAdmin() && in_array($ability, [
            'manage-catalog',
            'manage-inventory',
            'manage-orders',
            'manage-payments',
            'manage-promotions',
            'manage-reviews',
            'manage-branches',
            'view-reports',
        ], true);
    }
}
