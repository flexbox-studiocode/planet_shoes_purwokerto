<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockReservation extends Model
{
    public const STATUS_RESERVED = 'reserved';

    public const STATUS_COMMITTED = 'committed';

    public const STATUS_RELEASED = 'released';

    public const STATUS_EXPIRED = 'expired';

    public const SOURCE_ORDER = 'order';

    public const SOURCE_EXCHANGE = 'exchange';

    protected $fillable = [
        'order_id',
        'branch_id',
        'product_variant_id',
        'quantity',
        'status',
        'source',
        'reference_type',
        'reference_id',
        'expires_at',
        'committed_at',
        'released_at',
        'release_reason',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'expires_at' => 'datetime',
            'committed_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', self::STATUS_RESERVED);
    }

    public function scopeForBranch(Builder $query, Branch|int|null $branch): void
    {
        if ($branch === null) {
            return;
        }

        $query->where('stock_reservations.branch_id', $branch instanceof Branch ? $branch->id : $branch);
    }
}
