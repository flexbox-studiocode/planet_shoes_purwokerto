<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentNotification extends Model
{
    protected $fillable = [
        'payment_id',
        'provider_event_id',
        'provider_reference',
        'event_type',
        'payload_redacted',
        'signature_valid',
        'processed_at',
        'processing_status',
    ];

    protected function casts(): array
    {
        return ['payload_redacted' => 'array', 'signature_valid' => 'boolean', 'processed_at' => 'datetime'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
