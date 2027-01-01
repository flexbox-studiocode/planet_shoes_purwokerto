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

    /** @var array<string, string> */
    public const EXTERNAL_STATUS_LABELS = [
        'pending' => 'Menunggu Diproses',
        'pending_pickup' => 'Menunggu Penjemputan',
        'confirmed' => 'Dikonfirmasi',
        'allocated' => 'Kurir Ditugaskan',
        'picking_up' => 'Sedang Dijemput',
        'picked' => 'Paket Dijemput',
        'on_process' => 'Sedang Diproses',
        'dropping_off' => 'Dalam Pengiriman',
        'shipping' => 'Dalam Pengiriman',
        'in_transit' => 'Dalam Perjalanan',
        'out_for_delivery' => 'Sedang Diantar',
        'delivered' => 'Terkirim',
        'failed' => 'Pengiriman Gagal',
        'rejected' => 'Ditolak Kurir',
        'returned' => 'Dikembalikan',
        'cancelled' => 'Dibatalkan',
        'canceled' => 'Dibatalkan',
    ];

    /** @var array<string, string> */
    public const STATUS_GROUPS = [
        'waiting' => 'Menunggu',
        'processing' => 'Diproses',
        'shipping' => 'Dalam Pengiriman',
        'success' => 'Terkirim',
        'failed' => 'Gagal',
        'cancelled' => 'Dibatalkan',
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

    /**
     * Human-readable status text for either provider. Instant and external
     * (Biteship/carrier) status vocabularies stay separate.
     */
    public function statusLabel(): string
    {
        if ($this->isInstant()) {
            return $this->instantStatusLabel();
        }

        $raw = $this->rawStatus();

        return self::EXTERNAL_STATUS_LABELS[$raw] ?? $raw;
    }

    public function rawStatus(): string
    {
        if ($this->isInstant()) {
            return (string) ($this->shipping_status ?: self::INSTANT_PENDING);
        }

        if ($this->creation_status === self::CREATION_FAILED && blank($this->shipping_status)) {
            return 'failed';
        }

        return (string) ($this->shipping_status ?: ($this->creation_status ?: 'pending'));
    }

    /**
     * Semantic status group shared by badges, stats and filters:
     * waiting | processing | shipping | success | failed | cancelled.
     */
    public function statusGroup(): string
    {
        if ($this->isInstant()) {
            return match ($this->shipping_status ?: self::INSTANT_PENDING) {
                self::INSTANT_PREPARING, self::INSTANT_COURIER_ASSIGNED => 'processing',
                self::INSTANT_PICKED_UP, self::INSTANT_IN_TRANSIT => 'shipping',
                self::INSTANT_DELIVERED => 'success',
                self::INSTANT_FAILED => 'failed',
                self::INSTANT_CANCELLED => 'cancelled',
                default => 'waiting',
            };
        }

        if ($this->creation_status === self::CREATION_FAILED) {
            return 'failed';
        }

        $raw = strtolower($this->rawStatus());

        return match ($raw) {
            'failed', 'rejected', 'returned' => 'failed',
            'cancelled', 'canceled' => 'cancelled',
            'delivered' => 'success',
            'picked', 'dropping_off', 'shipping', 'in_transit', 'out_for_delivery', 'on_process' => 'shipping',
            'allocated', 'picking_up', 'confirmed' => 'processing',
            default => 'waiting',
        };
    }

    public function statusGroupLabel(): string
    {
        return self::STATUS_GROUPS[$this->statusGroup()] ?? $this->statusGroup();
    }

    /**
     * Scope shipments to one semantic status group, keeping Instant and
     * external status vocabularies distinct.
     */
    public function scopeInStatusGroup(Builder $query, string $group): Builder
    {
        $instant = function (Builder $q): void {
            $q->where(function (Builder $inner) {
                $inner->where('provider', 'planet-shoes-instant')
                    ->orWhere('service', InstantDeliveryProvider::SERVICE);
            });
        };
        $external = function (Builder $q): void {
            $q->where(function (Builder $inner) {
                $inner->where('provider', '!=', 'planet-shoes-instant')
                    ->where(fn (Builder $s) => $s->whereNull('service')->orWhere('service', '!=', InstantDeliveryProvider::SERVICE));
            });
        };

        return match ($group) {
            'waiting' => $query->where(function (Builder $q) use ($instant, $external) {
                $q->where(function (Builder $inner) use ($instant) {
                    $instant($inner);
                    $inner->where('creation_status', '!=', self::CREATION_FAILED)
                        ->where(fn (Builder $s) => $s->whereNull('shipping_status')->orWhere('shipping_status', self::INSTANT_PENDING));
                })->orWhere(function (Builder $inner) use ($external) {
                    $external($inner);
                    $inner->where('creation_status', '!=', self::CREATION_FAILED)
                        ->where(fn (Builder $s) => $s->whereNull('shipping_status')->orWhereIn('shipping_status', ['pending', 'pending_pickup']));
                });
            }),
            'processing' => $query->where(function (Builder $q) use ($instant, $external) {
                $q->where(function (Builder $inner) use ($instant) {
                    $instant($inner);
                    $inner->whereIn('shipping_status', [self::INSTANT_PREPARING, self::INSTANT_COURIER_ASSIGNED]);
                })->orWhere(function (Builder $inner) use ($external) {
                    $external($inner);
                    $inner->where('creation_status', '!=', self::CREATION_FAILED)
                        ->whereIn('shipping_status', ['confirmed', 'allocated', 'picking_up']);
                });
            }),
            'shipping' => $query->where(function (Builder $q) use ($instant, $external) {
                $q->where(function (Builder $inner) use ($instant) {
                    $instant($inner);
                    $inner->whereIn('shipping_status', [self::INSTANT_PICKED_UP, self::INSTANT_IN_TRANSIT]);
                })->orWhere(function (Builder $inner) use ($external) {
                    $external($inner);
                    $inner->where('creation_status', '!=', self::CREATION_FAILED)
                        ->whereIn('shipping_status', ['picked', 'dropping_off', 'shipping', 'in_transit', 'out_for_delivery', 'on_process']);
                });
            }),
            'success' => $query->where(function (Builder $q) use ($instant, $external) {
                $q->where(function (Builder $inner) use ($instant) {
                    $instant($inner);
                    $inner->where('shipping_status', self::INSTANT_DELIVERED);
                })->orWhere(function (Builder $inner) use ($external) {
                    $external($inner);
                    $inner->where('shipping_status', 'delivered');
                });
            }),
            'failed' => $query->where(function (Builder $q) {
                $q->where('creation_status', self::CREATION_FAILED)
                    ->orWhereIn('shipping_status', ['failed', 'rejected', 'returned']);
            }),
            'cancelled' => $query->whereIn('shipping_status', [self::INSTANT_CANCELLED, 'cancelled', 'canceled']),
            default => $query,
        };
    }

    /** Whether a retry of the Biteship creation is possible. */
    public function canRetryCreation(): bool
    {
        return $this->creation_status === self::CREATION_FAILED
            || ($this->creation_status === self::CREATION_PENDING && blank($this->biteship_order_id));
    }
}
