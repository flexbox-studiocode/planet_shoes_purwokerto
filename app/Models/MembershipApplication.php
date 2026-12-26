<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MembershipApplication extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'customer_id',
        'application_number',
        'applicant_name',
        'applicant_email',
        'applicant_phone',
        'full_name',
        'identity_number',
        'address',
        'note',
        'terms_accepted',
        'terms_version',
        'status',
        'submitted_at',
        'decided_at',
        'reviewed_by',
        'rejection_reason',
        'admin_note',
        'membership_starts_at',
        'membership_ends_at',
    ];

    protected function casts(): array
    {
        return [
            'terms_accepted' => 'boolean',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'membership_starts_at' => 'datetime',
            'membership_ends_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Menunggu persetujuan',
            self::STATUS_APPROVED => 'Disetujui',
            self::STATUS_REJECTED => 'Ditolak',
            default => ucfirst((string) $this->status),
        };
    }
}
