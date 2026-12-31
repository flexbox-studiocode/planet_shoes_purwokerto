<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnItem extends Model
{
    protected $fillable = [
        'return_request_id',
        'order_item_id',
        'quantity',
        'replacement_variant_id',
        'replacement_reservation_id',
        'original_unit_price',
        'replacement_unit_price',
        'price_difference',
        'is_resellable',
        'restocked_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'original_unit_price' => 'decimal:2',
            'replacement_unit_price' => 'decimal:2',
            'price_difference' => 'decimal:2',
            'is_resellable' => 'boolean',
            'restocked_at' => 'datetime',
        ];
    }

    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function replacementVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'replacement_variant_id');
    }

    public function replacementReservation(): BelongsTo
    {
        return $this->belongsTo(StockReservation::class, 'replacement_reservation_id');
    }
}
