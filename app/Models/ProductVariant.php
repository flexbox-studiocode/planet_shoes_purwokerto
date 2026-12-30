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

        return match (strtolower($color)) {
            'hitam', 'black' => '#171717',
            'putih', 'white' => '#ffffff',
            'abu-abu', 'grey', 'gray' => '#9c9c9c',
            'merah', 'red' => '#d52027',
            'biru', 'blue' => '#1769c2',
            'navy', 'biru tua' => '#172753',
            'hijau', 'green' => '#378c43',
            'kuning', 'yellow' => '#ffea00',
            'oranye', 'orange' => '#f47e23',
            'ungu', 'purple' => '#8357a5',
            'pink', 'merah muda' => '#e9a0be',
            'cokelat', 'coklat', 'brown' => '#805438',
            'krem', 'cream', 'beige' => '#e5d8bf',
            default => null,
        };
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
