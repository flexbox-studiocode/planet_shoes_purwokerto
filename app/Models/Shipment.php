<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shipment extends Model
{
    public const CREATION_PENDING = 'pending';

    public const CREATION_CREATED = 'created';

    public const CREATION_FAILED = 'failed';

    public const CREATION_MANUAL = 'manual';

    protected $fillable = [
        'order_id',
        'branch_id',
        'origin_snapshot',
        'provider',
        'service',
        'tracking_number',
        'shipped_at',
        'notes',
        'biteship_order_id',
        'tracking_id',
        'waybill_id',
        'courier_code',
        'courier_service_code',
        'courier_service_name',
        'courier_name',
        'shipping_status',
        'shipping_fee',
        'api_environment',
        'raw_response',
        'metadata',
        'tracking_link',
        'driver_name',
        'driver_phone',
        'driver_plate_number',
        'driver_photo_url',
        'estimated_delivery_at',
        'delivered_at',
        'tracking_synced_at',
        'creation_status',
        'creation_attempts',
        'creation_error',
        'last_attempt_at',
        'created_at_biteship',
    ];

    protected function casts(): array
    {
        return [
            'shipped_at' => 'datetime',
            'estimated_delivery_at' => 'datetime',
            'delivered_at' => 'datetime',
            'tracking_synced_at' => 'datetime',
            'last_attempt_at' => 'datetime',
            'created_at_biteship' => 'datetime',
            'shipping_fee' => 'decimal:2',
            'raw_response' => 'array',
            'metadata' => 'array',
            'origin_snapshot' => 'array',
            'creation_attempts' => 'integer',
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

    public function scopeForBranch(Builder $query, Branch|int|null $branch): void
    {
        if ($branch === null) {
            return;
        }

        $query->where('shipments.branch_id', $branch instanceof Branch ? $branch->id : $branch);
    }

    public function trackingHistories(): HasMany
    {
        return $this->hasMany(ShipmentTrackingHistory::class)->orderBy('occurred_at');
    }

    /** Whether this shipment was created through the Biteship API. */
    public function isBiteship(): bool
    {
        return $this->provider === 'biteship' && filled($this->biteship_order_id);
    }

    /** Whether a retry of the Biteship creation is possible. */
    public function canRetryCreation(): bool
    {
        return $this->creation_status === self::CREATION_FAILED
            || ($this->creation_status === self::CREATION_PENDING && blank($this->biteship_order_id));
    }
}
