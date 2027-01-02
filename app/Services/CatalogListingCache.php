<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Branch;
use App\Models\ProductImage;
use App\Support\ProductColor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Fluent;

/**
 * Builds and caches a lightweight branch-scoped storefront catalog summary.
 *
 * Avoids hydrating tens of thousands of ProductVariant/Inventory/ProductImage
 * Eloquent models and re-reading image dimensions from disk on every storefront
 * page view, while auto-invalidating immediately when catalog/stock data changes.
 */
class CatalogListingCache
{
    private const CACHE_TTL_SECONDS = 600;

    /** Home category tab labels used on the landing page filter bar. */
    private const HOME_TABS = [
        'Lifestyle',
        'Running',
        'Aksesoris',
        'Sepak Bola',
        'Futsal',
        'Mini Soccer',
        'Voli',
        'Basket',
    ];

    public function __construct(private readonly ProductImageDelivery $imageDelivery) {}

    /**
     * Full lightweight catalog summary for a branch (used on /katalog and /brand).
     *
     * @return Collection<int, Fluent<string, mixed>>
     */
    public function forBranch(?Branch $branch, SeoManager $seo): Collection
    {
        $branchId = $branch?->id;
        $branchSlug = $seo->canonicalBranchSlug($branch);
        $fingerprint = $this->fingerprint($branchId);
        $cacheKey = 'catalog:listing:v3:'.($branchId ?? 'all').':'.($branchSlug ?? 'default').':'.$fingerprint;

        $rows = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($branchId, $branchSlug, $seo): array {
            return $this->buildListingRows($branchId, $branchSlug, $seo);
        });

        return collect($rows)->map(static fn (array $row): Fluent => self::hydrateItem($row));
    }

    /**
     * Lightweight homepage payload cached separately from the full branch catalog
     * so GET / avoids loading and unserializing thousands of rows on every hit.
     *
     * @return array{items: Collection<int, Fluent<string, mixed>>, total: int}
     */
    public function forHomeSummary(?Branch $branch, SeoManager $seo): array
    {
        $branchId = $branch?->id;
        $branchSlug = $seo->canonicalBranchSlug($branch);
        $fingerprint = $this->fingerprint($branchId);
        $homeKey = 'catalog:home:v4:'.($branchId ?? 'all').':'.($branchSlug ?? 'default').':'.$fingerprint;

        $summary = Cache::remember($homeKey, self::CACHE_TTL_SECONDS, function () use ($branch, $seo): array {
            $all = $this->forBranch($branch, $seo);
            $subset = $this->forHome($all);

            return [
                'rows' => $subset->map(static fn (Fluent $item): array => self::dehydrateItem($item))->all(),
                'total' => $all->count(),
            ];
        });

        return [
            'items' => collect($summary['rows'])->map(static fn (array $row): Fluent => self::hydrateItem($row)),
            'total' => (int) ($summary['total'] ?? 0),
        ];
    }

    /**
     * Lean initial subset for the homepage (/): top 8 featured/in-stock items
     * plus up to 4 bestsellers and 4 discounted items. Category tabs and pages
     * beyond page 1 are served live from /api/beranda/produk.
     *
     * @param  Collection<int, Fluent<string, mixed>>  $catalog
     * @return Collection<int, Fluent<string, mixed>>
     */
    public function forHome(Collection $catalog): Collection
    {
        if ($catalog->count() <= 16) {
            return $catalog;
        }

        $selected = [];
        $add = static function (Fluent $item) use (&$selected): void {
            $id = (int) $item->id;
            if (! isset($selected[$id])) {
                $selected[$id] = $item;
            }
        };

        // 1. Default desktop/mobile page 1 (top 8 featured & in-stock items).
        foreach ($catalog->take(8) as $item) {
            $add($item);
        }

        // 2. Top 4 bestsellers.
        foreach ($catalog->filter(static fn (Fluent $item): bool => (int) $item->sold_units > 0)->sortByDesc('sold_units')->take(4) as $item) {
            $add($item);
        }

        // 3. Top 4 discounted products.
        foreach ($catalog->filter(static fn (Fluent $item): bool => (float) $item->oldPrice > (float) $item->price && (float) $item->price > 0)->take(4) as $item) {
            $add($item);
        }

        return collect(array_values($selected));
    }

    /**
     * Paginate & filter cached branch catalog for the homepage "Temukan langkahmu." section.
     *
     * @param  Collection<int, Fluent<string, mixed>>  $all
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function paginateForHome(Collection $all, string $category = '', string $sort = 'featured', int $page = 1, int $perPage = 8): array
    {
        $category = trim($category);
        $perPage = max(1, min(24, $perPage));

        $filtered = $category === ''
            ? $all
            : $all->filter(static function (Fluent $item) use ($category): bool {
                $itemCat = (string) ($item->category?->name ?? '');
                if (strcasecmp($itemCat, $category) === 0) {
                    return true;
                }

                return self::matchesHomeTab(strtolower($itemCat), $category);
            });

        $sorted = match ($sort) {
            'low' => $filtered->sortBy(static fn (Fluent $item): array => [(bool) $item->soldOut ? 1 : 0, (float) $item->price])->values(),
            'high' => $filtered->sortBy(static fn (Fluent $item): array => [(bool) $item->soldOut ? 1 : 0, -((float) $item->price)])->values(),
            'newest' => $filtered->sortByDesc('created_at')->values(),
            default => $filtered->values(),
        };

        $total = $sorted->count();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $slice = $sorted->slice(($page - 1) * $perPage, $perPage)->values();

        return [
            'items' => $slice->map(static fn (Fluent $item): array => $item->toArray())->all(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    private static function matchesHomeTab(string $categoryLower, string $tab): bool
    {
        if ($categoryLower === '') {
            return false;
        }

        return match (strtolower(trim($tab))) {
            'lifestyle' => str_contains($categoryLower, 'lifestyle'),
            'running' => str_contains($categoryLower, 'running') || str_contains($categoryLower, 'trail'),
            'aksesoris' => str_contains($categoryLower, 'aksesoris')
                || str_contains($categoryLower, 'kaos kaki')
                || str_contains($categoryLower, 'tas')
                || str_contains($categoryLower, 'sarung')
                || str_contains($categoryLower, 'deker')
                || str_contains($categoryLower, 'insole')
                || str_contains($categoryLower, 'tali')
                || str_contains($categoryLower, 'perawatan')
                || $categoryLower === 'bola'
                || str_starts_with($categoryLower, 'bola '),
            'sepak bola' => str_contains($categoryLower, 'sepatu bola') || str_contains($categoryLower, 'sepak bola'),
            'futsal' => str_contains($categoryLower, 'futsal'),
            'mini soccer' => str_contains($categoryLower, 'minisoccer') || str_contains($categoryLower, 'mini soccer'),
            'voli' => str_contains($categoryLower, 'voli') || str_contains($categoryLower, 'voly'),
            'basket' => str_contains($categoryLower, 'basket'),
            default => str_contains($categoryLower, strtolower(trim($tab))),
        };
    }

    public static function invalidate(): void
    {
        $next = ((int) Cache::get('catalog:fp-gen:v1', 1)) + 1;
        Cache::forever('catalog:fp-gen:v1', $next);
    }

    private function fingerprint(?int $branchId): string
    {
        $gen = (int) Cache::get('catalog:fp-gen:v1', 1);
        $fpKey = 'catalog:fp:v1:'.$gen.':'.($branchId ?? 'all');

        $compute = static function () use ($branchId): string {
            $prodStats = DB::table('products')
                ->whereNull('deleted_at')
                ->where('status', ProductStatus::Active->value)
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->selectRaw('count(*) as cnt, max(updated_at) as max_u, max(id) as max_id')
                ->first();

            $invMax = DB::table('inventories')
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->max('updated_at');

            $varMax = DB::table('product_variants')
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->max('updated_at');

            $imgMax = DB::table('product_images')->max('updated_at');

            $reviewStats = DB::table('reviews')
                ->whereNull('deleted_at')
                ->where('is_approved', 1)
                ->selectRaw('count(*) as cnt, max(updated_at) as max_u, max(id) as max_id')
                ->first();

            return substr(md5(implode('|', [
                (string) ($prodStats->cnt ?? 0),
                (string) ($prodStats->max_u ?? ''),
                (string) ($prodStats->max_id ?? 0),
                (string) ($invMax ?? ''),
                (string) ($varMax ?? ''),
                (string) ($imgMax ?? ''),
                (string) ($reviewStats->cnt ?? 0),
                (string) ($reviewStats->max_u ?? ''),
                (string) ($reviewStats->max_id ?? 0),
            ])), 0, 16);
        };

        return Cache::remember($fpKey, 30, $compute);
    }

    /** @return list<array<string, mixed>> */
    private function buildListingRows(?int $branchId, ?string $branchSlug, SeoManager $seo): array
    {
        $products = DB::table('products')
            ->join('categories', function ($join) {
                $join->on('categories.id', '=', 'products.category_id')
                    ->where('categories.is_active', '=', 1);
            })
            ->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
            ->whereNull('products.deleted_at')
            ->where('products.status', ProductStatus::Active->value)
            ->when($branchId !== null, fn ($q) => $q->where('products.branch_id', $branchId))
            ->orderByDesc('products.is_featured')
            ->orderByDesc('products.created_at')
            ->orderByDesc('products.id')
            ->get([
                'products.id',
                'products.name',
                'products.slug',
                'products.is_featured',
                'products.created_at',
                'categories.id as category_id',
                'categories.name as category_name',
                'categories.slug as category_slug',
                'brands.id as brand_id',
                'brands.name as brand_name',
                'brands.slug as brand_slug',
            ]);

        if ($products->isEmpty()) {
            return [];
        }

        $productIds = $products->pluck('id')->all();

        // 1. Aggregate active variants + inventories in one lean query.
        $variantRows = DB::table('product_variants as pv')
            ->leftJoin('inventories as inv', 'inv.product_variant_id', '=', 'pv.id')
            ->whereIn('pv.product_id', $productIds)
            ->where('pv.is_active', 1)
            ->orderBy('pv.sort_order')
            ->orderBy('pv.id')
            ->get([
                'pv.product_id',
                'pv.size',
                'pv.color',
                'pv.price',
                'pv.compare_at_price',
                'inv.quantity_on_hand',
            ]);

        $swatchMemo = [];
        $variantsByProduct = [];
        foreach ($variantRows as $v) {
            $pid = (int) $v->product_id;
            if (! isset($variantsByProduct[$pid])) {
                $variantsByProduct[$pid] = [
                    'min_price' => null,
                    'min_compare' => null,
                    'stock' => 0,
                    'has_inventory' => false,
                    'sizes' => [],
                    'colors' => [],
                    'color_options' => [],
                    'swatches' => [],
                    'card_swatches' => [],
                ];
            }
            $bucket = &$variantsByProduct[$pid];
            $price = (float) $v->price;
            if ($bucket['min_price'] === null || $price < $bucket['min_price']) {
                $bucket['min_price'] = $price;
            }
            if ($v->compare_at_price !== null && (float) $v->compare_at_price > 0) {
                $cmp = (float) $v->compare_at_price;
                if ($bucket['min_compare'] === null || $cmp < $bucket['min_compare']) {
                    $bucket['min_compare'] = $cmp;
                }
            }
            if ($v->quantity_on_hand !== null) {
                $bucket['has_inventory'] = true;
                $bucket['stock'] += max(0, (int) $v->quantity_on_hand);
            }
            $size = trim((string) ($v->size ?? ''));
            if ($size !== '' && ! isset($bucket['sizes'][$size])) {
                $bucket['sizes'][$size] = true;
            }
            $color = trim((string) ($v->color ?? ''));
            if ($color !== '') {
                $colorKey = mb_strtolower($color);
                if (! isset($bucket['colors'][$colorKey])) {
                    $bucket['colors'][$colorKey] = $color;
                    if (! array_key_exists($colorKey, $swatchMemo)) {
                        $swatchMemo[$colorKey] = [
                            'swatches' => ProductColor::swatches($color),
                            'bg' => ProductColor::background($color),
                        ];
                    }
                    $resolved = $swatchMemo[$colorKey];
                    $hex = $resolved['swatches'][0] ?? '';
                    $bucket['color_options'][] = [
                        'name' => $color,
                        'hex' => $hex,
                        'swatches' => $resolved['swatches'],
                    ];
                    if ($hex !== '' && ! isset($bucket['swatches'][$hex])) {
                        $bucket['swatches'][$hex] = true;
                    }
                    if ($resolved['bg'] !== 'transparent' && ! isset($bucket['card_swatches'][$resolved['bg']])) {
                        $bucket['card_swatches'][$resolved['bg']] = true;
                    }
                }
            }
            unset($bucket);
        }

        // 2. Fetch primary active image per product (single query).
        $imageRows = DB::table('product_images')
            ->whereIn('product_id', $productIds)
            ->where('is_active', 1)
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'product_id', 'path', 'alt', 'is_active', 'updated_at']);

        $primaryImageByProduct = [];
        foreach ($imageRows as $img) {
            $pid = (int) $img->product_id;
            if (! isset($primaryImageByProduct[$pid])) {
                $primaryImageByProduct[$pid] = $img;
            }
        }

        // 3. Sold units per product.
        $soldByProduct = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('product_variants', 'product_variants.id', '=', 'order_items.product_variant_id')
            ->whereIn('product_variants.product_id', $productIds)
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->where('orders.order_status', '!=', OrderStatus::Cancelled->value)
            ->groupBy('product_variants.product_id')
            ->selectRaw('product_variants.product_id as pid, COALESCE(SUM(order_items.quantity), 0) as sold_units')
            ->pluck('sold_units', 'pid')
            ->all();

        // 4. Approved ratings average per product.
        $ratingByProduct = DB::table('reviews')
            ->whereIn('product_id', $productIds)
            ->where('is_approved', 1)
            ->whereNull('deleted_at')
            ->groupBy('product_id')
            ->selectRaw('product_id as pid, AVG(rating) as avg_rating')
            ->pluck('avg_rating', 'pid')
            ->all();

        $out = [];
        foreach ($products as $p) {
            $pid = (int) $p->id;
            $vStats = $variantsByProduct[$pid] ?? null;
            $price = $vStats && $vStats['min_price'] !== null ? $vStats['min_price'] : 0.0;
            $compare = $vStats ? $vStats['min_compare'] : null;
            $soldOut = $vStats ? ($vStats['has_inventory'] && $vStats['stock'] < 1) : true;

            $imgRow = $primaryImageByProduct[$pid] ?? null;
            $primaryPath = $imgRow?->path;
            $storefrontImage = null;
            if ($imgRow) {
                $imgModel = new ProductImage;
                $imgModel->forceFill([
                    'id' => (int) $imgRow->id,
                    'path' => (string) $imgRow->path,
                    'alt' => $imgRow->alt,
                    'is_active' => true,
                    'updated_at' => $imgRow->updated_at,
                ]);
                $imgModel->exists = true;
                $photo = $this->imageDelivery->presentation($imgModel);
                if ($photo) {
                    $alt = trim((string) ($imgRow->alt ?? ''));
                    if ($alt === '' || $alt === $p->name) {
                        $terms = array_filter([$p->name, $p->brand_name, $p->category_name]);
                        $alt = implode(' — ', array_unique($terms));
                    }
                    $storefrontImage = $photo + ['alt' => $alt];
                }
            }

            $out[] = [
                'id' => $pid,
                'slug' => (string) $p->slug,
                'name' => (string) $p->name,
                'is_featured' => (bool) $p->is_featured,
                'created_at' => (string) $p->created_at,
                'brand' => $p->brand_id ? [
                    'id' => (int) $p->brand_id,
                    'name' => (string) $p->brand_name,
                    'slug' => (string) $p->brand_slug,
                ] : null,
                'category' => [
                    'id' => (int) $p->category_id,
                    'name' => (string) $p->category_name,
                    'slug' => (string) $p->category_slug,
                ],
                'price' => $price,
                'oldPrice' => ($compare !== null && $compare > $price) ? $compare : null,
                'starting_price' => number_format($price, 2, '.', ''),
                'starting_compare_at_price' => $compare !== null ? number_format($compare, 2, '.', '') : null,
                'soldOut' => $soldOut,
                'is_sold_out' => $soldOut,
                'sizes' => $vStats ? array_keys($vStats['sizes']) : [],
                'colorOptions' => $vStats ? $vStats['color_options'] : [],
                'swatches' => $vStats ? array_keys($vStats['swatches']) : [],
                'card_swatches' => $vStats ? array_slice(array_keys($vStats['card_swatches']), 0, 6) : [],
                'color_summary' => $vStats ? implode(' / ', array_values($vStats['colors'])) : '',
                'primary_image' => $primaryPath,
                'storefront_image' => $storefrontImage,
                'storefront_url' => $seo->productPath((string) $p->slug, $branchSlug),
                'sold_units' => (int) ($soldByProduct[$pid] ?? 0),
                'rating_average' => isset($ratingByProduct[$pid]) ? round((float) $ratingByProduct[$pid], 2) : null,
            ];
        }

        usort($out, static function (array $a, array $b): int {
            $featCmp = ((int) $b['is_featured']) <=> ((int) $a['is_featured']);
            if ($featCmp !== 0) {
                return $featCmp;
            }
            $stockCmp = ((int) $a['soldOut']) <=> ((int) $b['soldOut']);
            if ($stockCmp !== 0) {
                return $stockCmp;
            }
            $dateCmp = strcmp((string) $b['created_at'], (string) $a['created_at']);
            if ($dateCmp !== 0) {
                return $dateCmp;
            }

            return ((int) $b['id']) <=> ((int) $a['id']);
        });

        return $out;
    }

    private static function dehydrateItem(Fluent $item): array
    {
        $row = $item->toArray();
        if ($row['brand'] instanceof Fluent) {
            $row['brand'] = $row['brand']->toArray();
        }
        if ($row['category'] instanceof Fluent) {
            $row['category'] = $row['category']->toArray();
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return Fluent<string, mixed>
     */
    private static function hydrateItem(array $row): Fluent
    {
        if (is_array($row['brand'] ?? null)) {
            $row['brand'] = new Fluent($row['brand']);
        }
        if (is_array($row['category'] ?? null)) {
            $row['category'] = new Fluent($row['category']);
        }

        return new Fluent($row);
    }
}
