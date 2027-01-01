<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerNotification extends Model
{
    public const TYPE_POINTS_EARNED = 'points_earned';

    public const TYPE_POINTS_REVERSED = 'points_reversed';

    public const TYPE_MEMBERSHIP_APPROVED = 'membership_approved';

    public const TYPE_MEMBERSHIP_REJECTED = 'membership_rejected';

    public const TYPE_ORDER_STATUS = 'order_status';
    public const TYPE_PAYMENT_CONFIRMED = 'payment_confirmed';

    protected $table = 'customer_notifications';

    protected $fillable = [
        'customer_id',
        'order_id',
        'type',
        'title',
        'body',
        'action_url',
        'meta',
        'show_toast',
        'toast_shown_at',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'show_toast' => 'boolean',
            'toast_shown_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public function scopePendingToast(Builder $query): Builder
    {
        return $query->where('show_toast', true)->whereNull('toast_shown_at');
    }

    public function isUnread(): bool
    {
        return $this->read_at === null;
    }
}
