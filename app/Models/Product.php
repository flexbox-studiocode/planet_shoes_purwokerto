<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Models\Concerns\HasSortSlots;
use App\Services\ProductImageDelivery;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasSortSlots;

    protected $fillable = [
        'category_id',
        'brand_id',
        'name',
        'slug',
        'description',
        'status',
        'is_featured',
        'meta_title',
        'meta_description',
        'sort_order',
    ];

    protected $appends = ['primary_image'];

    protected function casts(): array
    {
        return ['status' => ProductStatus::class, 'is_featured' => 'boolean'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function activeImages(): HasMany
    {
        return $this->images()->where('is_active', true);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function scopePublic(Builder $query): void
    {
        $query->where('status', ProductStatus::Active)
            ->whereHas('category', fn (Builder $query) => $query->where('is_active', true));
    }

    public function scopeInCategorySlug(Builder $query, string $slug): void
    {
        $query->whereHas('category', fn (Builder $query) => $query->where('slug', $slug));
    }

    public function scopeInBrandSlug(Builder $query, string $slug): void
    {
        $query->whereHas('brand', fn (Builder $query) => $query->where('slug', $slug));
    }

    public function scopeWhereSoldOut(Builder $query, bool $soldOut = true): void
    {
        $query->whereRaw(
            '(select coalesce(sum(inventories.quantity_on_hand), 0) from product_variants left join inventories on inventories.product_variant_id = product_variants.id where product_variants.product_id = products.id and product_variants.is_active = 1) '.
            ($soldOut ? '<' : '>=').' 1'
        );
    }

    public function getStartingPriceAttribute(): string
    {
        return (string) ($this->variants->min('price') ?? '0.00');
    }

    public function scopeWhereLowStock(Builder $query, int $threshold = 5): void
    {
        $query->whereRaw(
            '(select coalesce(sum(inventories.quantity_on_hand), 0) from product_variants left join inventories on inventories.product_variant_id = product_variants.id where product_variants.product_id = products.id and product_variants.is_active = 1) between 1 and ?',
            [max(1, $threshold)]
        );
    }

    public function getStartingCompareAtPriceAttribute(): ?string
    {
        return $this->variants->pluck('compare_at_price')->filter()->min();
    }

    public function getTotalStockAttribute(): int
    {
        return (int) $this->variants->sum(fn ($variant) => $variant->inventory?->quantity_on_hand ?? 0);
    }

    public function getIsSoldOutAttribute(): bool
    {
        return $this->total_stock < 1;
    }

    public function getPrimaryImageAttribute(): ?string
    {
        return $this->primaryImageRecord()?->path;
    }

    public function getStorefrontImageAttribute(): ?array
    {
        return app(ProductImageDelivery::class)->presentation($this->primaryImageRecord());
    }

    public function getStorefrontThumbnailAttribute(): ?string
    {
        $image = $this->primaryImageRecord();
        if (! $image) {
            return null;
        }
        $delivery = app(ProductImageDelivery::class);
        if ($this->status !== ProductStatus::Active || ! $this->category?->is_active) {
            return $delivery->originalUrl($image);
        }

        return $delivery->presentation($image)['thumbnail'];
    }

    private function primaryImageRecord(): ?ProductImage
    {
        $active = $this->images->where('is_active', true)->values();

        return $active->firstWhere('is_primary', true) ?? $active->first();
    }

    public function getDiscountPercentAttribute(): ?int
    {
        $price = Money::toCents($this->starting_price);
        $compare = Money::toCents($this->starting_compare_at_price);

        return $compare > $price && $compare > 0 ? intdiv(($compare - $price) * 100, $compare) : null;
    }
}
