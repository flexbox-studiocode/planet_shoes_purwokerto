<?php

namespace App\Services\Chatbot;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Payment\PaymentService;
use App\Support\Money;

/**
 * Server-side tools untuk chatbot yang dibatasi HANYA pada data database.
 *
 * Prinsip grounding (menurut spesifikasi):
 *  - Nama produk, harga, stok, dan order hanya berasal dari query DB.
 *  - Tidak pernah mengarang data; bila tidak ada, kembalikan status "not_found"
 *    sehingga model menjawab dengan kalimat template resmi.
 *  - Order hanya untuk pelanggan yang sedang login (scoped ke customer_id).
 *  - Stok berasal dari inventories.quantity_on_hand (unsigned, tidak bisa negatif).
 */
class ChatbotToolService
{
    /** @return array<string, mixed> */
    public function searchProducts(?string $query = null, ?string $categorySlug = null, ?int $limit = 5): array
    {
        $limit = max(1, min($limit ?? 5, 10));

        $products = Product::query()
            ->public()
            ->with(['variants.inventory', 'category', 'brand'])
            ->when($query, fn ($q) => $q->where(function ($q) use ($query) {
                $like = '%'.addcslashes($query, '%_\\').'%';
                $q->where('name', 'like', $like)
                    ->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', $like));
            }))
            ->when($categorySlug, fn ($q) => $q->whereHas('category', fn ($c) => $c->where('slug', $categorySlug)))
            ->take($limit)
            ->get();

        if ($products->isEmpty()) {
            return ['status' => 'not_found', 'products' => []];
        }

        return [
            'status' => 'ok',
            'products' => $products->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'price_from' => $this->priceFrom($p),
                'category' => $p->category?->name,
                'brand' => $p->brand?->name,
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function getProductDetail(int|string $identifier): array
    {
        $product = Product::query()->public()
            ->with(['variants.inventory', 'category', 'brand'])
            ->where(function ($q) use ($identifier) {
                $q->where('id', $identifier)->orWhere('slug', $identifier);
            })
            ->first();

        if (! $product) {
            return ['status' => 'not_found'];
        }

        return [
            'status' => 'ok',
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'price_from' => $this->priceFrom($product),
            'description' => mb_substr(strip_tags((string) ($product->description ?? '')), 0, 300),
            'category' => $product->category?->name,
            'brand' => $product->brand?->name,
            'variants' => $product->variants->map(fn (ProductVariant $v) => [
                'sku' => $v->sku,
                'size' => $v->size,
                'color' => $v->color,
                'price' => Money::rupiahFromAmount($v->price),
                'stock' => max(0, (int) ($v->inventory?->quantity_on_hand ?? 0)),
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function checkProductStock(int|string $productId, ?string $size = null, ?string $color = null): array
    {
        $product = Product::query()->public()
            ->with(['variants.inventory'])
            ->where(function ($q) use ($productId) {
                $q->where('id', $productId)->orWhere('slug', $productId);
            })
            ->first();

        if (! $product) {
            return ['status' => 'not_found'];
        }

        $variants = $product->variants
            ->filter(fn (ProductVariant $v) => $v->is_active !== false)
            ->when($size, fn ($c) => $c->filter(fn ($v) => strcasecmp((string) $v->size, (string) $size) === 0))
            ->when($color, fn ($c) => $c->filter(fn ($v) => strcasecmp((string) $v->color, (string) $color) === 0));

        if ($variants->isEmpty()) {
            return ['status' => 'variant_not_found', 'product' => $product->name];
        }

        $variants = $variants->map(fn (ProductVariant $v) => [
            'size' => $v->size,
            'color' => $v->color,
            'stock' => max(0, (int) ($v->inventory?->quantity_on_hand ?? 0)),
        ])->values()->all();

        $available = collect($variants)->sum('stock');

        return [
            'status' => $available > 0 ? 'ok' : 'out_of_stock',
            'product' => $product->name,
            'total_available' => $available,
            'variants' => $variants,
        ];
    }

    /** @return array<string, mixed> */
    public function getProductVariants(int|string $productId): array
    {
        $product = Product::query()->public()->with('variants')->where(function ($q) use ($productId) {
            $q->where('id', $productId)->orWhere('slug', $productId);
        })->first();

        if (! $product) {
            return ['status' => 'not_found'];
        }

        return [
            'status' => 'ok',
            'variants' => $product->variants->map(fn (ProductVariant $v) => [
                'size' => $v->size,
                'color' => $v->color,
                'sku' => $v->sku,
            ])->all(),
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
        $brands = \App\Models\Brand::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['name', 'slug'])
            ->map(fn ($b) => ['name' => $b->name, 'slug' => $b->slug])
            ->all();

        return ['status' => 'ok', 'brands' => $brands];
    }

    /** @return array<string, mixed> */
    public function getBranchInformation(): array
    {
        $branches = Branch::query()->get()->map(fn (Branch $b) => [
            'name' => $b->name,
            'address' => $b->address ?? null,
            'phone' => $b->phone ?? null,
            'opening_hours' => $b->opening_hours ?? null,
        ])->all();

        return ['status' => 'ok', 'branches' => $branches];
    }

    /** @return array<string, mixed> */
    public function getShippingInformation(): array
    {
        return [
            'status' => 'ok',
            'information' => 'Pengiriman tersedia ke seluruh Indonesia dengan pilihan kurir. Estimasi ongkir dihitung saat checkout berdasarkan alamat.',
            'couriers' => ['JNE', 'J&T', 'SiCepat', 'AnterAja', 'Instant Planet Shoes'],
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
     * @return array<string, callable>
     */
    public function registry(Customer $customer): array
    {
        return [
            'search_products' => fn (array $args) => $this->searchProducts($args['query'] ?? null, $args['category'] ?? null, $args['limit'] ?? null),
            'get_product_detail' => fn (array $args) => $this->getProductDetail($args['product_id'] ?? ''),
            'check_product_stock' => fn (array $args) => $this->checkProductStock($args['product_id'] ?? '', $args['size'] ?? null, $args['color'] ?? null),
            'get_product_variants' => fn (array $args) => $this->getProductVariants($args['product_id'] ?? ''),
            'get_categories' => fn (array $args) => $this->getCategories(),
            'get_brands' => fn (array $args) => $this->getBrands(),
            'get_branch_information' => fn (array $args) => $this->getBranchInformation(),
            'get_shipping_information' => fn (array $args) => $this->getShippingInformation(),
            'get_payment_information' => fn (array $args) => $this->getPaymentInformation(),
            'get_customer_order_status' => fn (array $args) => $this->getCustomerOrderStatus($customer, $args['order_number'] ?? null),
        ];
    }

    /** Harga terendah dari semua varian aktif, atau "-" bila belum ada. */
    private function priceFrom(Product $product): ?string
    {
        $prices = $product->variants
            ->filter(fn (ProductVariant $v) => $v->is_active !== false)
            ->pluck('price')
            ->filter(fn ($p) => $p !== null);

        if ($prices->isEmpty()) {
            return null;
        }

        return Money::rupiahFromAmount($prices->min());
    }
}
