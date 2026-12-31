<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    protected $fillable = [
        'customer_id',
        'branch_id',
        'order_number',
        'branch_code',
        'access_token',
        'recipient_name',
        'recipient_phone',
        'address',
        'province',
        'city',
        'district',
        'village',
        'postal_code',
        'notes',
        'subtotal',
        'discount_total',
        'shipping_cost',
        'grand_total',
        'order_status',
        'payment_status',
        'promotion_id',
        'promotion_code',
        'shipping_provider',
        'shipping_service',
        'shipping_rate_snapshot',
        'placed_at',
        'payment_deadline_at',
        'expired_at',
        'stock_committed_at',
        'policy_version',
        'policy_accepted_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'shipping_cost' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'shipping_rate_snapshot' => 'array',
            'order_status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'placed_at' => 'datetime',
            'payment_deadline_at' => 'datetime',
            'expired_at' => 'datetime',
            'stock_committed_at' => 'datetime',
            'policy_accepted_at' => 'datetime',
        ];
    }

    public function stockReservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    public function isPaymentDeadlinePassed(): bool
    {
        return $this->payment_deadline_at !== null && $this->payment_deadline_at->isPast();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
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

        $query->where('orders.branch_id', $branch instanceof Branch ? $branch->id : $branch);
    }

    /**
     * Human label for the originating branch, used in emails and order views.
     */
    public function branchName(): string
    {
        return $this->branch?->name ?? 'Planet Shoes';
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->latest();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function shipment(): HasOne
    {
        return $this->hasOne(Shipment::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function usages(): HasMany
    {
        return $this->hasMany(PromotionUsage::class);
    }

    public function getRouteKeyName(): string
    {
        return 'access_token';
    }

    public function isPaid(): bool
    {
        return $this->payment_status === PaymentStatus::Paid;
    }
}
