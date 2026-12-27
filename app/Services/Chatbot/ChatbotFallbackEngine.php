<?php

namespace App\Services\Chatbot;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Deterministic, database-backed answer engine for Planet AI.
 *
 * It is the source of truth for every factual answer (products, prices,
 * stock, variants, categories, brands, promotions, branches, shipping,
 * payment, membership). The external AI provider is ONLY allowed to rephrase
 * the facts this engine retrieved — never to invent them.
 *
 * Why this exists:
 *   - The chatbot must keep answering catalog questions even when Gemini,
 *     OpenAI, Claude or DeepSeek is down (or no API key is configured).
 *   - Prices, stock and product names must always come from the database.
 *
 * Every method returns a structured payload:
 *   [
 *     'intent'   => 'product_discovery' | 'product_recommendation' | ...,
 *     'handled'  => bool,            // true → a deterministic answer was built
 *     'text'     => string,          // the natural-language answer (Bahasa Indonesia)
 *     'products' => list<array>,     // product cards (id, name, url, price, ...)
 *     'facts'    => array,           // structured data for the AI to rephrase
 *     'ok'       => bool,            // false → DB/engine error
 *   ]
 */
class ChatbotFallbackEngine
{
    /** Maximum number of products returned per answer. */
    public const MAX_DISCOVERY = 10;

    public const MAX_RECOMMENDATION = 5;

    public function __construct(private readonly ChatbotToolService $tools) {}

    /**
     * Try to answer the user message deterministically.
     *
     * Returns ['handled' => false] when the message is general chit-chat that
     * the AI provider should handle instead.
     *
     * @return array{handled: bool, intent: ?string, text: ?string, products: list<array<string, mixed>>, facts: array<string, mixed>, ok: bool}
     */
    public function answer(string $message, ?string $page = null): array
    {
        try {
            $intent = $this->detectIntent($message);
        } catch (\Throwable) {
            // Even intent detection must never crash the endpoint.
            return $this->error();
        }

        if ($intent === null) {
            return ['handled' => false, 'intent' => null, 'text' => null, 'products' => [], 'facts' => [], 'ok' => true];
        }

        try {
            return match ($intent) {
                'product_discovery' => $this->productDiscovery($message),
                'product_recommendation' => $this->productRecommendation($message),
                'product_search' => $this->productSearch($message),
                'product_detail' => $this->productDetail($message),
                'product_price' => $this->productPrice($message),
                'product_stock' => $this->productStock($message),
                'product_variant' => $this->productVariant($message),
                'category_search' => $this->categorySearch($message),
                'brand_search' => $this->brandSearch($message),
                'promotion_search' => $this->promotionSearch(),
                'branch_information' => $this->branchInformation(),
                'shipping_information' => $this->shippingInformation(),
                'payment_information' => $this->paymentInformation(),
                'membership_information' => $this->membershipInformation(),
                default => ['handled' => false, 'intent' => $intent, 'text' => null, 'products' => [], 'facts' => [], 'ok' => true],
            };
        } catch (\Throwable $exception) {
            report($exception);

            return $this->error();
        }
    }

    /**
     * Deterministic intent routing. Returns null when the message is not a
     * catalog/service question (chit-chat handled by the AI).
     */
    public function detectIntent(string $message): ?string
    {
        $text = Str::lower(trim($message));

        if ($text === '') {
            return null;
        }

        // "halaman 2" alone should continue the catalog listing.
        if (preg_match('/^\s*halaman\s+\d+\s*$/i', $text)) {
            return 'product_discovery';
        }

        $hasProduct = $this->containsAny($text, [
            'produk', 'sepatu', 'sandal', 'kaos', 'jersey', 'aksesoris', 'sneakers', 'sneaker',
            'shoes', 'katalog', 'model', 'barang',
        ]);
        $hasPrice = $this->containsAny($text, ['harga', 'berapa', 'termurah', 'mahal', 'budget', 'bawah', 'dibawah', 'di bawah', 'murah']);
        $hasStock = $this->containsAny($text, ['stok', 'stock', 'ready', 'tersedia', 'ada ukuran', 'ukuran', 'size']);
        $hasVariant = $this->containsAny($text, ['ukuran', 'size', 'warna', 'varian', 'variant']);
        $hasPromo = $this->containsAny($text, ['promo', 'diskon', 'voucher', 'potongan', 'sale', 'discount']);
        $hasBranch = $this->containsAny($text, ['cabang', 'toko', 'lokasi', 'alamat', 'store', 'outlet']);
        $hasShipping = $this->containsAny($text, ['ongkir', 'pengiriman', 'kirim', 'kurir', 'shipping', 'ekspedisi']);
        $hasPayment = $this->containsAny($text, ['pembayaran', 'bayar', 'payment', 'transfer', 'qris', 'virtual account', 'metode bayar'])
            || (bool) preg_match('/\bva\b/', $text);
        $hasMembership = $this->containsAny($text, ['member', 'membership', 'poin', 'loyalty', 'benefit']);
        $wantsRecommendation = $this->containsAny($text, ['rekomendasi', 'saran', 'terbaik', 'bagus', 'cocok', 'pilih', 'pilihan', 'untuk', 'buat']);
        $wantsDiscovery = $this->containsAny($text, ['apa saja', 'apa aja', 'daftar', 'list', 'semua produk', 'seluruh', 'katalog', 'tersedia apa', 'yang tersedia', 'ada apa']);
        $wantsCategory = $this->containsAny($text, ['kategori', 'category', 'jenis']);
        $wantsBrand = $this->containsAny($text, ['brand', 'merek']);
        $hasSize = (bool) preg_match('/\b(3[5-9]|4[0-9]|5[0-9])\b/', $text);

        // Explicit precedence order: specific → general.

        // Promotion questions are distinct from catalog questions.
        if ($hasPromo && ! $hasProduct) {
            return 'promotion_search';
        }

        // Branch / store location.
        if ($hasBranch) {
            return 'branch_information';
        }

        // Shipping.
        if ($hasShipping) {
            return 'shipping_information';
        }

        // Payment methods.
        if ($hasPayment) {
            return 'payment_information';
        }

        // Membership.
        if ($hasMembership) {
            return 'membership_information';
        }

        // "kategori apa saja" / "brand apa saja" → list the taxonomy, but only
        // when no specific product/price/size question is attached.
        if ($wantsCategory && ! $hasPrice && ! $hasStock && ! $hasSize && ! $hasPromo) {
            return 'category_search';
        }

        if ($wantsBrand && ! $hasPrice && ! $hasStock && ! $hasSize && ! $hasPromo) {
            return 'brand_search';
        }

        // Size/variant questions: "ada ukuran 42?", "ukuran apa saja",
        // "sepatu puma ukuran 42 ada?".
        if ($hasSize) {
            return 'product_stock';
        }

        if ($hasVariant && ! $hasProduct) {
            return 'product_variant';
        }

        if ($hasVariant && $hasProduct) {
            return $hasStock ? 'product_stock' : 'product_variant';
        }

        // Product-related intents.
        if ($hasProduct || $hasPromo || $hasPrice) {
            if ($wantsDiscovery && ! $hasPrice) {
                return 'product_discovery';
            }

            if ($wantsRecommendation && ! $wantsDiscovery) {
                return 'product_recommendation';
            }

            if ($hasPrice && ! $hasStock) {
                return 'product_price';
            }

            if ($hasStock) {
                return 'product_stock';
            }

            return 'product_search';
        }

        return null;
    }

    // ---------------------------------------------------------------------
    // Intent handlers
    // ---------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function productDiscovery(string $message): array
    {
        $page = $this->extractPageNumber($message);
        $perPage = self::MAX_DISCOVERY;
        $offset = ($page - 1) * $perPage;

        $baseQuery = Product::query()->public()
            ->with(['variants.inventory', 'category', 'brand', 'images']);

        $total = (clone $baseQuery)->count();
        $products = (clone $baseQuery)->orderBy('id')->skip($offset)->take($perPage)->get();

        if ($total === 0) {
            return [
                'handled' => true,
                'intent' => 'product_discovery',
                'text' => 'Belum ada produk yang tersedia di katalog Planet Shoes saat ini.',
                'products' => [],
                'facts' => ['total' => 0, 'page' => $page],
                'ok' => true,
            ];
        }

        $cards = $this->cards($products);
        $lines = $this->formatProductList($cards);

        $totalPages = max(1, (int) ceil($total / $perPage));

        if ($page > $totalPages) {
            return [
                'handled' => true,
                'intent' => 'product_discovery',
                'text' => 'Halaman '.$page.' tidak tersedia. Katalog Planet Shoes memiliki '
                    .$total.' produk ('.$totalPages.' halaman). Ketik "halaman 1" untuk mulai dari awal.',
                'products' => [],
                'facts' => ['total' => $total, 'page' => $page, 'total_pages' => $totalPages],
                'ok' => true,
            ];
        }

        $header = 'Halo! Berikut beberapa produk yang tersedia di Planet Shoes:';
        $text = $header."\n\n".$lines;

        if ($totalPages > 1) {
            $text .= "\n\nMenampilkan halaman {$page} dari {$totalPages} ({$total} produk). "
                .($page < $totalPages ? 'Ketik "halaman '.($page + 1).'" untuk melihat produk berikutnya. ' : '')
                .'Atau sebutkan kategori/brand yang kamu cari.';
        } else {
            $text .= "\n\nMau mencari berdasarkan kategori atau brand tertentu?";
        }

        return [
            'handled' => true,
            'intent' => 'product_discovery',
            'text' => $text,
            'products' => $cards,
            'facts' => ['total' => $total, 'page' => $page, 'total_pages' => $totalPages],
            'ok' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function productRecommendation(string $message): array
    {
        $text = Str::lower($message);

        // Detect an activity / sport keyword and map it to category candidates.
        $activity = $this->detectActivity($text);

        $products = $this->productsForActivity($activity);

        if ($products->isEmpty() && $activity !== null) {
            // Fallback: try the alternative category (e.g. sepakbola → futsal).
            $alternative = $this->alternativeActivity($activity);
            if ($alternative !== null) {
                $altProducts = $this->productsForActivity($alternative);
                if ($altProducts->isNotEmpty()) {
                    $cards = $this->cards($altProducts->take(self::MAX_RECOMMENDATION));
                    $text = "Untuk ".$this->activityLabel($activity)." belum ada produk yang cocok di katalog Planet Shoes.\n\n"
                        ."Sebagai alternatif, berikut produk ".$this->activityLabel($alternative)
                        ." yang tersedia (bukan ".$this->activityLabel($activity).", tetapi serupa):\n\n"
                        .$this->formatProductList($cards)
                        ."\n\nSaya memilih berdasarkan kategori dan ketersediaan stok.";

                    return [
                        'handled' => true,
                        'intent' => 'product_recommendation',
                        'text' => $text,
                        'products' => $cards,
                        'facts' => ['activity' => $activity, 'alternative' => $alternative],
                        'ok' => true,
                    ];
                }
            }

            return [
                'handled' => true,
                'intent' => 'product_recommendation',
                'text' => 'Saat ini belum ada produk untuk '.$this->activityLabel($activity)
                    .' di katalog Planet Shoes. Coba cek katalog lengkap di /katalog atau tanyakan kategori lain.',
                'products' => [],
                'facts' => ['activity' => $activity],
                'ok' => true,
            ];
        }

        if ($products->isEmpty()) {
            // No activity detected — fall back to general catalog discovery.
            return $this->productDiscovery($message);
        }

        $cards = $this->cards($products->take(self::MAX_RECOMMENDATION));

        $text = "Untuk ".$this->activityLabel($activity).", berikut pilihan yang ditemukan di katalog Planet Shoes:\n\n"
            .$this->formatProductList($cards)
            ."\n\nSaya memilih berdasarkan kategori dan ketersediaan stok.";

        return [
            'handled' => true,
            'intent' => 'product_recommendation',
            'text' => $text,
            'products' => $cards,
            'facts' => ['activity' => $activity],
            'ok' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function productSearch(string $message): array
    {
        // Strip filler words to obtain a search keyword.
        $keyword = $this->extractKeyword($message);

        $products = Product::query()->public()
            ->with(['variants.inventory', 'category', 'brand', 'images'])
            ->when($keyword !== null, function ($query) use ($keyword) {
                $like = '%'.addcslashes($keyword, '%_\\').'%';
                $query->where(function ($q) use ($like) {
                    $q->where('name', 'like', $like)
                        ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', $like)->orWhere('slug', 'like', $like))
                        ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $like)->orWhere('slug', 'like', $like));
                });
            })
            ->orderBy('id')
            ->take(self::MAX_DISCOVERY)
            ->get();

        if ($products->isEmpty()) {
            return [
                'handled' => true,
                'intent' => 'product_search',
                'text' => 'Saya belum menemukan produk yang cocok dengan pencarian tersebut di katalog Planet Shoes.'
                    .($keyword ? ' Coba kata kunci lain, misalnya nama brand, kategori, atau nama produk.' : ''),
                'products' => [],
                'facts' => ['keyword' => $keyword],
                'ok' => true,
            ];
        }

        $cards = $this->cards($products);

        return [
            'handled' => true,
            'intent' => 'product_search',
            'text' => 'Berikut produk yang cocok di katalog Planet Shoes:'
                .($keyword ? ' (kata kunci: '.$keyword.')' : '')."\n\n".$this->formatProductList($cards),
            'products' => $cards,
            'facts' => ['keyword' => $keyword],
            'ok' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function productDetail(string $message): array
    {
        $keyword = $this->extractKeyword($message);
        $product = $keyword ? $this->findProduct($keyword) : null;

        if (! $product) {
            return [
                'handled' => true,
                'intent' => 'product_detail',
                'text' => 'Saya belum menemukan produk tersebut di katalog Planet Shoes.',
                'products' => [],
                'facts' => ['keyword' => $keyword],
                'ok' => true,
            ];
        }

        $card = $this->card($product);
        $variants = $product->variants
            ->filter(fn (ProductVariant $v) => $v->is_active !== false)
            ->map(fn (ProductVariant $v) => $this->variantLine($v))
            ->filter()
            ->values()
            ->all();

        $lines = [
            $product->name.($product->brand ? ' — '.$product->brand->name : ''),
            'Kategori: '.($product->category?->name ?? '-'),
            'Harga mulai: '.($card['price'] ?? 'Belum tersedia'),
            'Stok: '.($card['stock_label'] ?? 'Belum tersedia'),
        ];
        if ($variants !== []) {
            $lines[] = "Varian tersedia:\n- ".implode("\n- ", $variants);
        }
        $lines[] = 'Lihat produk: '.$card['url'];

        return [
            'handled' => true,
            'intent' => 'product_detail',
            'text' => implode("\n", $lines),
            'products' => [$card],
            'facts' => ['product_id' => $product->id],
            'ok' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function productPrice(string $message): array
    {
        $text = Str::lower($message);

        // Parse "di bawah Rp500.000" / "bawah 500rb" / "budget 300000".
        $maxCents = $this->parseBudget($text);

        $query = Product::query()->public()->with(['variants.inventory', 'category', 'brand', 'images']);
        $products = $query->get()->filter(function (Product $p) use ($maxCents) {
            $price = $this->minPriceCents($p);

            return $price !== null && ($maxCents === null || $price <= $maxCents);
        })->sortBy(fn (Product $p) => $this->minPriceCents($p) ?? PHP_INT_MAX)->take(self::MAX_DISCOVERY)->values();

        if ($products->isEmpty()) {
            return [
                'handled' => true,
                'intent' => 'product_price',
                'text' => 'Belum ada produk dengan harga yang sesuai pencarian tersebut di katalog Planet Shoes.',
                'products' => [],
                'facts' => ['max_cents' => $maxCents],
                'ok' => true,
            ];
        }

        $cards = $this->cards($products);

        $prefix = $maxCents !== null
            ? 'Berikut produk dengan harga di bawah '.Money::rupiah($maxCents).':'
            : 'Berikut produk beserta harganya di Planet Shoes:';

        return [
            'handled' => true,
            'intent' => 'product_price',
            'text' => $prefix."\n\n".$this->formatProductList($cards),
            'products' => $cards,
            'facts' => ['max_cents' => $maxCents],
            'ok' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function productStock(string $message): array
    {
        $text = Str::lower($message);

        // Extract a size (e.g. "ukuran 42").
        $size = null;
        if (preg_match('/\b(3[5-9]|4[0-9]|5[0-9])\b/', $text, $match)) {
            $size = $match[1];
        }

        $keyword = $this->extractKeyword($message);

        $products = Product::query()->public()
            ->with(['variants.inventory', 'category', 'brand', 'images'])
            ->when($keyword !== null, function ($query) use ($keyword) {
                $like = '%'.addcslashes($keyword, '%_\\').'%';
                $query->where(function ($q) use ($like) {
                    $q->where('name', 'like', $like)
                        ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', $like)->orWhere('slug', 'like', $like))
                        ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $like)->orWhere('slug', 'like', $like));
                });
            })
            ->take(self::MAX_DISCOVERY)
            ->get();

        if ($products->isEmpty()) {
            return [
                'handled' => true,
                'intent' => 'product_stock',
                'text' => 'Saya belum menemukan produk tersebut di katalog Planet Shoes.',
                'products' => [],
                'facts' => ['size' => $size, 'keyword' => $keyword],
                'ok' => true,
            ];
        }

        $lines = [];
        $cards = [];

        foreach ($products as $product) {
            $variants = $product->variants->filter(fn (ProductVariant $v) => $v->is_active !== false);
            if ($size !== null) {
                $variants = $variants->filter(fn (ProductVariant $v) => (string) $v->size === $size);
            }

            $available = $variants->sum(fn (ProductVariant $v) => max(0, (int) ($v->inventory?->quantity_on_hand ?? 0)));

            $card = $this->card($product);
            $card['stock_label'] = $available > 0 ? 'Tersedia' : 'Stok habis';
            $card['in_stock'] = $available > 0;
            $cards[] = $card;

            $sizeNote = $size !== null ? ' ukuran '.$size : '';
            $lines[] = sprintf(
                '- %s%s: %s (%d tersedia) · %s',
                $product->name,
                $sizeNote,
                $available > 0 ? 'Tersedia' : 'Stok habis',
                $available,
                $card['url']
            );
        }

        return [
            'handled' => true,
            'intent' => 'product_stock',
            'text' => ($size !== null ? 'Cek stok ukuran '.$size.":\n" : "Status stok produk:\n").implode("\n", $lines),
            'products' => $cards,
            'facts' => ['size' => $size, 'keyword' => $keyword],
            'ok' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function productVariant(string $message): array
    {
        $keyword = $this->extractKeyword($message);
        $product = $keyword ? $this->findProduct($keyword) : null;

        if (! $product) {
            // No specific product → list all available sizes across the catalog.
            $sizes = ProductVariant::query()
                ->where('is_active', true)
                ->whereHas('product', fn ($q) => $q->public())
                ->pluck('size')
                ->filter()
                ->unique()
                ->sort()
                ->values()
                ->all();

            return [
                'handled' => true,
                'intent' => 'product_variant',
                'text' => $sizes !== []
                    ? 'Ukuran yang tersedia di katalog Planet Shoes: '.implode(', ', $sizes).'. Sebutkan nama produk untuk melihat varian lengkapnya.'
                    : 'Data ukuran belum tersedia.',
                'products' => [],
                'facts' => ['sizes' => $sizes],
                'ok' => true,
            ];
        }

        $variants = $product->variants->filter(fn (ProductVariant $v) => $v->is_active !== false)
            ->map(fn (ProductVariant $v) => $this->variantLine($v))
            ->filter()
            ->values()
            ->all();

        return [
            'handled' => true,
            'intent' => 'product_variant',
            'text' => $variants !== []
                ? "Varian {$product->name}:\n- ".implode("\n- ", $variants)
                : 'Data varian untuk '.$product->name.' belum tersedia.',
            'products' => [$this->card($product)],
            'facts' => ['product_id' => $product->id],
            'ok' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function categorySearch(string $message): array
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->map(fn (Category $c) => ['name' => $c->name, 'slug' => $c->slug])
            ->all();

        if ($categories === []) {
            return [
                'handled' => true,
                'intent' => 'category_search',
                'text' => 'Data kategori belum tersedia.',
                'products' => [],
                'facts' => ['categories' => []],
                'ok' => true,
            ];
        }

        return [
            'handled' => true,
            'intent' => 'category_search',
            'text' => 'Kategori yang tersedia di Planet Shoes: '
                .implode(', ', array_map(fn ($c) => $c['name'], $categories))
                .'. Sebutkan kategori yang ingin dilihat produknya.',
            'products' => [],
            'facts' => ['categories' => $categories],
            'ok' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function brandSearch(string $message): array
    {
        $brands = Brand::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['name', 'slug'])
            ->map(fn (Brand $b) => ['name' => $b->name, 'slug' => $b->slug])
            ->all();

        if ($brands === []) {
            return [
                'handled' => true,
                'intent' => 'brand_search',
                'text' => 'Data brand belum tersedia.',
                'products' => [],
                'facts' => ['brands' => []],
                'ok' => true,
            ];
        }

        // If a specific brand was mentioned, list its products too.
        $text = Str::lower($message);
        $mentioned = collect($brands)->first(fn ($b) => str_contains($text, Str::lower($b['name'])));

        if ($mentioned) {
            $products = Product::query()->public()
                ->with(['variants.inventory', 'category', 'brand', 'images'])
                ->whereHas('brand', fn ($q) => $q->where('slug', $mentioned['slug']))
                ->orderBy('id')
                ->take(self::MAX_DISCOVERY)
                ->get();

            $cards = $this->cards($products);

            return [
                'handled' => true,
                'intent' => 'brand_search',
                'text' => $cards !== []
                    ? 'Produk brand '.$mentioned['name'].":\n\n".$this->formatProductList($cards)
                    : 'Belum ada produk dari brand '.$mentioned['name'].' di katalog.',
                'products' => $cards,
                'facts' => ['brand' => $mentioned],
                'ok' => true,
            ];
        }

        return [
            'handled' => true,
            'intent' => 'brand_search',
            'text' => 'Brand yang tersedia di Planet Shoes: '.implode(', ', array_map(fn ($b) => $b['name'], $brands)).'.',
            'products' => [],
            'facts' => ['brands' => $brands],
            'ok' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function promotionSearch(): array
    {
        $result = $this->tools->getActivePromotions();

        if (($result['status'] ?? '') !== 'ok' || empty($result['promotions'])) {
            return [
                'handled' => true,
                'intent' => 'promotion_search',
                'text' => 'Saat ini belum ada promo aktif di Planet Shoes.',
                'products' => [],
                'facts' => ['promotions' => []],
                'ok' => true,
            ];
        }

        $lines = collect($result['promotions'])->map(fn ($p) => sprintf(
            '- %s (%s) — diskon %s, min. belanja %s%s',
            $p['name'],
            $p['code'],
            $p['discount'],
            $p['minimum_purchase'],
            ! empty($p['ends_at']) ? ', berlaku hingga '.$p['ends_at'] : ''
        ))->implode("\n");

        return [
            'handled' => true,
            'intent' => 'promotion_search',
            'text' => "Promo yang sedang aktif di Planet Shoes:\n".$lines,
            'products' => [],
            'facts' => ['promotions' => $result['promotions']],
            'ok' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function branchInformation(): array
    {
        $result = $this->tools->getBranchInformation();
        $branches = $result['branches'] ?? [];

        if ($branches === []) {
            return [
                'handled' => true,
                'intent' => 'branch_information',
                'text' => 'Data cabang belum tersedia saat ini.',
                'products' => [],
                'facts' => ['branches' => []],
                'ok' => true,
            ];
        }

        $lines = collect($branches)->map(function ($b) {
            $parts = array_filter([
                $b['name'],
                $b['address'] ?? null,
                ! empty($b['phone']) ? 'Telp: '.$b['phone'] : null,
                ! empty($b['opening_hours']) ? 'Jam: '.$b['opening_hours'] : null,
            ]);

            return '- '.implode(' · ', $parts);
        })->implode("\n");

        return [
            'handled' => true,
            'intent' => 'branch_information',
            'text' => "Lokasi cabang Planet Shoes:\n".$lines,
            'products' => [],
            'facts' => ['branches' => $branches],
            'ok' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function shippingInformation(): array
    {
        $result = $this->tools->getShippingInformation();

        return [
            'handled' => true,
            'intent' => 'shipping_information',
            'text' => ($result['information'] ?? 'Informasi pengiriman belum tersedia.')
                .(! empty($result['couriers']) ? "\nKurir: ".implode(', ', $result['couriers']) : ''),
            'products' => [],
            'facts' => $result,
            'ok' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function paymentInformation(): array
    {
        $result = $this->tools->getPaymentInformation();
        $methods = $result['methods'] ?? [];

        return [
            'handled' => true,
            'intent' => 'payment_information',
            'text' => $methods !== []
                ? 'Metode pembayaran yang tersedia di Planet Shoes: '.implode(', ', $methods).'.'
                : 'Metode pembayaran belum tersedia saat ini.',
            'products' => [],
            'facts' => ['methods' => $methods],
            'ok' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function membershipInformation(): array
    {
        return [
            'handled' => true,
            'intent' => 'membership_information',
            'text' => 'Program membership Planet Shoes dapat diikuti melalui halaman akun Anda (menu "Daftar Member"). '
                .'Anggota mendapatkan keuntungan seperti diskon dan promo khusus member. '
                .'Silakan buka halaman /akun untuk mendaftar atau melihat status keanggotaan.',
            'products' => [],
            'facts' => [],
            'ok' => true,
        ];
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    private function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function extractPageNumber(string $message): int
    {
        if (preg_match('/halaman\s+(\d+)/i', $message, $m)) {
            return max(1, (int) $m[1]);
        }

        return 1;
    }

    /** Parse a budget ceiling from text like "di bawah Rp500.000" or "budget 500rb". */
    private function parseBudget(string $text): ?int
    {
        // Rp500.000 / Rp 500.000 / 500000
        if (preg_match('/rp\.?\s*([0-9][0-9\.]*)/i', $text, $m)) {
            $digits = str_replace('.', '', $m[1]);
            $amount = (int) $digits;
            if ($amount >= 1000) {
                return $amount * 100;
            }
        }

        // 500rb / 500 ribu / 1,5 juta
        if (preg_match('/(\d+)\s*(rb|ribu|k)\b/i', $text, $m)) {
            return (int) $m[1] * 1000 * 100;
        }
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(jt|juta)\b/i', $text, $m)) {
            return (int) round((float) str_replace(',', '.', $m[1]) * 1000000 * 100);
        }

        return null;
    }

    private function detectActivity(string $text): ?string
    {
        $map = [
            'sepakbola' => ['sepakbola', 'sepak bola', 'football', 'soccer', 'bola'],
            'futsal' => ['futsal'],
            'running' => ['running', 'lari', 'jogging', 'marathon', 'maraton'],
            'basket' => ['basket', 'basketball'],
            'badminton' => ['badminton', 'bulutangkis'],
            'training' => ['training', 'latihan', 'gym', 'fitness'],
            'voli' => ['voli', 'volleyball'],
            'sandal' => ['sandal'],
        ];

        foreach ($map as $activity => $keywords) {
            if ($this->containsAny($text, $keywords)) {
                return $activity;
            }
        }

        return null;
    }

    private function alternativeActivity(string $activity): ?string
    {
        return match ($activity) {
            'sepakbola' => 'futsal',
            'futsal' => 'sepakbola',
            'running' => 'training',
            'basket' => 'training',
            'badminton' => 'training',
            default => null,
        };
    }

    private function activityLabel(string $activity): string
    {
        return match ($activity) {
            'sepakbola' => 'sepakbola',
            'futsal' => 'futsal',
            'running' => 'running',
            'basket' => 'basket',
            'badminton' => 'badminton',
            'training' => 'training',
            'voli' => 'voli',
            'sandal' => 'sandal',
            default => $activity,
        };
    }

    /**
     * Find products whose category (or name) relates to the activity.
     *
     * @return Collection<int, Product>
     */
    private function productsForActivity(?string $activity): Collection
    {
        if ($activity === null) {
            return collect();
        }

        $keywords = match ($activity) {
            'sepakbola' => ['sepakbola', 'sepak bola', 'football', 'soccer'],
            'futsal' => ['futsal'],
            'running' => ['running', 'lari'],
            'basket' => ['basket'],
            'badminton' => ['badminton', 'bulutangkis'],
            'training' => ['training', 'latihan'],
            'voli' => ['voli'],
            'sandal' => ['sandal'],
            default => [$activity],
        };

        $products = Product::query()->public()
            ->with(['variants.inventory', 'category', 'brand', 'images'])
            ->get()
            ->filter(function (Product $product) use ($keywords) {
                $haystack = Str::lower(implode(' ', array_filter([
                    $product->category?->name,
                    $product->category?->slug,
                    $product->name,
                ])));

                foreach ($keywords as $keyword) {
                    if (str_contains($haystack, $keyword)) {
                        return true;
                    }
                }

                return false;
            })
            ->sortByDesc(fn (Product $product) => $this->relevanceScore($product))
            ->values();

        return $products;
    }

    /** Relevance: category match + in-stock + complete data. */
    private function relevanceScore(Product $product): int
    {
        $score = 0;

        $stock = $product->variants
            ->filter(fn (ProductVariant $v) => $v->is_active !== false)
            ->sum(fn (ProductVariant $v) => max(0, (int) ($v->inventory?->quantity_on_hand ?? 0)));

        if ($stock > 0) {
            $score += 5;
        }
        if ($product->brand !== null) {
            $score += 2;
        }
        if ($this->minPriceCents($product) !== null) {
            $score += 2;
        }
        if ($product->category !== null) {
            $score += 1;
        }

        return $score;
    }

    private function minPriceCents(Product $product): ?int
    {
        $prices = $product->variants
            ->filter(fn (ProductVariant $v) => $v->is_active !== false)
            ->pluck('price')
            ->filter(fn ($p) => $p !== null);

        if ($prices->isEmpty()) {
            return null;
        }

        return Money::toCents($prices->min());
    }

    /** @return array<string, mixed> */
    private function card(Product $product): array
    {
        $activeVariants = $product->variants->filter(fn (ProductVariant $v) => $v->is_active !== false);
        $prices = $activeVariants->pluck('price')->filter(fn ($p) => $p !== null);
        $stock = $activeVariants->sum(fn (ProductVariant $v) => max(0, (int) ($v->inventory?->quantity_on_hand ?? 0)));

        return [
            'id' => $product->id,
            'name' => $product->name,
            'brand' => $product->brand?->name,
            'category' => $product->category?->name,
            'url' => route('product', $product->slug),
            'price' => $prices->isNotEmpty() ? Money::rupiahFromAmount($prices->min()) : null,
            'image' => $product->storefront_thumbnail,
            'in_stock' => $stock > 0,
            'stock_label' => $stock > 0 ? 'Tersedia' : 'Stok habis',
        ];
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return list<array<string, mixed>>
     */
    private function cards(Collection $products): array
    {
        return $products->map(fn (Product $p) => $this->card($p))->values()->all();
    }

    /** @param list<array<string, mixed>> $cards */
    private function formatProductList(array $cards): string
    {
        $lines = [];

        foreach ($cards as $index => $card) {
            $lines[] = sprintf(
                "%d. %s\n   Brand: %s\n   Kategori: %s\n   Harga: %s\n   Stok: %s\n   Lihat produk: %s",
                $index + 1,
                $card['name'],
                $card['brand'] ?? '-',
                $card['category'] ?? '-',
                $card['price'] ?? 'Belum tersedia',
                $card['stock_label'] ?? ($card['in_stock'] ? 'Tersedia' : 'Stok habis'),
                $card['url']
            );
        }

        return implode("\n\n", $lines);
    }

    private function variantLine(ProductVariant $variant): ?string
    {
        $stock = max(0, (int) ($variant->inventory?->quantity_on_hand ?? 0));
        $price = $variant->price !== null ? Money::rupiahFromAmount($variant->price) : null;

        return sprintf(
            'Ukuran %s%s — %s (%s)',
            $variant->size ?? '-',
            $variant->color ? ' · '.$variant->color : '',
            $price ?? 'Harga belum tersedia',
            $stock > 0 ? 'stok '.$stock : 'stok habis'
        );
    }

    private function findProduct(string $keyword): ?Product
    {
        $like = '%'.addcslashes($keyword, '%_\\').'%';

        return Product::query()->public()
            ->with(['variants.inventory', 'category', 'brand', 'images'])
            ->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)
                    ->orWhere('slug', 'like', $like)
                    ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', $like));
            })
            ->first();
    }

    /** Strip filler words from the message to get a search keyword. */
    private function extractKeyword(string $message): ?string
    {
        $stop = [
            'tampilkan', 'produk', 'sepatu', 'ada', 'yang', 'saja', 'apa', 'apakah', 'saya', 'mau',
            'cari', 'carikan', 'tolong', 'dong', 'kak', 'min', 'harga', 'berapa', 'stok', 'cek',
            'ukuran', 'size', 'warna', 'varian', 'variant', 'di', 'bawah', 'dibawah', 'bawah',
            'tersedia', 'ready', 'saja', 'aja', 'brand', 'merek', 'kategori', 'jenis', 'semua',
            'list', 'daftar', 'katalog', 'rekomendasi', 'saran', 'terbaik', 'bagus', 'cocok',
            'untuk', 'buat', 'dan', 'atau', 'ini', 'itu', 'dari', 'ke', 'pada', 'bisa', 'boleh',
            'lihat', 'tampil', 'info', 'informasi', 'tentang', 'nya', 'kah', 'ya', 'sih', 'deh',
        ];

        $tokens = preg_split('/[^\p{L}\p{N}]+/u', Str::lower($message)) ?: [];
        $tokens = array_values(array_filter($tokens, function ($t) use ($stop) {
            return $t !== '' && mb_strlen($t) >= 3 && ! in_array($t, $stop, true);
        }));

        if ($tokens === []) {
            return null;
        }

        // Prefer the longest token; also accept up to 2 tokens joined by space.
        return implode(' ', array_slice($tokens, 0, 2));
    }

    /** @return array<string, mixed> */
    private function error(): array
    {
        return [
            'handled' => true,
            'intent' => null,
            'text' => 'Maaf, layanan katalog Planet Shoes sedang mengalami kendala. Silakan coba beberapa saat lagi.',
            'products' => [],
            'facts' => [],
            'ok' => false,
        ];
    }
}
