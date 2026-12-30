<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberBenefitClaim extends Model
{
    public const STATUS_GRANTED = 'granted';

    public const STATUS_USED = 'used';

    public const STATUS_DELIVERED = 'delivered';

    protected $fillable = [
        'member_benefit_program_id',
        'customer_id',
        'order_id',
        'status',
        'quantity',
        'discount_amount',
        'granted_by',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'discount_amount' => 'decimal:2',
        ];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(MemberBenefitProgram::class, 'member_benefit_program_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
