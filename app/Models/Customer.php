<?php

namespace App\Models;

use App\Services\Mail\BrevoMailService;
use App\Support\EmailUrl;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Storefront customer account. Separate table from admin users so a customer
 * token can never satisfy the `admin` middleware / canManage() rules.
 */
class Customer extends Authenticatable
{
    use HasFactory;
    use Notifiable;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'birth_date',
        'password',
        'is_active',
        'email_verified_at',
        'policy_version',
        'policy_accepted_at',
        'membership_status',
        'membership_starts_at',
        'membership_ends_at',
        'membership_points',
    ];

    protected $hidden = ['password', 'remember_token'];

    /**
     * Emails are always stored trimmed and lowercased so uniqueness checks
     * stay reliable regardless of how the value arrived.
     */
    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = $value === null ? null : mb_strtolower(trim($value));
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'birth_date' => 'date',
            'policy_accepted_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'membership_starts_at' => 'datetime',
            'membership_ends_at' => 'datetime',
            'membership_points' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Reset password dikirim lewat BrevoMailService (satu pintu semua email
     * transaksional) memakai token dari broker password Laravel.
     */
    public function sendPasswordResetNotification($token): void
    {
        app(BrevoMailService::class)->queue(
            'reset-password',
            [
                'name' => $this->name,
                'url' => EmailUrl::route('customer.password.reset', [
                    'token' => $token,
                    'email' => $this->getEmailForPasswordReset(),
                ]),
            ],
            $this->getEmailForPasswordReset(),
            'Reset Kata Sandi Akun Planet Shoes',
            $this->name,
            true, // securitySensitive: hindari click tracking di Brevo
        );
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function addresses()
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function emailVerification()
    {
        return $this->hasOne(CustomerEmailVerification::class);
    }

    public function deletionRequests()
    {
        return $this->hasMany(CustomerDeletionRequest::class);
    }

    /**
     * Accounts created before the OTP flow have NULL email_verified_at.
     * Unverified accounts cannot access protected customer features.
     */
    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null;
    }

    public function isMember(): bool
    {
        if ($this->membership_status !== 'active') {
            return false;
        }

        if ($this->membership_ends_at && $this->membership_ends_at->isPast()) {
            return false;
        }

        return true;
    }

    public function membershipStatusLabel(): string
    {
        return match ($this->membership_status) {
            'active' => 'Member aktif',
            'pending' => 'Menunggu persetujuan admin',
            'rejected' => 'Permohonan ditolak',
            'expired' => 'Masa berlaku habis',
            'suspended' => 'Membership dinonaktifkan',
            null => 'Bukan member',
            default => 'Bukan member',
        };
    }

    public function membershipRejectionReason(): ?string
    {
        if ($this->membership_status !== 'rejected') {
            return null;
        }

        return MembershipApplication::query()
            ->where('customer_id', $this->id)
            ->latest('submitted_at')
            ->value('rejection_reason');
    }

    public function membershipApplications()
    {
        return $this->hasMany(MembershipApplication::class);
    }

    public function membershipHistories()
    {
        return $this->hasMany(MembershipHistory::class);
    }

    public function customerNotifications()
    {
        return $this->hasMany(CustomerNotification::class);
    }
}
