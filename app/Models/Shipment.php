<?php

namespace App\Models;

use App\Services\Shipping\InstantDeliveryProvider;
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

    public const INSTANT_PENDING = 'pending';

    public const INSTANT_PREPARING = 'preparing';

    public const INSTANT_COURIER_ASSIGNED = 'courier_assigned';

    public const INSTANT_PICKED_UP = 'picked_up';

    public const INSTANT_IN_TRANSIT = 'in_transit';

    public const INSTANT_DELIVERED = 'delivered';

    public const INSTANT_FAILED = 'failed';

    public const INSTANT_CANCELLED = 'cancelled';

    /** @var array<string, string> */
    public const INSTANT_STATUS_LABELS = [
        self::INSTANT_PENDING => 'Menunggu Diproses',
        self::INSTANT_PREPARING => 'Sedang Disiapkan',
        self::INSTANT_COURIER_ASSIGNED => 'Petugas Ditugaskan',
        self::INSTANT_PICKED_UP => 'Diambil Petugas',
        self::INSTANT_IN_TRANSIT => 'Dalam Pengantaran',
        self::INSTANT_DELIVERED => 'Terkirim',
        self::INSTANT_FAILED => 'Pengantaran Gagal',
        self::INSTANT_CANCELLED => 'Dibatalkan',
    ];

    protected $fillable = [
        'order_id',
        'branch_id',
        'origin_snapshot',
        'destination_snapshot',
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
        'actual_shipping_cost',
        'api_environment',
        'raw_response',
        'metadata',
        'tracking_link',
        'driver_name',
        'driver_phone',
        'driver_plate_number',
        'driver_photo_url',
        'assigned_courier_name',
        'assigned_courier_phone',
        'handover_proof_path',
        'handover_proof_mime',
        'handover_proof_original_name',
        'handover_at',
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
            'handover_at' => 'datetime',
            'estimated_delivery_at' => 'datetime',
            'delivered_at' => 'datetime',
            'tracking_synced_at' => 'datetime',
            'last_attempt_at' => 'datetime',
            'created_at_biteship' => 'datetime',
            'shipping_fee' => 'decimal:2',
            'actual_shipping_cost' => 'decimal:2',
            'raw_response' => 'array',
            'metadata' => 'array',
            'origin_snapshot' => 'array',
            'destination_snapshot' => 'array',
            'creation_attempts' => 'integer',
        ];
    }

    public function apiLogs(): HasMany
    {
        return $this->hasMany(ShipmentApiLog::class)->latest('id');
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

    /** Whether this shipment is an internal Instant Planet Shoes delivery. */
    public function isInstant(): bool
    {
        return $this->provider === 'planet-shoes-instant'
            || $this->service === InstantDeliveryProvider::SERVICE;
    }

    public function instantStatusLabel(): string
    {
        return self::INSTANT_STATUS_LABELS[$this->shipping_status ?? self::INSTANT_PENDING]
            ?? (string) ($this->shipping_status ?? 'Menunggu Diproses');
    }

    /** Whether a retry of the Biteship creation is possible. */
    public function canRetryCreation(): bool
    {
        return $this->creation_status === self::CREATION_FAILED
            || ($this->creation_status === self::CREATION_PENDING && blank($this->biteship_order_id));
    }
}
