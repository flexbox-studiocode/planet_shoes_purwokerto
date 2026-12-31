<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnInspection extends Model
{
    protected $fillable = [
        'return_request_id',
        'inspector_id',
        'item_condition',
        'packaging_condition',
        'is_resellable',
        'restock_approved',
        'decision',
        'notes',
        'inspected_at',
    ];

    protected function casts(): array
    {
        return [
            'is_resellable' => 'boolean',
            'restock_approved' => 'boolean',
            'inspected_at' => 'datetime',
        ];
    }

    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class);
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }
}
