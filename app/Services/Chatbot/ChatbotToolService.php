<?php

namespace App\Services\Chatbot;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Services\Branch\BranchContext;
use App\Services\Payment\PaymentService;
use App\Services\SeoManager;
use App\Services\Shipping\InstantDeliveryProvider;
use App\Services\Shipping\RateMapper\ServiceCatalogue;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Server-side tools untuk chatbot yang dibatasi HANYA pada data database
 * cabang aktif (server-validated BranchContext).
 *
 * Prinsip grounding:
 *  - Nama produk, harga, stok, promo, dan order hanya berasal dari query DB.
 *  - Seluruh query produk/stok/promo WAJIB mengikuti cabang aktif dari server;
 *    input teks / argumen model tidak pernah bisa mengubah branch scope.
 *  - Brand dan kategori bersifat global.
 *  - Order hanya untuk pelanggan yang sedang login (scoped ke customer_id).
 *  - Stok berasal dari inventories.quantity_on_hand (tidak di-cache lama).
 */
class ChatbotToolService
{
    public function __construct(private readonly BranchContext $branches) {}

    public function activeBranch(?Branch $branch = null): ?Branch
    {
        return $branch ?? $this->branches->current();
    }

    /**
     * Base query for public storefront products strictly scoped to the active branch.
     */
    private function scopedProducts(?Branch $branch = null): Builder
    {
        $activeBranch = $this->activeBranch($branch);

        return Product::query()
            ->public()
            ->when($activeBranch !== null, fn (Builder $q) => $q->forBranch($activeBranch));
    }

    private function variantMatchesBranch(ProductVariant $variant, ?Branch $branch): bool
    {
        if ($variant->is_active === false) {
            return false;
        }

        if ($branch === null || $variant->branch_id === null) {
            return true;
        }

        return (int) $variant->branch_id === (int) $branch->id;
    }

    private function productUrl(Product $product, ?Branch $branch): string
    {
        $seo = app(SeoManager::class);
        $branchSlug = $seo->canonicalBranchSlug($branch);

        return $seo->productPath($product->slug, $branchSlug);
    }

    /** @return array<string, mixed> */
    public function searchProducts(?string $query = null, ?string $categorySlug = null, ?int $limit = 5, ?string $brand = null, ?Branch $branch = null): array
    {
        $activeBranch = $this->activeBranch($branch);
        $limit = max(1, min($limit ?? 5, 10));

        $products = $this->scopedProducts($activeBranch)
            ->with(['variants.inventory', 'category', 'brand'])
            ->when($query, fn (Builder $q) => $q->where(function (Builder $q) use ($query) {
                $like = '%'.addcslashes($query, '%_\\').'%';
                $q->where('name', 'like', $like)
                    ->orWhereHas('variants', fn (Builder $v) => $v->where('sku', 'like', $like))
                    ->orWhereHas('brand', fn (Builder $b) => $b->where('name', 'like', $like)->orWhere('slug', 'like', $like))
                    ->orWhereHas('category', fn (Builder $c) => $c->where('name', 'like', $like)->orWhere('slug', 'like', $like));
            }))
            ->when($brand, fn (Builder $q) => $q->whereHas('brand', function (Builder $b) use ($brand) {
                $like = '%'.addcslashes($brand, '%_\\').'%';
                $b->where('name', 'like', $like)->orWhere('slug', 'like', $like);
            }))
            ->when($categorySlug, fn (Builder $q) => $q->whereHas('category', function (Builder $c) use ($categorySlug) {
                $like = '%'.addcslashes($categorySlug, '%_\\').'%';
                $c->where('slug', $categorySlug)->orWhere('name', 'like', $like);
            }))
            ->orderBy('id')
            ->take($limit)
            ->get();

        if ($products->isEmpty()) {
            return [
                'status' => 'not_found',
                'branch' => $activeBranch?->name,
                'products' => [],
            ];
        }

        return [
            'status' => 'ok',
            'branch' => $activeBranch?->name,
            'products' => $products->map(function (Product $p) use ($activeBranch) {
                $variants = $p->variants->filter(fn (ProductVariant $v) => $this->variantMatchesBranch($v, $activeBranch));
                $totalStock = $variants->sum(fn (ProductVariant $v) => max(0, (int) ($v->inventory?->quantity_on_hand ?? 0)));

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'slug' => $p->slug,
                    'url' => $this->productUrl($p, $activeBranch),
                    'price_from' => $this->priceFrom($p, $activeBranch),
                    'in_stock' => $totalStock > 0,
                    'total_stock' => $totalStock,
                    'category' => $p->category?->name,
                    'brand' => $p->brand?->name,
                    'branch' => $activeBranch?->name,
                ];
            })->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function getProductDetail(int|string $identifier, ?Branch $branch = null): array
    {
        $activeBranch = $this->activeBranch($branch);

        $product = $this->scopedProducts($activeBranch)
            ->with(['variants.inventory', 'category', 'brand'])
            ->where(function (Builder $q) use ($identifier) {
                if (is_numeric($identifier)) {
                    $q->where('id', (int) $identifier)->orWhere('slug', (string) $identifier);
                } else {
                    $q->where('slug', (string) $identifier);
                }
            })
            ->first();

        if (! $product) {
            return ['status' => 'not_found', 'branch' => $activeBranch?->name];
        }

        $variants = $product->variants
            ->filter(fn (ProductVariant $v) => $this->variantMatchesBranch($v, $activeBranch));

        return [
            'status' => 'ok',
            'branch' => $activeBranch?->name,
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'url' => $this->productUrl($product, $activeBranch),
            'price_from' => $this->priceFrom($product, $activeBranch),
            'description' => mb_substr(strip_tags((string) ($product->description ?? '')), 0, 300),
            'category' => $product->category?->name,
            'brand' => $product->brand?->name,
            'variants' => $variants->map(fn (ProductVariant $v) => [
                'sku' => $v->sku,
                'size' => $v->size,
                'color' => $v->color,
                'price' => Money::rupiahFromAmount($v->price),
                'stock' => max(0, (int) ($v->inventory?->quantity_on_hand ?? 0)),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function checkProductStock(int|string $productId, ?string $size = null, ?string $color = null, ?Branch $branch = null): array
    {
        $activeBranch = $this->activeBranch($branch);

        $product = $this->scopedProducts($activeBranch)
            ->with(['variants.inventory'])
            ->where(function (Builder $q) use ($productId) {
                if (is_numeric($productId)) {
                    $q->where('id', (int) $productId)->orWhere('slug', (string) $productId);
                } else {
                    $q->where('slug', (string) $productId);
                }
            })
            ->first();

        if (! $product) {
            return ['status' => 'not_found', 'branch' => $activeBranch?->name];
        }

        $variants = $product->variants
            ->filter(fn (ProductVariant $v) => $this->variantMatchesBranch($v, $activeBranch))
            ->when($size, fn ($c) => $c->filter(fn ($v) => strcasecmp((string) $v->size, (string) $size) === 0))
            ->when($color, fn ($c) => $c->filter(fn ($v) => strcasecmp((string) $v->color, (string) $color) === 0));

        if ($variants->isEmpty()) {
            return ['status' => 'variant_not_found', 'branch' => $activeBranch?->name, 'product' => $product->name];
        }

        $mapped = $variants->map(fn (ProductVariant $v) => [
            'size' => $v->size,
            'color' => $v->color,
            'price' => $v->price !== null ? Money::rupiahFromAmount($v->price) : null,
            'stock' => max(0, (int) ($v->inventory?->quantity_on_hand ?? 0)),
        ])->values()->all();

        $available = collect($mapped)->sum('stock');

        return [
            'status' => $available > 0 ? 'ok' : 'out_of_stock',
            'branch' => $activeBranch?->name,
            'product' => $product->name,
            'total_available' => $available,
            'variants' => $mapped,
        ];
    }

    /** @return array<string, mixed> */
    public function getProductVariants(int|string $productId, ?Branch $branch = null): array
    {
        $activeBranch = $this->activeBranch($branch);

        $product = $this->scopedProducts($activeBranch)
            ->with(['variants.inventory'])
            ->where(function (Builder $q) use ($productId) {
                if (is_numeric($productId)) {
                    $q->where('id', (int) $productId)->orWhere('slug', (string) $productId);
                } else {
                    $q->where('slug', (string) $productId);
                }
            })->first();

        if (! $product) {
            return ['status' => 'not_found', 'branch' => $activeBranch?->name];
        }

        return [
            'status' => 'ok',
            'branch' => $activeBranch?->name,
            'variants' => $product->variants
                ->filter(fn (ProductVariant $v) => $this->variantMatchesBranch($v, $activeBranch))
                ->map(fn (ProductVariant $v) => [
                    'size' => $v->size,
                    'color' => $v->color,
                    'sku' => $v->sku,
                    'price' => $v->price !== null ? Money::rupiahFromAmount($v->price) : null,
                    'stock' => max(0, (int) ($v->inventory?->quantity_on_hand ?? 0)),
                ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function recommendProducts(?string $activity = null, ?int $limit = 5, ?Branch $branch = null): array
    {
        $activeBranch = $this->activeBranch($branch);
        $limit = max(1, min($limit ?? 5, 5));

        $query = $this->scopedProducts($activeBranch)
            ->with(['variants.inventory', 'category', 'brand']);

        if (filled($activity)) {
            $like = '%'.addcslashes(Str::lower(trim((string) $activity)), '%_\\').'%';
            $query->where(function (Builder $q) use ($like) {
                $q->where('name', 'like', $like)
                    ->orWhereHas('category', fn (Builder $c) => $c->where('name', 'like', $like)->orWhere('slug', 'like', $like));
            });
        }

        $products = $query->orderByDesc('is_featured')->orderBy('id')->take($limit)->get();

        if ($products->isEmpty()) {
            return ['status' => 'not_found', 'branch' => $activeBranch?->name, 'products' => []];
        }

        return [
            'status' => 'ok',
            'branch' => $activeBranch?->name,
            'products' => $products->map(function (Product $p) use ($activeBranch) {
                $variants = $p->variants->filter(fn (ProductVariant $v) => $this->variantMatchesBranch($v, $activeBranch));
                $totalStock = $variants->sum(fn (ProductVariant $v) => max(0, (int) ($v->inventory?->quantity_on_hand ?? 0)));

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'slug' => $p->slug,
                    'url' => $this->productUrl($p, $activeBranch),
                    'price_from' => $this->priceFrom($p, $activeBranch),
                    'in_stock' => $totalStock > 0,
                    'total_stock' => $totalStock,
                    'category' => $p->category?->name,
                    'brand' => $p->brand?->name,
                    'branch' => $activeBranch?->name,
                ];
            })->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function getCategories(): array
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['name', 'slug'])
            ->map(fn (Category $c) => ['name' => $c->name, 'slug' => $c->slug])
            ->all();

        return ['status' => 'ok', 'categories' => $categories];
    }

    /** @return array<string, mixed> */
    public function getBrands(): array
    {
        $brands = Brand::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['name', 'slug'])
            ->map(fn ($b) => ['name' => $b->name, 'slug' => $b->slug])
            ->all();

        return ['status' => 'ok', 'brands' => $brands];
    }

    /** @return array<string, mixed> */
    public function getBranchInformation(?Branch $branch = null): array
    {
        $activeBranch = $this->activeBranch($branch);
        $cacheKey = 'chatbot:branches:'.($activeBranch?->slug ?? 'all');

        $branches = Cache::remember($cacheKey, now()->addSeconds(30), function () {
            return Branch::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get()
                ->map(fn (Branch $b) => [
                    'code' => $b->code(),
                    'slug' => $b->slug,
                    'name' => $b->name,
                    'address' => $b->address ?? null,
                    'phone' => $b->phone ?? null,
                    'whatsapp' => $b->whatsapp ?? null,
                    'opening_hours' => $b->opening_hours ?? null,
                ])->all();
        });

        return [
            'status' => 'ok',
            'active_branch' => $activeBranch?->name,
            'branches' => $branches,
        ];
    }

    /** @return array<string, mixed> */
    public function getActivePromotions(?Branch $branch = null): array
    {
        $activeBranch = $this->activeBranch($branch);

        $promotions = Promotion::query()
            ->active()
            ->when($activeBranch !== null, function (Builder $q) use ($activeBranch) {
                $q->where(function (Builder $sub) use ($activeBranch) {
                    $sub->where('applies_to_all_branches', true)
                        ->orWhere('branch_id', $activeBranch->id);
                });
            })
            ->orderBy('id')
            ->get()
            ->filter(fn (Promotion $p) => ! $p->isExhausted())
            ->values();

        if ($promotions->isEmpty()) {
            return ['status' => 'not_found', 'branch' => $activeBranch?->name, 'promotions' => []];
        }

        return [
            'status' => 'ok',
            'branch' => $activeBranch?->name,
            'promotions' => $promotions->map(fn (Promotion $p) => [
                'code' => $p->code,
                'name' => $p->name,
                'discount' => $p->type === 'percent'
                    ? rtrim(rtrim(number_format((float) $p->value, 2, '.', ''), '0'), '.').'%'
                    : Money::rupiahFromAmount($p->value),
                'minimum_purchase' => Money::rupiahFromAmount($p->minimum_purchase),
                'ends_at' => $p->ends_at?->toDateString(),
                'scope' => $p->applies_to_all_branches ? 'Semua cabang' : ($activeBranch?->name ?? 'Cabang aktif'),
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function getShippingInformation(?Branch $branch = null): array
    {
        $activeBranch = $this->activeBranch($branch);
        $configuredCodes = (array) config('shipping.biteship.couriers', ServiceCatalogue::CHECKOUT_COURIERS);
        $labels = (array) config('shipping.biteship.courier_labels', []);

        $couriers = [];
        foreach ($configuredCodes as $code) {
            $normalized = strtolower(trim((string) $code));
            if ($normalized === '' || in_array($normalized, ['instant', 'planet-shoes-instant', 'instant-planet-shoes'], true)) {
                continue;
            }
            $couriers[] = $labels[$normalized] ?? (ServiceCatalogue::COURIERS[$normalized]['name'] ?? strtoupper($normalized));
        }
        $couriers = array_values(array_unique($couriers));

        $instantAvailable = $activeBranch !== null
            && $activeBranch->slug === InstantDeliveryProvider::BRANCH_SLUG
            && (bool) $activeBranch->instant_delivery_enabled
            && (bool) config('shipping.instant.enabled', false);

        if ($instantAvailable) {
            $radius = (int) ($activeBranch->instant_delivery_radius_km ?: config('shipping.instant.radius_km', 15));
            $couriers[] = "Instant Planet Shoes (gratis ongkir radius {$radius} km Purwokerto)";
        }

        $branchNote = $activeBranch
            ? ($instantAvailable
                ? " Cabang aktif {$activeBranch->name} mendukung pengiriman reguler dan Instant Planet Shoes."
                : " Cabang aktif {$activeBranch->name} mendukung pengiriman kurir reguler (Instant Planet Shoes hanya tersedia untuk cabang Purwokerto).")
            : '';

        return [
            'status' => 'ok',
            'branch' => $activeBranch?->name,
            'information' => 'Pengiriman tersedia ke seluruh Indonesia dengan estimasi ongkir yang dihitung otomatis saat checkout berdasarkan alamat tujuan.'.$branchNote,
            'couriers' => $couriers !== [] ? $couriers : ['GrabExpress', 'J&T Express', 'JNE', 'J&T Cargo'],
        ];
    }

    /** @return array<string, mixed> */
    public function getPaymentInformation(): array
    {
        $methods = app(PaymentService::class)->availableMethods();

        return [
            'status' => 'ok',
            'methods' => collect($methods)->map(function ($m) {
                if (is_array($m)) {
                    return $m['label'] ?? $m['name'] ?? null;
                }

                return is_string($m) ? $m : null;
            })->filter()->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function getCustomerOrderStatus(Customer $customer, ?string $orderNumber = null): array
    {
        $query = Order::query()
            ->where('customer_id', $customer->id) // scoped, never another customer's orders
            ->when($orderNumber, fn ($q) => $q->where('order_number', $orderNumber));

        // Only the most recent order, never the full table.
        $order = $query->latest('placed_at')->first();

        if (! $order) {
            return ['status' => 'not_found'];
        }

        return [
            'status' => 'ok',
            'order_number' => $order->order_number,
            'order_status' => $order->order_status instanceof OrderStatus
                ? $order->order_status->label()
                : (string) $order->order_status,
            'payment_status' => $order->payment_status instanceof PaymentStatus
                ? $order->payment_status->label()
                : (string) $order->payment_status,
            'grand_total' => Money::rupiahFromAmount($order->grand_total),
            'placed_at' => $order->placed_at?->toDateString(),
            'tracking_number' => $order->shipment?->tracking_number ?? null,
        ];
    }

    /**
     * Build tool registry bound to the server-validated active branch.
     * Any `branch` / `cabang` argument hallucinated or injected by the user/LLM
     * is intentionally ignored.
     *
     * @return array<string, callable>
     */
    public function registry(Customer $customer, ?Branch $branch = null): array
    {
        $activeBranch = $this->activeBranch($branch);

        return [
            'search_products' => fn (array $args) => $this->searchProducts($args['query'] ?? null, $args['category'] ?? null, $args['limit'] ?? null, $args['brand'] ?? null, $activeBranch),
            'recommend_products' => fn (array $args) => $this->recommendProducts($args['activity'] ?? null, $args['limit'] ?? null, $activeBranch),
            'get_product_detail' => fn (array $args) => $this->getProductDetail($args['product_id'] ?? '', $activeBranch),
            'check_product_stock' => fn (array $args) => $this->checkProductStock($args['product_id'] ?? '', $args['size'] ?? null, $args['color'] ?? null, $activeBranch),
            'get_product_variants' => fn (array $args) => $this->getProductVariants($args['product_id'] ?? '', $activeBranch),
            'get_categories' => fn (array $args) => $this->getCategories(),
            'get_brands' => fn (array $args) => $this->getBrands(),
            'get_branch_information' => fn (array $args) => $this->getBranchInformation($activeBranch),
            'get_active_promotions' => fn (array $args) => $this->getActivePromotions($activeBranch),
            'get_shipping_information' => fn (array $args) => $this->getShippingInformation($activeBranch),
            'get_payment_information' => fn (array $args) => $this->getPaymentInformation(),
            'get_customer_order_status' => fn (array $args) => $this->getCustomerOrderStatus($customer, $args['order_number'] ?? null),
        ];
    }

    /** Harga terendah dari semua varian aktif cabang, atau null bila belum ada. */
    private function priceFrom(Product $product, ?Branch $branch = null): ?string
    {
        $prices = $product->variants
            ->filter(fn (ProductVariant $v) => $this->variantMatchesBranch($v, $branch))
            ->pluck('price')
            ->filter(fn ($p) => $p !== null);

        if ($prices->isEmpty()) {
            return null;
        }

        return Money::rupiahFromAmount($prices->min());
    }
}
