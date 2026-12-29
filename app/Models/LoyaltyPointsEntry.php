<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoyaltyPointsEntry extends Model
{
    public const TYPE_EARN = 'earn';

    public const TYPE_EARN_REVERSAL = 'earn_reversal';

    public const TYPE_REDEEM = 'redeem';

    public const TYPE_REDEEM_REFUND = 'redeem_refund';

    public const TYPE_ADJUST = 'adjust';

    public const TYPE_EXPIRE = 'expire';

    protected $table = 'loyalty_points_entries';

    protected $fillable = [
        'customer_id',
        'order_id',
        'type',
        'points',
        'balance_after',
        'value_cents',
        'note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'balance_after' => 'integer',
            'value_cents' => 'integer',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            self::TYPE_EARN => 'Poin didapat',
            self::TYPE_EARN_REVERSAL => 'Poin dibatalkan',
            self::TYPE_REDEEM => 'Poin dipakai',
            self::TYPE_REDEEM_REFUND => 'Poin dikembalikan',
            self::TYPE_ADJUST => 'Penyesuaian admin',
            self::TYPE_EXPIRE => 'Poin kedaluwarsa',
            default => $this->type,
        };
    }
}
