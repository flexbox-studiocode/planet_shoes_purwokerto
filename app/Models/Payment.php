<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    protected $fillable = [
        'order_id',
        'branch_id',
        'provider',
        'method',
        'payment_method_id',
        'provider_reference',
        'amount',
        'currency',
        'status',
        'instructions',
        'method_snapshot',
        'metadata',
        'proof_path',
        'paid_at',
        'expires_at',
        'reminder_6h_sent_at',
        'reminder_10h_sent_at',
        'approved_by',
        'approved_at',
        'rejected_at',
        'rejection_reason',
        'late_payment_flag',
        'reconciled_by',
        'reconciled_at',
        'reconciliation_note',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => PaymentStatus::class,
            'method_snapshot' => 'array',
            'metadata' => 'array',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
            'reminder_6h_sent_at' => 'datetime',
            'reminder_10h_sent_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'late_payment_flag' => 'boolean',
            'reconciled_at' => 'datetime',
        ];
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function proofs(): HasMany
    {
        return $this->hasMany(PaymentProof::class)->latest('id');
    }

    public function reconciler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeForBranch(Builder $query, Branch|int|null $branch): void
    {
        if ($branch === null) {
            return;
        }

        $query->where('payments.branch_id', $branch instanceof Branch ? $branch->id : $branch);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(PaymentNotification::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
