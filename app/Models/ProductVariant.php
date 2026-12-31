<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ProductVariant extends Model
{
    protected $appends = ['color_hex'];

    public const COLORS = [
        'Hitam' => '#171717', 'Putih' => '#ffffff', 'Abu-abu' => '#9c9c9c',
        'Merah' => '#d52027', 'Biru' => '#1769c2', 'Navy' => '#172753',
        'Hijau' => '#378c43', 'Kuning' => '#ffea00', 'Oranye' => '#f47e23',
        'Ungu' => '#8357a5', 'Pink' => '#e9a0be', 'Cokelat' => '#805438', 'Krem' => '#e5d8bf',
    ];

    protected $fillable = [
        'branch_id',
        'product_id',
        'sku',
        'size',
        'color',
        'price',
        'compare_at_price',
        'is_active',
        'sort_order',
        'weight_grams',
    ];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'compare_at_price' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function getColorHexAttribute(): ?string
    {
        $color = trim((string) $this->color);
        if (preg_match('/^#[0-9a-f]{3}(?:[0-9a-f]{3})?$/i', $color)) {
            return $color;
        }

        $name = match (strtolower($color)) {
            'black' => 'Hitam', 'white' => 'Putih', 'grey', 'gray' => 'Abu-abu',
            'red' => 'Merah', 'blue' => 'Biru', 'biru tua' => 'Navy',
            'green' => 'Hijau', 'yellow' => 'Kuning', 'orange' => 'Oranye',
            'purple' => 'Ungu', 'merah muda' => 'Pink', 'coklat', 'brown' => 'Cokelat',
            'cream', 'beige' => 'Krem',
            default => ucfirst(strtolower($color)),
        };
        return self::COLORS[$name] ?? null;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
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

        $query->where('product_variants.branch_id', $branch instanceof Branch ? $branch->id : $branch);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function inventory(): HasOne
    {
        return $this->hasOne(Inventory::class);
    }
}
