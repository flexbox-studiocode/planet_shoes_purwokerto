<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MemberBenefitProgram extends Model
{
    public const TYPE_DISCOUNT_PERCENT = 'discount_percent';

    public const TYPE_DISCOUNT_FIXED = 'discount_fixed';

    public const TYPE_GIFT = 'gift';

    protected $fillable = [
        'name',
        'type',
        'value',
        'max_discount',
        'minimum_purchase',
        'starts_at',
        'ends_at',
        'usage_limit',
        'per_member_limit',
        'gift_product_variant_id',
        'gift_quantity',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'minimum_purchase' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function claims(): HasMany
    {
        return $this->hasMany(MemberBenefitClaim::class);
    }

    public function scopeActive(Builder $query): void
    {
        $now = now();
        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now));
    }

    public function isExhausted(): bool
    {
        return $this->usage_limit !== null && $this->usage_limit <= 0;
    }
}
