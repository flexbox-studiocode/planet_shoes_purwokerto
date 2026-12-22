<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShippingWebhookEvent extends Model
{
    public const STATUS_RECEIVED = 'received';

    public const STATUS_PROCESSED = 'processed';

    public const STATUS_DUPLICATE = 'duplicate';

    public const STATUS_UNMATCHED = 'unmatched';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'provider',
        'delivery_id',
        'event_type',
        'biteship_order_id',
        'courier_tracking_id',
        'courier_waybill_id',
        'status',
        'payload',
        'signature_valid',
        'processing_status',
        'processing_error',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'signature_valid' => 'boolean',
            'processed_at' => 'datetime',
        ];
    }
}
