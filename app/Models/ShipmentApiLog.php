<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentApiLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'shipment_id',
        'order_id',
        'branch_id',
        'provider',
        'action',
        'method',
        'endpoint',
        'http_status',
        'is_success',
        'duration_ms',
        'request_payload',
        'response_payload',
        'error_message',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'is_success' => 'boolean',
            'http_status' => 'integer',
            'duration_ms' => 'integer',
            'request_payload' => 'array',
            'response_payload' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function scopeForBranch(Builder $query, Branch|int|null $branch): void
    {
        if ($branch === null) {
            return;
        }

        $query->where('shipment_api_logs.branch_id', $branch instanceof Branch ? $branch->id : $branch);
    }
}
