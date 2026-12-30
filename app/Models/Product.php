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
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasSortSlots;
    use SoftDeletes;

    protected $fillable = [
        'branch_id',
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

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Restrict the query to a single branch's catalog. Accepts a Branch, an
     * id, or null (null = no restriction, e.g. super admin).
     */
    public function scopeForBranch(Builder $query, Branch|int|null $branch): void
    {
        if ($branch === null) {
            return;
        }

        $query->where('products.branch_id', $branch instanceof Branch ? $branch->id : $branch);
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
        $image = $this->primaryImageRecord();
        $photo = app(ProductImageDelivery::class)->presentation($image);

        return $photo ? $photo + ['alt' => $this->imageAlt($image)] : null;
    }

    public function defaultImageAlt(?string $customAlt = null): string
    {
        $trimmed = trim((string) ($customAlt ?? ''));
        if ($trimmed !== '' && $trimmed !== $this->name) {
            return $trimmed;
        }

        $label = trim((string) $this->name);
        foreach (['brand', 'category'] as $relation) {
            $term = $this->relationLoaded($relation)
                ? $this->getRelation($relation)?->name
                : $this->{$relation}()->value('name');
            if (filled($term) && mb_stripos($label, (string) $term) === false) {
                $label .= ' — '.$term;
            }
        }

        return $label;
    }

    private function imageAlt(ProductImage $image): string
    {
        if (filled($image->alt) && $image->alt !== $this->name) {
            return $image->alt;
        }

        $label = $this->name;
        foreach (['brand', 'category'] as $relation) {
            $term = $this->relationLoaded($relation) ? $this->getRelation($relation)?->name : null;
            if (filled($term) && mb_stripos($label, $term) === false) {
                $label .= ' — '.$term;
            }
        }

        return $label;
    }

    public function getStorefrontImagesAttribute(): array
    {
        $delivery = app(ProductImageDelivery::class);

        return $this->orderedActiveImageRecords()
            ->map(function (ProductImage $image) use ($delivery) {
                $presentation = $delivery->presentation($image);
                if (! $presentation) {
                    return null;
                }

                return $presentation + [
                    'id' => $image->id,
                    'color' => $image->color,
                    'alt' => $this->imageAlt($image),
                    'is_primary' => (bool) $image->is_primary,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    public function getStorefrontThumbnailAttribute(): ?string
    {
        return $this->thumbnailForColor(null);
    }

    public function thumbnailForColor(?string $color): ?string
    {
        $images = $this->orderedActiveImageRecords();
        $image = $color
            ? ($images->first(fn ($photo) => strcasecmp($photo->color ?? '', $color) === 0)
                ?? $images->first(fn ($photo) => blank($photo->color)))
            : $images->first();
        if (! $image) {
            return null;
        }
        $delivery = app(ProductImageDelivery::class);
        if ($this->status !== ProductStatus::Active || ! $this->category?->is_active) {
            return $delivery->originalUrl($image);
        }

        return $delivery->presentation($image)['thumbnail'];
    }

    private function orderedActiveImageRecords()
    {
        return $this->images
            ->where('is_active', true)
            ->sortBy([
                fn (ProductImage $a, ProductImage $b) => ((int) $b->is_primary) <=> ((int) $a->is_primary),
                ['sort_order', 'asc'],
                ['id', 'asc'],
            ])
            ->values();
    }

    private function primaryImageRecord(): ?ProductImage
    {
        return $this->orderedActiveImageRecords()->first();
    }

    public function getDiscountPercentAttribute(): ?int
    {
        $price = Money::toCents($this->starting_price);
        $compare = Money::toCents($this->starting_compare_at_price);

        return $compare > $price && $compare > 0 ? intdiv(($compare - $price) * 100, $compare) : null;
    }
}
