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
    public function answer(string $message, ?string $page = null, ?array $context = null): array
    {
        try {
            $intent = $this->detectIntent($message, $context);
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
                'product_price' => $this->productPrice($message, $context),
                'product_stock' => $this->productStock($message, $context),
                'product_variant' => $this->productVariant($message, $context),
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
     *
     * Key improvements:
     * - "Cek stok" without product word → product_stock
     * - "berapa harganya" / "harga [brand]" → product_price with brand filter
     * - Size regex avoids matching on price numbers / phone numbers
     * - 'merk' normalized alongside 'brand'/'merek'
     * - Context-aware: last discussed product influences follow-up intents
     */
    public function detectIntent(string $message, ?array $context = null): ?string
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
        $wantsBrand = $this->containsAny($text, ['brand', 'merek', 'merk']);
        // Size detection: avoid matching on price numbers like "500.000", "Rp350.000",
        // phone numbers like "08981103354", or generic 3-digit sequences.
        // Only match standalone size numbers: 35-59 as whole words, e.g. "ukuran 42".
        // Negative lookbehind ensures we don't match the "50" inside "Rp500.000".
        $hasSize = (bool) preg_match('/(?<![0-9])(3[5-9]|4[0-9]|5[0-9])(?![0-9])/', $text);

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

        // Return/exchange/refund policy questions are knowledge-base content
        // (e.g. "Bagaimana cara tukar ukuran sepatu?"), not catalog lookups —
        // leave them to the AI + active knowledge entries.
        if ($this->containsAny($text, ['tukar', 'penukaran', 'retur', 'return', 'refund', 'klaim', 'garansi'])) {
            return null;
        }

        // "kategori apa saja" / "brand apa saja" → list the taxonomy, but only
        // when no specific product/price/size question is attached.
        if ($wantsCategory && ! $hasPrice && ! $hasStock && ! $hasSize && ! $hasPromo) {
            return 'category_search';
        }

        if ($wantsBrand && ! $hasPrice && ! $hasStock && ! $hasSize && ! $hasPromo) {
            return 'brand_search';
        }

        // Explicit price question that also names a size ("Berapa harga sepatu
        // Nike ukuran 42?") → product_price (which filters variants by size),
        // not product_stock.
        $explicitPrice = $this->containsAny($text, ['harga', 'termurah', 'mahal', 'budget', 'bawah', 'dibawah', 'di bawah', 'murah']);
        if ($hasSize && $explicitPrice) {
            return 'product_price';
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
            // A specific color ("sepatu Nike warna merah?") is an availability
            // question about that variant → product_stock (which filters by color).
            if ($hasStock || $this->extractColor($text) !== null) {
                return 'product_stock';
            }

            return 'product_variant';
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

        // "Cek stok" / "stock check" without explicit product word.
        // When text contains 'stok' but no product word, still treat as product_stock
        // so the engine can search by brand if present or list recent context.
        if ($hasStock && ! $hasProduct) {
            // If brand keyword present (brand/merek/merk), prefer brand_search;
            // otherwise product_stock will use the brand filter from context later.
            if ($wantsBrand) {
                return 'brand_search';
            }
            return 'product_stock';
        }

        // Follow-up context: "berapa harganya?" / "kalau ukuran 42?" after a prior
        // product answer. Only genuine follow-up questions (price/stock/size
        // words, no product noun) are steered — plain chit-chat ("halo", "makasih")
        // is still left to the AI.
        if ($context !== null && $this->extractLastProductIds($context) !== []) {
            $followUpPrice = $this->containsAny($text, ['harganya', 'harga', 'berapa']);
            $followUpStock = $this->containsAny($text, ['stoknya', 'stok', 'ready', 'tersedia', 'ada']);
            $followUpSize = (bool) preg_match('/(?<![0-9])(3[5-9]|4[0-9]|5[0-9])(?![0-9])/', $text);
            $followUpColor = $this->extractColor($text) !== null;

            if ($followUpPrice) {
                return 'product_price';
            }

            if ($followUpStock || $followUpSize || $followUpColor) {
                return 'product_stock';
            }
        }

        return null;
    }

    /** Extract product IDs from the last assistant message metadata. */
    private function extractLastProductIds(?array $context): array
    {
        if ($context === null || ! isset($context['last_bot_product_ids'])) {
            return [];
        }
        $ids = [];
        foreach ($context['last_bot_product_ids'] as $item) {
            // The service passes plain ids (list<int>), but accept card arrays
            // (['id' => ...]) too for robustness.
            if (is_array($item) && isset($item['id'])) {
                $ids[] = $item['id'];
            } elseif (is_int($item) || is_string($item)) {
                $ids[] = $item;
            }
        }
        return array_values(array_unique($ids));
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
    private function productPrice(string $message, ?array $context = null): array
    {
        $text = Str::lower($message);

        // Parse "di bawah Rp500.000" / "bawah 500rb" / "budget 300000".
        $maxCents = $this->parseBudget($text);

        // Extract brand/keyword so "Berapa harga sepatu Nike?" shows Nike products,
        // not the entire catalog sorted by cheapest price.
        $keyword = $this->extractKeyword($message);
        $brandId = $this->resolveBrandId($keyword);

        // A specific size may be mentioned — filter variants by that size in price output.
        $size = null;
        if (preg_match('/(?<![0-9])(3[5-9]|4[0-9]|5[0-9])(?![0-9])/', $text, $match)) {
            $size = $match[1];
        }

        // Context: if no keyword/brand/size, use last conversation product IDs.
        $lastProductIds = $this->extractLastProductIds($context);

        $query = Product::query()->public()->with(['variants.inventory', 'category', 'brand', 'images']);

        if ($keyword !== null) {
            $like = '%'.addcslashes($keyword, '%_\\').'%';
            $query->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)
                    ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', $like)->orWhere('slug', 'like', $like))
                    ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $like)->orWhere('slug', 'like', $like));
            });
        } elseif ($lastProductIds !== []) {
            // Follow-up question ("Berapa harganya?") with no keyword → scope to
            // the products discussed in the previous assistant reply.
            $query->whereIn('id', $lastProductIds);
        }

        $products = $query->get()->filter(function (Product $p) use ($maxCents, $size) {
            $price = $this->minPriceCents($p);
            if ($price === null) {
                return false;
            }
            if ($maxCents !== null && $price > $maxCents) {
                return false;
            }
            // If a size was requested, only include products that have an active variant in that size.
            if ($size !== null) {
                $hasSize = $p->variants
                    ->filter(fn (ProductVariant $v) => $v->is_active !== false && (string) $v->size === $size)
                    ->isNotEmpty();
                if (! $hasSize) {
                    return false;
                }
            }
            return true;
        })->sortBy(fn (Product $p) => $this->minPriceCents($p) ?? PHP_INT_MAX)->take(self::MAX_DISCOVERY)->values();

        // If keyword didn't match anything but context products exist, answer about those.
        if ($products->isEmpty() && $keyword === null && $lastProductIds !== []) {
            $products = Product::query()->public()->with(['variants.inventory', 'category', 'brand', 'images'])
                ->whereIn('id', $lastProductIds)->get();
        }

        if ($products->isEmpty()) {
            $filterNote = $keyword ? ' untuk "'.$keyword.'"' : '';
            return [
                'handled' => true,
                'intent' => 'product_price',
                'text' => 'Belum ada produk'.$filterNote.' dengan harga yang sesuai pencarian tersebut di katalog Planet Shoes.',
                'products' => [],
                'facts' => ['max_cents' => $maxCents, 'keyword' => $keyword],
                'ok' => true,
            ];
        }

        // Build per-product price detail lines + cards.
        $cards = $this->cards($products);
        $lines = [];

        foreach ($products as $index => $product) {
            $activeVariants = $product->variants->filter(fn (ProductVariant $v) => $v->is_active !== false);
            if ($size !== null) {
                $activeVariants = $activeVariants->filter(fn (ProductVariant $v) => (string) $v->size === $size);
            }

            $prices = $activeVariants->pluck('price')->filter(fn ($p) => $p !== null);
            if ($prices->isEmpty()) {
                $lines[] = sprintf(
                    "%d. %s\n   Brand: %s\n   Harga: Belum tersedia\n   Lihat produk: %s",
                    $index + 1,
                    $product->name,
                    $product->brand?->name ?? '-',
                    $cards[$index]['url'] ?? ''
                );
                continue;
            }

            $min = $prices->min();
            $max = $prices->max();
            $priceLabel = $min === $max
                ? Money::rupiahFromAmount($min)
                : Money::rupiahFromAmount($min).' – '.Money::rupiahFromAmount($max);

            // Per-variant breakdown when multiple distinct prices or size filter.
            $variantLines = [];
            if ($activeVariants->count() > 1 && $min !== $max) {
                $byPrice = $activeVariants->groupBy(fn (ProductVariant $v) => (string) $v->price);
                foreach ($byPrice->sortKeys() as $priceVal => $vars) {
                    $sizes = $vars->pluck('size')->filter()->unique()->values()->implode(', ');
                    $variantLines[] = '     - '.Money::rupiahFromAmount($priceVal).($sizes !== '' ? ' (ukuran '.$sizes.')' : '');
                }
            }

            $line = sprintf(
                "%d. %s\n   Brand: %s\n   Harga: %s",
                $index + 1,
                $product->name,
                $product->brand?->name ?? '-',
                $priceLabel
            );

            if ($variantLines !== []) {
                $line .= "\n".implode("\n", $variantLines);
            }

            $line .= "\n   Lihat produk: ".($cards[$index]['url'] ?? '');
            $lines[] = $line;
        }

        $prefix = $maxCents !== null
            ? 'Berikut produk dengan harga di bawah '.Money::rupiah($maxCents).':'
            : ($keyword !== null
                ? 'Berikut harga produk' . ($size !== null ? ' ukuran '.$size : '') . ' yang cocok di katalog Planet Shoes:'
                : 'Berikut produk beserta harganya di Planet Shoes:');

        return [
            'handled' => true,
            'intent' => 'product_price',
            'text' => $prefix."\n\n".implode("\n\n", $lines),
            'products' => $cards,
            'facts' => ['max_cents' => $maxCents, 'keyword' => $keyword, 'size' => $size],
            'ok' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function productStock(string $message, ?array $context = null): array
    {
        $text = Str::lower($message);

        // Extract a size (e.g. "ukuran 42"). Same guard as detectIntent: avoid
        // matching the digits inside a price or phone number.
        $size = null;
        if (preg_match('/(?<![0-9])(3[5-9]|4[0-9]|5[0-9])(?![0-9])/', $text, $match)) {
            $size = $match[1];
        }

        // Extract a color keyword ("warna hitam", "hitam").
        $color = $this->extractColor($text);

        $keyword = $this->extractKeyword($message);
        $lastProductIds = $this->extractLastProductIds($context);

        $query = Product::query()->public()
            ->with(['variants.inventory', 'category', 'brand', 'images'])
            ->when($keyword !== null, function ($query) use ($keyword) {
                $like = '%'.addcslashes($keyword, '%_\\').'%';
                $query->where(function ($q) use ($like) {
                    $q->where('name', 'like', $like)
                        ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', $like)->orWhere('slug', 'like', $like))
                        ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $like)->orWhere('slug', 'like', $like));
                });
            });

        // Follow-up question ("Kalau ukuran 42?" after "Ada sepatu Nike?") — use
        // the products from the previous assistant message as the scope.
        if ($keyword === null && $lastProductIds !== []) {
            $query->whereIn('id', $lastProductIds);
        }

        $products = $query->take(self::MAX_DISCOVERY)->get();

        if ($products->isEmpty() && $keyword === null && $lastProductIds !== []) {
            $products = Product::query()->public()
                ->with(['variants.inventory', 'category', 'brand', 'images'])
                ->whereIn('id', $lastProductIds)
                ->take(self::MAX_DISCOVERY)
                ->get();
        }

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
        $anyMatch = false;

        foreach ($products as $product) {
            $activeVariants = $product->variants->filter(fn (ProductVariant $v) => $v->is_active !== false);
            $variants = $activeVariants;

            if ($size !== null) {
                $variants = $variants->filter(fn (ProductVariant $v) => (string) $v->size === $size);
            }
            if ($color !== null) {
                $variants = $variants->filter(fn (ProductVariant $v) => strcasecmp((string) $v->color, $color) === 0);
            }

            // When a size/color was requested, a product that has no matching
            // active variant must NOT be reported as "in stock" (which the old
            // code did by summing all variants).
            if (($size !== null || $color !== null) && $variants->isEmpty()) {
                continue;
            }

            $available = $variants->sum(fn (ProductVariant $v) => max(0, (int) ($v->inventory?->quantity_on_hand ?? 0)));
            $anyMatch = true;

            $card = $this->card($product);
            $card['stock_label'] = $available > 0 ? 'Tersedia' : 'Stok habis';
            $card['in_stock'] = $available > 0;
            $cards[] = $card;

            $variantDetail = $variants
                ->map(function (ProductVariant $v) {
                    $stock = max(0, (int) ($v->inventory?->quantity_on_hand ?? 0));
                    $price = $v->price !== null ? Money::rupiahFromAmount($v->price) : null;

                    return sprintf(
                        '   - Ukuran %s%s: %s%s',
                        $v->size ?? '-',
                        $v->color ? ' · '.$v->color : '',
                        $stock > 0 ? 'stok '.$stock : 'stok habis',
                        $price ? ' · '.$price : ''
                    );
                })
                ->implode("\n");

            $sizeNote = $size !== null ? ' ukuran '.$size : '';
            $colorNote = $color !== null ? ' warna '.$color : '';
            $brandNote = $product->brand?->name ? ' ('.$product->brand->name.')' : '';
            $lines[] = sprintf(
                '- %s%s%s%s: %s · %s',
                $product->name,
                $brandNote,
                $sizeNote,
                $colorNote,
                $available > 0 ? 'Tersedia' : 'Stok habis',
                $card['url']
            )."\n".$variantDetail;
        }

        if (! $anyMatch) {
            $sizeNote = $size !== null ? ' ukuran '.$size : '';
            $colorNote = $color !== null ? ' warna '.$color : '';
            $name = $keyword !== null ? ' untuk "'.$keyword.'"' : '';

            return [
                'handled' => true,
                'intent' => 'product_stock',
                'text' => 'Maaf, saat ini belum ditemukan produk'.$name.$sizeNote.$colorNote
                    .' yang tersedia di katalog kami. Kamu bisa mencoba ukuran atau warna lain.',
                'products' => [],
                'facts' => ['size' => $size, 'keyword' => $keyword, 'color' => $color],
                'ok' => true,
            ];
        }

        $header = ($size !== null ? 'Berikut hasil pengecekan ukuran '.$size : 'Berikut status stok')
            .($color !== null ? ' warna '.$color : '')
            .' untuk produk yang tersedia di katalog Planet Shoes:';

        return [
            'handled' => true,
            'intent' => 'product_stock',
            'text' => $header."\n\n".implode("\n\n", $lines),
            'products' => $cards,
            'facts' => ['size' => $size, 'keyword' => $keyword, 'color' => $color],
            'ok' => true,
        ];
    }

    /** Extract a color name from the message, if any. */
    private function extractColor(string $text): ?string
    {
        $colors = ['hitam', 'putih', 'merah', 'biru', 'hijau', 'kuning', 'abu-abu', 'abu', 'ungu', 'pink', 'oranye', 'coklat', 'emas', 'silver', 'navy'];

        foreach ($colors as $color) {
            if (preg_match('/(?<![a-z])'.preg_quote($color, '/').'(?![a-z])/u', $text)) {
                return $color;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function productVariant(string $message, ?array $context = null): array
    {
        $keyword = $this->extractKeyword($message);
        $product = $keyword ? $this->findProduct($keyword) : null;

        // Follow-up ("ukuran apa saja?" after a product answer) → use last product.
        if (! $product) {
            $lastProductIds = $this->extractLastProductIds($context);
            if ($lastProductIds !== []) {
                $product = Product::query()->public()
                    ->with(['variants.inventory', 'category', 'brand', 'images'])
                    ->whereIn('id', $lastProductIds)
                    ->first();
            }
        }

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

    /** Resolve a keyword to an active brand ID, or null when it is not a known brand. */
    private function resolveBrandId(?string $keyword): ?int
    {
        if ($keyword === null || trim($keyword) === '') {
            return null;
        }

        $like = '%'.addcslashes($keyword, '%_\\').'%';

        return Brand::query()
            ->where('is_active', true)
            ->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)->orWhere('slug', 'like', $like);
            })
            ->value('id');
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
            'tersedia', 'ready', 'saja', 'aja', 'brand', 'merek', 'merk', 'kategori', 'jenis', 'semua',
            'list', 'daftar', 'katalog', 'rekomendasi', 'saran', 'terbaik', 'bagus', 'cocok',
            'untuk', 'buat', 'dan', 'atau', 'ini', 'itu', 'dari', 'ke', 'pada', 'bisa', 'boleh',
            'lihat', 'tampil', 'info', 'informasi', 'tentang', 'nya', 'kah', 'ya', 'sih', 'deh',
            'toko', 'planet', 'shoes', 'purwokerto', 'purbalingga', 'banyak', 'mana', 'punya',
            'milik', 'nyari', 'nyarinya', 'ingin', 'pengen', 'pingin', 'kalau', 'kalo', 'jika',
            'masih', 'sudah', 'belum', 'tidak', 'nggak', 'enggak', 'gak', 'ga', 'tau', 'tahu',
            'punya', 'adakah', 'berapa', 'harganya', 'stoknya', 'saat', 'sekarang', 'kak', 'kakak',
        ];

        $tokens = preg_split('/[^\p{L}\p{N}]+/u', Str::lower($message)) ?: [];
        $tokens = array_values(array_filter($tokens, function ($t) use ($stop) {
            // Drop numbers and currency-ish tokens ("rp500", "500rb") — those parse
            // as prices, never as product keywords.
            if (preg_match('/^\d+$/', $t) || preg_match('/^(rp|idr)/', $t) || preg_match('/^\d+(rb|ribu|jt|juta|k)$/', $t)) {
                return false;
            }

            return $t !== '' && mb_strlen($t) >= 3 && ! in_array($t, $stop, true);
        }));

        if ($tokens === []) {
            return null;
        }

        // Prefer a token that matches a known active brand (e.g. "merk nike" → "nike"),
        // so brand-specific questions always resolve even with extra filler words.
        foreach ($tokens as $token) {
            if ($this->resolveBrandId($token) !== null) {
                return $token;
            }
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
