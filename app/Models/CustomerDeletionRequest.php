<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerDeletionRequest extends Model
{
    protected $fillable = [
        'customer_id',
        'original_email_hash',
        'original_name',
        'orders_retained_count',
        'retention_until',
        'purged_at',
    ];

    protected function casts(): array
    {
        return [
            'retention_until' => 'datetime',
            'purged_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
