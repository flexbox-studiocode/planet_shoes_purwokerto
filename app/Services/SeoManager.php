<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\Event;
use App\Models\Product;
use App\Services\Branch\BranchContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class SeoManager
{
    private static ?array $metadataCache = null;

    private static ?string $metadataPathCache = null;

    private array $metadata;

    private array $config;

    public function __construct(?array $metadata = null, ?array $config = null)
    {
        if ($metadata !== null) {
            $this->metadata = $metadata;
        } else {
            $path = resource_path('seo/metadata.json');
            if (self::$metadataCache === null || self::$metadataPathCache !== $path) {
                $json = file_get_contents($path);
                self::$metadataCache = json_decode($json ?: '{}', true) ?: [];
                self::$metadataPathCache = $path;
            }
            $this->metadata = self::$metadataCache;
        }

        $this->config = $config ?? config('seo', []);
    }

    public function metadata(): array
    {
        return $this->metadata;
    }

    /**
     * Override the metadata with the given array. This is useful for injecting
     * database-driven data instead of the static JSON file.
     */
    public function overrideMetadata(array $metadata): void
    {
        $this->metadata = array_merge($this->metadata, $metadata);
    }

    public function categoryGroups(): array
    {
        return $this->metadata['categoryGroups'] ?? [];
    }

    public function brandNames(): array
    {
        return $this->metadata['brands'] ?? [];
    }

    public function renderCategoryDirectoryHtml(): string
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $sections = [];

        foreach ($this->categoryGroups() as $group) {
            $links = [];
            foreach ($group['categories'] as $category) {
                $href = '/katalog?category='.rawurlencode((string) $category['value']);
                $links[] = '<a href="'.$e($href).'">'.$e((string) $category['label']).'</a>';
            }
            $count = count($group['categories']);
            $sections[] = '<section class="category-directory-group"><div class="category-directory-head"><h3>'.$e((string) $group['name']).'</h3><span class="category-directory-count">'.$count.' kategori</span></div><div class="menu-category-links">'.implode('', $links).'</div></section>';
        }

        return implode('', $sections);
    }

    public function renderBrandDirectoryHtml(): string
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $items = [];

        $logos = \App\Models\Brand::query()
            ->where('is_active', true)
            ->whereNotNull('logo_path')
            ->get()
            ->mapWithKeys(fn ($brand) => [$brand->name => $brand->logoUrl()])
            ->all();

        foreach ($this->brandNames() as $name) {
            $slug = str_replace(' ', '-', strtolower($name));
            $href = '/brand?brand='.rawurlencode($name);
            $logoUrl = $logos[$name] ?? null;

            if ($logoUrl) {
                $art = '<span class="brand-tile brand-'.$e($slug).'"><span class="brand-logo-box"><img class="brand-logo brand-logo--managed" src="'.$e($logoUrl).'" alt="'.$e($name).'" loading="lazy" decoding="async" width="96" height="96"></span></span>';
            } else {
                $art = '<span class="brand-tile brand-'.$e($slug).'"><span class="brand-name">'.$e($name).'</span></span>';
            }

            $items[] = '<a class="brand-directory-item" href="'.$e($href).'">'.$art.'<span class="brand-caption">'.$e($name).'</span></a>';
        }

        return implode('', $items);
    }

    public function resolveSiteUrl(?string $candidate = null): ?string
    {
        $raw = trim((string) ($candidate ?? ($this->config['canonical_url'] ?? '')));
        if ($raw === '') {
            return null;
        }

        $parts = parse_url($raw);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        if ($scheme !== 'https' || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])
            || ! in_array($parts['path'] ?? '', ['', '/'], true) || isset($parts['query']) || isset($parts['fragment'])
            || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || $this->isLocalOrPrivateHost($host)) {
            return null;
        }

        return $scheme.'://'.$host;
    }

    public function isSiteIndexable(?Request $request = null): bool
    {
        $siteUrl = $this->resolveSiteUrl();
        if ($siteUrl === null || ($this->config['app_env'] ?? config('app.env')) !== 'production') {
            return false;
        }

        if ($request !== null && $request->getHost() !== parse_url($siteUrl, PHP_URL_HOST)) {
            return false;
        }

        return ($this->config['indexable'] ?? null) !== false;
    }

    public function canonicalBranchSlug(?Branch $branch): ?string
    {
        return $branch !== null && $branch->slug !== app(BranchContext::class)->defaultBranch()?->slug
            ? $branch->slug
            : null;
    }

    public function withBranch(string $path, ?string $branchSlug): string
    {
        if ($branchSlug === null) {
            return $path;
        }

        return $path.(str_contains($path, '?') ? '&' : '?').'cabang='.rawurlencode($branchSlug);
    }

    public function productPath(string $slug, ?string $branchSlug = null): string
    {
        return $this->withBranch('/produk/'.rawurlencode($slug), $branchSlug);
    }

    public function resolveForRequest(string $page, Request $request, array $product = []): array
    {
        return $this->resolve($page, $request->query(), $product, $request);
    }

    public function resolve(string $page, array $query = [], array $product = [], ?Request $request = null): array
    {
        $pages = $this->metadata['pages'] ?? [];
        $knownPage = isset($pages[$page]);
        $pageMeta = $knownPage ? $pages[$page] : [
            'title' => $pages['home']['title'] ?? 'Planet Shoes',
            'description' => $pages['home']['description'] ?? '',
            'robots' => 'noindex, nofollow',
            'path' => '',
            'ogType' => 'website',
        ];

        $title = $pageMeta['title'];
        $description = $pageMeta['description'];
        $robots = $pageMeta['robots'] ?? 'index, follow, max-image-preview:large';
        $canonicalPath = $pageMeta['path'] ?? '/';
        $ogType = $pageMeta['ogType'] ?? 'website';
        $breadcrumbItems = $this->defaultBreadcrumbs($page, $pageMeta);

        $live = $request !== null && $this->isSiteIndexable($request);
        // Tracking parameters describe attribution, not a different collection.
        $query = array_filter($query, static fn ($key) => ! str_starts_with((string) $key, 'utm_') && ! in_array($key, ['gclid', 'fbclid', 'msclkid'], true), ARRAY_FILTER_USE_KEY);

        $branch = $live && in_array($page, ['catalog', 'brands'], true)
            ? app(BranchContext::class)->current()
            : null;
        $branchSlug = $this->canonicalBranchSlug($branch);
        $explicitBranch = $query['cabang'] ?? null;
        if ($branch !== null && ($explicitBranch === $branch->slug || ($query['branch'] ?? null) === $branch->slug)) {
            unset($query['cabang'], $query['branch']);
        }

        $prevPath = null;
        $nextPath = null;

        if ($page === 'catalog') {
            $resolved = $this->resolveCatalog($query, $pageMeta, $live, $product['pagination'] ?? null, $branch);
            $title = $resolved['title'];
            $description = $resolved['description'];
            $robots = $resolved['robots'];
            $canonicalPath = $resolved['canonicalPath'];
            $breadcrumbItems = $resolved['breadcrumbs'];
            $prevPath = $resolved['prevPath'] ?? null;
            $nextPath = $resolved['nextPath'] ?? null;
        } elseif ($page === 'brands') {
            $resolved = $this->resolveBrands($query, $pageMeta, $live, $product, $branch);
            $title = $resolved['title'];
            $description = $resolved['description'];
            $robots = $resolved['robots'];
            $canonicalPath = $resolved['canonicalPath'];
            $breadcrumbItems = $resolved['breadcrumbs'];
        } elseif ($page === 'managed-event' && $product !== []) {
            $name = (string) ($product['name'] ?? 'Event Planet Shoes');
            $title = $name.' — Planet Shoes Purwokerto';
            $description = (string) ($product['description'] ?: 'Informasi event dan komunitas Planet Shoes.');
            $canonicalPath = '/kegiatan/'.rawurlencode((string) $product['slug']);
            $breadcrumbItems = [
                ['name' => 'Beranda', 'path' => '/'],
                ['name' => 'Event', 'path' => '/kegiatan'],
                ['name' => $name, 'path' => $canonicalPath],
            ];
        } elseif ($page === 'certificate' && $product !== []) {
            $name = (string) ($product['name'] ?? 'Sertifikat & Penghargaan');
            $title = $name.' — Sertifikat Planet Shoes Purwokerto';
            $description = trim(strip_tags((string) ($product['description'] ?? ''))) ?: 'Dokumentasi sertifikat dan penghargaan resmi Planet Shoes Purwokerto.';
            $canonicalPath = '/sertifikat/'.rawurlencode((string) $product['slug']);
            $breadcrumbItems = [
                ['name' => 'Beranda', 'path' => '/'],
                ['name' => 'Tentang Kami', 'path' => '/tentang'],
                ['name' => $name, 'path' => $canonicalPath],
            ];
        } elseif ($page === 'product' && $product !== []) {
            $name = (string) ($product['name'] ?? 'Detail Produk');
            $slug = (string) ($product['slug'] ?? $product['id'] ?? '');
            $category = trim((string) ($product['category'] ?? ''));
            $title = $this->buildProductTitle($product);
            $description = $this->buildProductDescription($product);
            $branchSlug = $product['branchSlug'] ?? null;
            $canonicalPath = $this->productPath($slug, $branchSlug);
            $robots = 'index, follow, max-image-preview:large';
            $breadcrumbItems = [
                ['name' => 'Beranda', 'path' => '/'],
                ['name' => 'Katalog', 'path' => $this->withBranch('/katalog', $branchSlug)],
            ];
            if ($category !== '') {
                $breadcrumbItems[] = [
                    'name' => $category,
                    'path' => $this->withBranch('/katalog?category='.rawurlencode($category), $branchSlug),
                ];
            }
            $breadcrumbItems[] = ['name' => $name, 'path' => $canonicalPath];
        }

        if ($branchSlug !== null && in_array($page, ['catalog', 'brands'], true)) {
            $canonicalPath = $this->withBranch($canonicalPath, $branchSlug);
            $prevPath = $prevPath === null ? null : $this->withBranch($prevPath, $branchSlug);
            $nextPath = $nextPath === null ? null : $this->withBranch($nextPath, $branchSlug);
            foreach ($breadcrumbItems as &$item) {
                if (str_starts_with($item['path'], '/katalog') || str_starts_with($item['path'], '/brand')) {
                    $item['path'] = $this->withBranch($item['path'], $branchSlug);
                }
            }
            unset($item);
            $locality = trim(str_replace('Planet Shoes ', '', $branch->name));
            $replacements = ['Purwokerto & Purbalingga' => $locality, 'Purwokerto' => $locality];
            $title = strtr($title, $replacements);
            $description = strtr($description, $replacements);
            $product['branchSlug'] = $branchSlug;
        }
        if ($branchSlug !== null && $explicitBranch !== $branchSlug) {
            $robots = 'noindex, follow';
        }

        if (! $knownPage || $page === 'event' || ($page === 'product' && $product === [])) {
            $robots = ! $knownPage ? 'noindex, nofollow' : 'noindex, follow';
        }
        if (! $this->isSiteIndexable($request)) {
            $robots = 'noindex, nofollow';
        }

        $siteUrl = $this->isSiteIndexable($request) ? $this->resolveSiteUrl() : null;
        $canonicalUrl = $siteUrl !== null && $canonicalPath !== '' ? $siteUrl.$canonicalPath : null;
        $prevUrl = $siteUrl !== null && ! empty($prevPath) ? $siteUrl.$prevPath : null;
        $nextUrl = $siteUrl !== null && ! empty($nextPath) ? $siteUrl.$nextPath : null;
        $ogImageUrl = ($siteUrl ?? '').($this->metadata['site']['ogImagePath'] ?? '/assets/og-planet-shoes.jpg');
        $customOgImage = in_array($page, ['product', 'managed-event', 'certificate'], true)
            ? $this->absoluteImageUrl((string) ($product['image'] ?? ''), $siteUrl)
            : null;
        $indexable = ! str_contains($robots, 'noindex');

        $schemas = $indexable
            ? $this->buildSchemas($page, $siteUrl, $canonicalUrl, $title, $description, $breadcrumbItems, $product)
            : [];

        $headHtml = $this->renderHeadHtml([
            'page' => $page,
            'title' => $title,
            'description' => $description,
            'robots' => $robots,
            'ogType' => $ogType,
            'canonicalUrl' => $canonicalUrl,
            'prevUrl' => $prevUrl,
            'nextUrl' => $nextUrl,
            'ogImageUrl' => $customOgImage ?? $ogImageUrl,
            'productImage' => $customOgImage,
            'productName' => $product['name'] ?? '',
            'product' => $page === 'product' ? $product : [],
            'schemas' => $schemas,
        ]);

        return [
            'page' => $page,
            'title' => $title,
            'description' => $description,
            'robots' => $robots,
            'indexable' => $indexable,
            'canonicalPath' => $canonicalPath,
            'canonicalUrl' => $canonicalUrl,
            'ogType' => $ogType,
            'schemas' => $schemas,
            'headHtml' => $headHtml,
        ];
    }

    public function buildRobotsTxt(?Request $request = null): string
    {
        if (! $this->isSiteIndexable($request)) {
            return "User-agent: *\nDisallow: /\n";
        }

        $siteUrl = $this->resolveSiteUrl();
        $lines = [
            'User-agent: *',
            'Allow: /',
            'Disallow: /admin',
            'Allow: /admin/login',
            'Disallow: /api/',
            'Disallow: /up',
            '',
            'Sitemap: '.$siteUrl.'/sitemap.xml',
        ];

        return implode("\n", $lines)."\n";
    }

    public function buildSitemapXml(?Request $request = null): array
    {
        $siteUrl = $this->resolveSiteUrl();
        $indexable = $this->isSiteIndexable($request);

        if (! $indexable || $siteUrl === null) {
            return [
                'indexable' => false,
                'xml' => '<?xml version="1.0" encoding="UTF-8"?>'."\n"
                    ."<!-- Set APP_ENV=production and SEO_CANONICAL_URL to a public HTTPS domain to populate URLs -->\n"
                    .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>'."\n",
            ];
        }

        $urlEntries = [];
        $registerUrl = static function (string $path, ?string $lastmod = null, array $images = []) use (&$urlEntries): void {
            if (! isset($urlEntries[$path])) {
                $urlEntries[$path] = ['lastmod' => $lastmod, 'images' => $images];

                return;
            }
            if ($lastmod !== null && ($urlEntries[$path]['lastmod'] === null || $lastmod > $urlEntries[$path]['lastmod'])) {
                $urlEntries[$path]['lastmod'] = $lastmod;
            }
            if ($images !== []) {
                $urlEntries[$path]['images'] = array_merge($urlEntries[$path]['images'], $images);
            }
        };

        foreach (($this->metadata['pages'] ?? []) as $key => $page) {
            if (($page['sitemap'] ?? false) && $key !== 'event') {
                $registerUrl($page['path']);
            }
        }
        $branches = app(BranchContext::class)->all()->keyBy('id');
        foreach ($branches->isEmpty() ? [null] : $branches as $branch) {
            $branchSlug = $this->canonicalBranchSlug($branch);
            if ($branchSlug !== null && Product::query()->public()->forBranch($branch)->exists()) {
                $registerUrl($this->withBranch('/katalog', $branchSlug));
                $registerUrl($this->withBranch('/brand', $branchSlug));
            }
            foreach ($this->publicCategories($branch) as $category) {
                $path = $this->withBranch('/katalog?category='.rawurlencode($category->name), $branchSlug);
                $registerUrl($path, $category->updated_at?->toAtomString());
            }
            foreach ($this->publicBrands($branch) as $brand) {
                if ($brand->name !== 'Adidas') {
                    $path = $this->withBranch('/brand?brand='.rawurlencode($brand->name), $branchSlug);
                    $registerUrl($path, $brand->updated_at?->toAtomString());
                }
            }
        }
        foreach (Product::query()->public()
            ->when($branches->isNotEmpty(), fn ($query) => $query->whereIn('branch_id', $branches->keys()))
            ->with(['images' => fn ($q) => $q->where('is_active', true)->orderByDesc('is_primary')->orderBy('sort_order')])
            ->select('id', 'branch_id', 'slug', 'updated_at')
            ->lazyById() as $product) {
            $images = [];
            foreach ($product->images as $img) {
                $pathValue = (string) $img->path;
                $rawPath = (str_starts_with($pathValue, 'https://') || str_starts_with($pathValue, 'http://') || str_starts_with($pathValue, '/'))
                    ? $pathValue
                    : '/storage/'.ltrim($pathValue, '/');
                $loc = $this->absoluteImageUrl($rawPath, $siteUrl);
                if ($loc !== null) {
                    $images[] = $loc;
                }
            }
            $path = $this->productPath($product->slug, $this->canonicalBranchSlug($branches->get($product->branch_id)));
            $registerUrl($path, $product->updated_at?->toAtomString(), $images);
        }
        foreach (Event::query()->public()->select('id', 'slug', 'title_id', 'banner_path', 'updated_at')->lazyById() as $event) {
            $images = [];
            if (! empty($event->banner_path)) {
                $loc = $this->absoluteImageUrl('/storage/'.ltrim($event->banner_path, '/'), $siteUrl);
                if ($loc !== null) {
                    $images[] = $loc;
                }
            }
            $registerUrl('/kegiatan/'.rawurlencode($event->slug), $event->updated_at?->toAtomString(), $images);
        }
        foreach (Certificate::publishedRecords() as $certificate) {
            $images = [];
            $certImg = $certificate->imageUrl();
            if ($certImg !== null) {
                $loc = $this->absoluteImageUrl($certImg, $siteUrl);
                if ($loc !== null) {
                    $images[] = $loc;
                }
            }
            $registerUrl('/sertifikat/'.rawurlencode($certificate->slug), $certificate->updated_at?->toAtomString(), $images);
        }

        $escapeXml = static fn (string $value): string => htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $entries = [];
        foreach ($urlEntries as $path => $meta) {
            $loc = $escapeXml($siteUrl.$path);
            $parts = ["<loc>{$loc}</loc>"];
            if (! empty($meta['lastmod'])) {
                $parts[] = '<lastmod>'.$escapeXml($meta['lastmod']).'</lastmod>';
            }
            foreach ($meta['images'] as $image) {
                $parts[] = '<image:image><image:loc>'.$escapeXml($image).'</image:loc></image:image>';
            }
            $entries[] = '  <url>'.implode('', $parts).'</url>';
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">'."\n"
            .implode("\n", $entries)."\n"
            .'</urlset>'."\n";

        return ['indexable' => true, 'xml' => $xml];
    }

    public function buildProductSchema(array $product, ?string $siteUrl = null): array
    {
        $slug = (string) ($product['slug'] ?? $product['id'] ?? '');
        $url = ($siteUrl ?? '').$this->productPath($slug, $product['branchSlug'] ?? null);
        $name = (string) ($product['name'] ?? '');

        $rawImages = is_array($product['images'] ?? null) ? $product['images'] : [];
        if (! empty($product['image'])) {
            array_unshift($rawImages, (string) $product['image']);
        }
        $images = array_values(array_unique(array_filter(array_map(
            fn (string $img) => $this->absoluteImageUrl($img, $siteUrl),
            array_filter($rawImages, 'is_string')
        ))));
        $imageValue = count($images) === 1 ? $images[0] : ($images !== [] ? $images : null);

        $variants = array_values(array_filter(
            is_array($product['variants'] ?? null) ? $product['variants'] : [],
            static fn ($v) => is_array($v) && isset($v['price']) && is_numeric($v['price']) && (float) $v['price'] > 0
        ));

        $returnPolicy = $this->buildMerchantReturnPolicy($siteUrl);
        $buildOffer = static function (float $price, bool $inStock) use ($url, $siteUrl, $returnPolicy): array {
            $offer = [
                '@type' => 'Offer',
                'priceCurrency' => 'IDR',
                'price' => $price,
                'availability' => $inStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'itemCondition' => 'https://schema.org/NewCondition',
                'url' => $url,
                'hasMerchantReturnPolicy' => $returnPolicy,
            ];
            if ($siteUrl !== null) {
                $offer['seller'] = ['@id' => $siteUrl.'/#organization'];
            }

            return $offer;
        };

        $reviewBlock = $this->buildGenuineReviewSchema($product);

        if (count($variants) > 1) {
            $distinctSizes = array_values(array_unique(array_filter(array_column($variants, 'size'))));
            $distinctColors = array_values(array_unique(array_filter(array_column($variants, 'color'))));
            $variesBy = [];
            if (count($distinctSizes) > 1) {
                $variesBy[] = 'https://schema.org/size';
            }
            if (count($distinctColors) > 1) {
                $variesBy[] = 'https://schema.org/color';
            }

            $hasVariant = [];
            foreach ($variants as $variant) {
                $variantLabelParts = array_filter([$name, $variant['color'] ?? '', ! empty($variant['size']) ? 'EU '.$variant['size'] : '']);
                $item = [
                    '@type' => 'Product',
                    'name' => implode(' — ', $variantLabelParts),
                    'url' => $url,
                    'offers' => $buildOffer((float) $variant['price'], (bool) ($variant['inStock'] ?? false)),
                ];
                if (! empty($variant['sku'])) {
                    $item['sku'] = (string) $variant['sku'];
                }
                if ($imageValue !== null) {
                    $item['image'] = $imageValue;
                }
                if (! empty($variant['size'])) {
                    $item['size'] = (string) $variant['size'];
                }
                if (! empty($variant['color'])) {
                    $item['color'] = (string) $variant['color'];
                }
                $hasVariant[] = $item;
            }

            $group = [
                '@type' => 'ProductGroup',
                'name' => $name,
                'url' => $url,
                'productGroupID' => $slug,
            ];
            if (! empty($product['description'])) {
                $group['description'] = trim(strip_tags((string) $product['description']));
            }
            if ($imageValue !== null) {
                $group['image'] = $imageValue;
            }
            if (! empty($product['brand'])) {
                $group['brand'] = [
                    '@type' => 'Brand',
                    'name' => (string) $product['brand'],
                ];
            }
            if (! empty($product['category'])) {
                $group['category'] = (string) $product['category'];
            }
            if ($variesBy !== []) {
                $group['variesBy'] = $variesBy;
            }
            $group['hasVariant'] = $hasVariant;

            return array_merge($group, $reviewBlock);
        }

        $schema = [
            '@type' => 'Product',
            'name' => $name,
            'url' => $url,
        ];
        if (! empty($product['sku'])) {
            $schema['sku'] = (string) $product['sku'];
        }
        if (! empty($product['description'])) {
            $schema['description'] = trim(strip_tags((string) $product['description']));
        }
        if ($imageValue !== null) {
            $schema['image'] = $imageValue;
        }
        if (! empty($product['brand'])) {
            $schema['brand'] = [
                '@type' => 'Brand',
                'name' => (string) $product['brand'],
            ];
        }
        if (! empty($product['category'])) {
            $schema['category'] = (string) $product['category'];
        }
        if (isset($product['price']) && is_numeric($product['price']) && (float) $product['price'] > 0) {
            $inStock = ($product['soldOut'] ?? true) === false;
            $schema['offers'] = $buildOffer((float) $product['price'], $inStock);
        }

        return array_merge($schema, $reviewBlock);
    }

    private function buildMerchantReturnPolicy(?string $siteUrl): array
    {
        $policy = [
            '@type' => 'MerchantReturnPolicy',
            'applicableCountry' => 'ID',
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
            'merchantReturnDays' => 2,
            'returnMethod' => 'https://schema.org/ReturnByMail',
        ];
        if ($siteUrl !== null) {
            $policy['url'] = $siteUrl.'/kebijakan-retur';
        }

        return $policy;
    }

    private function buildGenuineReviewSchema(array $product): array
    {
        $reviewCount = (int) ($product['reviewCount'] ?? 0);
        $ratingAverage = isset($product['ratingAverage']) && is_numeric($product['ratingAverage'])
            ? (float) $product['ratingAverage']
            : null;
        if ($reviewCount < 1 || $ratingAverage === null || $ratingAverage < 1 || $ratingAverage > 5) {
            return [];
        }

        $result = [
            'aggregateRating' => [
                '@type' => 'AggregateRating',
                'ratingValue' => round($ratingAverage, 1),
                'reviewCount' => $reviewCount,
                'bestRating' => 5,
                'worstRating' => 1,
            ],
        ];

        $rawReviews = is_array($product['reviews'] ?? null) ? array_slice($product['reviews'], 0, 5) : [];
        $formatted = [];
        foreach ($rawReviews as $review) {
            if (! is_array($review) || empty($review['author_name']) || ! isset($review['rating'])) {
                continue;
            }
            $rating = max(1, min(5, (int) $review['rating']));
            $entry = [
                '@type' => 'Review',
                'author' => [
                    '@type' => 'Person',
                    'name' => (string) $review['author_name'],
                ],
                'reviewRating' => [
                    '@type' => 'Rating',
                    'ratingValue' => $rating,
                    'bestRating' => 5,
                    'worstRating' => 1,
                ],
            ];
            $comment = trim((string) ($review['comment'] ?? ''));
            if ($comment !== '') {
                $entry['reviewBody'] = $comment;
            }
            if (! empty($review['created_at']) && is_string($review['created_at'])) {
                $entry['datePublished'] = substr($review['created_at'], 0, 10);
            }
            $formatted[] = $entry;
        }
        if ($formatted !== []) {
            $result['review'] = $formatted;
        }

        return $result;
    }

    private function resolveCatalog(array $query, array $pageMeta, bool $live, ?array $pagination, ?Branch $branch): array
    {
        $categoryMap = $live ? $this->publicCategoryMap($branch) : $this->categoryMap();
        $validBrands = $live ? $this->publicBrands($branch)->pluck('name')->all() : $this->brandNames();
        $allowedKeys = ['category', 'brand', 'q', 'size', 'color', 'minimum', 'maximum', 'sort', 'page'];

        $rawCategory = is_string($query['category'] ?? null) ? trim($query['category']) : '';
        $rawBrand = is_string($query['brand'] ?? null) ? trim($query['brand']) : '';
        $rawSearch = is_string($query['q'] ?? null) ? trim($query['q']) : '';
        $rawColor = is_string($query['color'] ?? null) ? trim($query['color']) : '';
        $rawSize = is_string($query['size'] ?? null) ? trim($query['size']) : '';
        $rawMin = is_string($query['minimum'] ?? null) ? trim($query['minimum']) : '';
        $rawMax = is_string($query['maximum'] ?? null) ? trim($query['maximum']) : '';
        $rawSort = is_string($query['sort'] ?? null) ? trim($query['sort']) : '';
        $rawPage = isset($query['page']) && (is_string($query['page']) || is_int($query['page'])) ? trim((string) $query['page']) : '';

        $invalidPage = $rawPage !== '' && ! preg_match('/^[1-9][0-9]*$/', $rawPage);
        $pageNumber = $rawPage !== '' && ! $invalidPage ? (int) $rawPage : 1;
        $lastPage = is_array($pagination) ? max(1, (int) ($pagination['lastPage'] ?? 1)) : null;
        $outOfRangePage = $rawPage !== '' && ! $invalidPage && $lastPage !== null && $pageNumber > $lastPage;

        $hasUnknownParam = false;
        foreach ($query as $key => $value) {
            if (! in_array((string) $key, $allowedKeys, true) && $value !== '' && $value !== null) {
                $hasUnknownParam = true;
                break;
            }
        }

        $categoryMeta = $rawCategory !== '' ? ($categoryMap[$rawCategory] ?? null) : null;
        $validBrand = $rawBrand !== '' && in_array($rawBrand, $validBrands, true) ? $rawBrand : null;
        $invalidCategory = $rawCategory !== '' && $categoryMeta === null;
        $invalidBrand = $rawBrand !== '' && $validBrand === null;
        $hasFacetParams = $rawSearch !== '' || $rawColor !== '' || $rawSize !== '' || $rawMin !== '' || $rawMax !== '' || ($rawSort !== '' && $rawSort !== 'featured');

        if ($hasUnknownParam || $invalidCategory || $invalidBrand || $hasFacetParams || $invalidPage || $outOfRangePage) {
            $canonicalPath = $categoryMeta !== null && $validBrand === null && $rawSearch === ''
                ? '/katalog?category='.rawurlencode($categoryMeta['value'])
                : ($validBrand !== null && $categoryMeta === null && $rawSearch === ''
                    ? ($validBrand === 'Adidas' ? '/brand' : '/brand?brand='.rawurlencode($validBrand))
                    : '/katalog');

            $title = $pageMeta['title'];
            $description = $pageMeta['description'];
            if ($rawSearch !== '') {
                $title = 'Pencarian: '.$rawSearch.' — Katalog Planet Shoes Purwokerto';
                $description = 'Hasil pencarian "'.$rawSearch.'" pada katalog sepatu dan perlengkapan olahraga Planet Shoes Purwokerto.';
            } elseif ($categoryMeta !== null) {
                $title = $categoryMeta['title'] ?? $categoryMeta['label'].' | Planet Shoes Purwokerto';
                $description = $categoryMeta['description'] ?? 'Temukan koleksi '.$categoryMeta['label'].' di Planet Shoes Purwokerto & Purbalingga.';
            }

            return [
                'title' => $title,
                'description' => $description,
                'robots' => 'noindex, follow',
                'canonicalPath' => $canonicalPath,
                'breadcrumbs' => $this->catalogBreadcrumbs($categoryMeta),
            ];
        }

        if ($validBrand !== null && $categoryMeta === null) {
            return [
                'title' => $validBrand.' — Katalog Produk | Planet Shoes Purwokerto',
                'description' => 'Telusuri koleksi '.$validBrand.' di katalog Planet Shoes Purwokerto & Purbalingga.',
                'robots' => 'noindex, follow',
                'canonicalPath' => $validBrand === 'Adidas' ? '/brand' : '/brand?brand='.rawurlencode($validBrand),
                'breadcrumbs' => [
                    ['name' => 'Beranda', 'path' => '/'],
                    ['name' => 'Katalog', 'path' => '/katalog'],
                    ['name' => $validBrand, 'path' => '/katalog?brand='.rawurlencode($validBrand)],
                ],
            ];
        }

        if ($validBrand !== null && $categoryMeta !== null) {
            return [
                'title' => $validBrand.' · '.$categoryMeta['label'].' — Planet Shoes Purwokerto',
                'description' => 'Koleksi '.$categoryMeta['label'].' dari brand '.$validBrand.' di Planet Shoes Purwokerto & Purbalingga.',
                'robots' => 'noindex, follow',
                'canonicalPath' => '/katalog?category='.rawurlencode($categoryMeta['value']),
                'breadcrumbs' => $this->catalogBreadcrumbs($categoryMeta),
            ];
        }

        $basePath = $categoryMeta !== null
            ? '/katalog?category='.rawurlencode($categoryMeta['value'])
            : '/katalog';
        $pageUrl = static function (int $targetPage) use ($basePath, $categoryMeta): string {
            if ($targetPage <= 1) {
                return $basePath;
            }

            return $basePath.($categoryMeta !== null ? '&page=' : '?page=').$targetPage;
        };

        $prevPath = $pageNumber > 1 ? $pageUrl($pageNumber - 1) : null;
        $nextPath = ($lastPage !== null && $pageNumber < $lastPage) ? $pageUrl($pageNumber + 1) : null;

        if ($categoryMeta !== null) {
            $isCanonicalCategory = $rawCategory === $categoryMeta['value'];
            $isDuplicatePageOne = $rawPage === '1';
            $baseTitle = $categoryMeta['title'] ?? $categoryMeta['label'].' | Planet Shoes Purwokerto';
            $baseDesc = $categoryMeta['description'] ?? 'Temukan koleksi '.$categoryMeta['label'].' di Planet Shoes Purwokerto & Purbalingga.';

            return [
                'title' => $pageNumber > 1 ? 'Halaman '.$pageNumber.' — '.$baseTitle : $baseTitle,
                'description' => $pageNumber > 1 ? 'Halaman '.$pageNumber.'. '.$baseDesc : $baseDesc,
                'robots' => ($isCanonicalCategory && ! $isDuplicatePageOne) ? 'index, follow, max-image-preview:large' : 'noindex, follow',
                'canonicalPath' => $pageUrl($pageNumber),
                'prevPath' => $prevPath,
                'nextPath' => $nextPath,
                'breadcrumbs' => $this->catalogBreadcrumbs($categoryMeta),
            ];
        }

        $isDuplicatePageOne = $rawPage === '1';

        return [
            'title' => $pageNumber > 1 ? 'Halaman '.$pageNumber.' — '.$pageMeta['title'] : $pageMeta['title'],
            'description' => $pageNumber > 1 ? 'Halaman '.$pageNumber.'. '.$pageMeta['description'] : $pageMeta['description'],
            'robots' => $isDuplicatePageOne ? 'noindex, follow' : ($pageMeta['robots'] ?? 'index, follow, max-image-preview:large'),
            'canonicalPath' => $pageUrl($pageNumber),
            'prevPath' => $prevPath,
            'nextPath' => $nextPath,
            'breadcrumbs' => $this->catalogBreadcrumbs(null),
        ];
    }

    private function resolveBrands(array $query, array $pageMeta, bool $live, array $context, ?Branch $branch): array
    {
        $rawBrand = is_string($query['brand'] ?? null) ? trim($query['brand']) : '';
        $hasOtherParams = false;
        foreach ($query as $key => $value) {
            if ((string) $key !== 'brand' && $value !== '' && $value !== null) {
                $hasOtherParams = true;
                break;
            }
        }

        if ($rawBrand === '' && ! $hasOtherParams) {
            return [
                'title' => $pageMeta['title'],
                'description' => $pageMeta['description'],
                'robots' => $pageMeta['robots'] ?? 'index, follow, max-image-preview:large',
                'canonicalPath' => '/brand',
                'breadcrumbs' => $this->defaultBreadcrumbs('brands', $pageMeta),
            ];
        }

        $isValid = $rawBrand !== '' && in_array($rawBrand, $live ? $this->publicBrands($branch)->pluck('name')->all() : $this->brandNames(), true);
        if (! $isValid || $hasOtherParams) {
            return [
                'title' => $pageMeta['title'],
                'description' => $pageMeta['description'],
                'robots' => 'noindex, follow',
                'canonicalPath' => '/brand',
                'breadcrumbs' => $this->defaultBreadcrumbs('brands', $pageMeta),
            ];
        }

        $canonicalPath = $rawBrand === 'Adidas' ? '/brand' : '/brand?brand='.rawurlencode($rawBrand);
        $brandCategories = array_values(array_filter(
            is_array($context['brandCategories'] ?? null) ? $context['brandCategories'] : [],
            static fn ($item) => is_string($item) && trim($item) !== ''
        ));
        $categoryHighlight = $brandCategories !== []
            ? ' ('.implode(', ', array_slice($brandCategories, 0, 3)).')'
            : '';

        return [
            'title' => $rawBrand.' Purwokerto & Purbalingga — Koleksi Sepatu & Olahraga | Planet Shoes',
            'description' => 'Temukan koleksi '.$rawBrand.$categoryHighlight.' original di Planet Shoes Purwokerto & Purbalingga. Cek harga, pilihan ukuran EU, dan ketersediaan stok.',
            'robots' => 'index, follow, max-image-preview:large',
            'canonicalPath' => $canonicalPath,
            'breadcrumbs' => [
                ['name' => 'Beranda', 'path' => '/'],
                ['name' => 'Brand', 'path' => '/brand'],
                ['name' => $rawBrand, 'path' => $canonicalPath],
            ],
        ];
    }

    private function buildSchemas(
        string $page,
        ?string $siteUrl,
        ?string $canonicalUrl,
        string $title,
        string $description,
        array $breadcrumbItems,
        array $product
    ): array {
        $site = $this->metadata['site'] ?? [];
        $orgId = ($siteUrl ?? '').'/#organization';
        $websiteId = ($siteUrl ?? '').'/#website';
        $graph = [];

        if ($page === 'home') {
            $org = [
                '@type' => 'Organization',
                '@id' => $orgId,
                'name' => $site['name'] ?? 'Planet Shoes',
                'legalName' => $site['legalName'] ?? 'Planet Shoes Purwokerto',
                'sameAs' => $site['sameAs'] ?? [],
                'contactPoint' => [[
                    '@type' => 'ContactPoint',
                    'contactType' => 'customer service',
                    'telephone' => $site['telephone'] ?? '+62-898-1103-354',
                    'availableLanguage' => ['Indonesian', 'English'],
                    'url' => $site['whatsappUrl'] ?? 'https://wa.me/628981103354',
                ]],
            ];
            if ($siteUrl !== null) {
                $org['url'] = $siteUrl.'/';
                $org['logo'] = [
                    '@type' => 'ImageObject',
                    'url' => $siteUrl.($site['logoPath'] ?? '/assets/551d40425f15fd56.png'),
                ];
                $org['subOrganization'] = [
                    ['@id' => $siteUrl.'/cabang#purwokerto'],
                    ['@id' => $siteUrl.'/cabang#purbalingga'],
                ];
            }
            $graph[] = $org;

            $website = [
                '@type' => 'WebSite',
                '@id' => $websiteId,
                'name' => $site['legalName'] ?? 'Planet Shoes Purwokerto',
                'inLanguage' => 'id-ID',
                'publisher' => ['@id' => $orgId],
            ];
            if ($siteUrl !== null) {
                $website['url'] = $siteUrl.'/';
                $website['potentialAction'] = [
                    '@type' => 'SearchAction',
                    'target' => [
                        '@type' => 'EntryPoint',
                        'urlTemplate' => $siteUrl.'/katalog?q={search_term_string}',
                    ],
                    'query-input' => 'required name=search_term_string',
                ];
            }
            $graph[] = $website;

            $graph[] = $this->buildBranchSchema('purwokerto', $siteUrl, $orgId);
            $graph[] = $this->buildBranchSchema('purbalingga', $siteUrl, $orgId);
        }

        if ($page === 'branches') {
            $graph[] = $this->buildBranchSchema('purwokerto', $siteUrl, $orgId);
            $graph[] = $this->buildBranchSchema('purbalingga', $siteUrl, $orgId);
        }

        if ($page === 'about') {
            $graph[] = [
                '@type' => 'AboutPage',
                'name' => $title,
                'description' => $description,
                'inLanguage' => 'id-ID',
                ...($canonicalUrl !== null ? ['url' => $canonicalUrl] : []),
            ];
            $faqs = $this->metadata['faqs'] ?? [];
            if ($faqs !== []) {
                $graph[] = [
                    '@type' => 'FAQPage',
                    'mainEntity' => array_map(static fn (array $faq): array => [
                        '@type' => 'Question',
                        'name' => $faq['question'],
                        'acceptedAnswer' => [
                            '@type' => 'Answer',
                            'text' => $faq['answer'],
                        ],
                    ], $faqs),
                ];
            }
        }

        if ($page === 'categories') {
            $listItems = [];
            $pos = 1;
            foreach ($this->categoryGroups() as $group) {
                foreach ($group['categories'] as $category) {
                    $item = [
                        '@type' => 'ListItem',
                        'position' => $pos++,
                        'name' => $category['label'],
                    ];
                    if ($siteUrl !== null) {
                        $item['url'] = $siteUrl.'/katalog?category='.rawurlencode($category['value']);
                    }
                    $listItems[] = $item;
                }
            }
            $graph[] = [
                '@type' => 'CollectionPage',
                'name' => $title,
                'description' => $description,
                'inLanguage' => 'id-ID',
                ...($canonicalUrl !== null ? ['url' => $canonicalUrl] : []),
                'mainEntity' => [
                    '@type' => 'ItemList',
                    'numberOfItems' => count($listItems),
                    'itemListElement' => $listItems,
                ],
            ];
        }

        if ($page === 'brands' || $page === 'catalog' || $page === 'events') {
            $collection = [
                '@type' => 'CollectionPage',
                'name' => $title,
                'description' => $description,
                'inLanguage' => 'id-ID',
                ...($canonicalUrl !== null ? ['url' => $canonicalUrl] : []),
            ];
            $listedItems = is_array($product['items'] ?? null) ? $product['items'] : [];
            if (($page === 'catalog' || $page === 'brands') && $listedItems !== []) {
                $itemListElements = [];
                foreach (array_values($listedItems) as $idx => $item) {
                    if (! is_array($item) || empty($item['name']) || empty($item['slug'])) {
                        continue;
                    }
                    $entry = [
                        '@type' => 'ListItem',
                        'position' => $idx + 1,
                        'name' => (string) $item['name'],
                    ];
                    if ($siteUrl !== null) {
                        $entry['url'] = $siteUrl.$this->productPath((string) $item['slug'], $product['branchSlug'] ?? null);
                    }
                    $itemListElements[] = $entry;
                }
                if ($itemListElements !== []) {
                    $collection['mainEntity'] = [
                        '@type' => 'ItemList',
                        'numberOfItems' => count($itemListElements),
                        'itemListElement' => $itemListElements,
                    ];
                }
            }
            $graph[] = $collection;
        }

        if ($page === 'contact') {
            $graph[] = [
                '@type' => 'ContactPage',
                'name' => $title,
                'description' => $description,
                'inLanguage' => 'id-ID',
                ...($canonicalUrl !== null ? ['url' => $canonicalUrl] : []),
            ];
        }

        if ($page === 'sizeguide' || $page === 'ai.chat' || str_starts_with($page, 'policies.')) {
            $graph[] = [
                '@type' => 'WebPage',
                'name' => $title,
                'description' => $description,
                'inLanguage' => 'id-ID',
                ...($canonicalUrl !== null ? ['url' => $canonicalUrl] : []),
            ];
        }

        if ($page === 'event' || $page === 'managed-event' || $page === 'certificate') {
            $graph[] = [
                '@type' => 'WebPage',
                'name' => $title,
                'description' => $description,
                'inLanguage' => 'id-ID',
                ...($canonicalUrl !== null ? ['url' => $canonicalUrl] : []),
            ];
            if ($page === 'managed-event' && ! empty($product['startsAt']) && ! empty($product['location'])) {
                $eventSchema = [
                    '@type' => 'Event',
                    'name' => (string) ($product['name'] ?? $title),
                    'description' => $description,
                    'startDate' => (string) $product['startsAt'],
                    'eventStatus' => 'https://schema.org/EventScheduled',
                    'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
                    'location' => [
                        '@type' => 'Place',
                        'name' => (string) $product['location'],
                        'address' => [
                            '@type' => 'PostalAddress',
                            'addressRegion' => 'Jawa Tengah',
                            'addressCountry' => 'ID',
                        ],
                    ],
                ];
                if (! empty($product['endsAt'])) {
                    $eventSchema['endDate'] = (string) $product['endsAt'];
                }
                if ($canonicalUrl !== null) {
                    $eventSchema['url'] = $canonicalUrl;
                }
                if ($siteUrl !== null) {
                    $eventSchema['organizer'] = ['@id' => $orgId];
                }
                $eventImg = $this->absoluteImageUrl((string) ($product['image'] ?? ''), $siteUrl);
                if ($eventImg !== null) {
                    $eventSchema['image'] = $eventImg;
                }
                $graph[] = $eventSchema;
            }
        }

        if ($page === 'product' && $product !== []) {
            $graph[] = $this->buildProductSchema($product, $siteUrl);
        }

        if (count($breadcrumbItems) >= 2 && $siteUrl !== null) {
            $graph[] = [
                '@type' => 'BreadcrumbList',
                'itemListElement' => array_map(static function (array $item, int $index) use ($siteUrl): array {
                    return [
                        '@type' => 'ListItem',
                        'position' => $index + 1,
                        'name' => $item['name'],
                        'item' => $siteUrl.$item['path'],
                    ];
                }, $breadcrumbItems, array_keys($breadcrumbItems)),
            ];
        }

        if ($graph === []) {
            return [];
        }

        return [[
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        ]];
    }

    private function buildBranchSchema(string $branchId, ?string $siteUrl, string $orgId): array
    {
        $branches = $this->metadata['branches'] ?? [];
        $branch = $branches[0] ?? [];
        foreach ($branches as $candidate) {
            if (($candidate['id'] ?? '') === $branchId) {
                $branch = $candidate;
                break;
            }
        }

        $dbBranch = $this->findActiveDbBranch($branchId);
        $override = $this->config['branches'][$branchId] ?? [];
        $streetAddress = trim((string) ($dbBranch?->address ?: ($override['street_address'] ?? '')));
        $postalCode = trim((string) ($override['postal_code'] ?? ''));
        $mapsUrl = trim((string) ($dbBranch?->google_maps_url ?: ($override['maps_url'] ?? ($branch['mapsUrl'] ?? ''))));
        $openingHours = trim((string) ($dbBranch?->opening_hours ?: ($override['opening_hours'] ?? '')));
        $telephone = trim((string) ($dbBranch?->phone ?: ($dbBranch?->whatsapp ?: ($branch['telephone'] ?? ''))));
        $lat = $dbBranch?->latitude ?? ($override['latitude'] ?? null);
        $lng = $dbBranch?->longitude ?? ($override['longitude'] ?? null);

        $address = [
            '@type' => 'PostalAddress',
            'addressLocality' => $branch['locality'] ?? '',
            'addressRegion' => $branch['region'] ?? 'Jawa Tengah',
            'addressCountry' => $branch['country'] ?? 'ID',
        ];
        if ($streetAddress !== '') {
            $address['streetAddress'] = $streetAddress;
        }
        if ($postalCode !== '') {
            $address['postalCode'] = $postalCode;
        }

        $schema = [
            '@type' => 'SportingGoodsStore',
            'name' => (string) ($dbBranch?->name ?: ($branch['name'] ?? 'Planet Shoes')),
            'address' => $address,
            'areaServed' => $branch['areaServed'] ?? [],
            'currenciesAccepted' => 'IDR',
            'hasMap' => $mapsUrl,
            'sameAs' => array_values(array_filter([$branch['instagram'] ?? null])),
        ];

        if ($siteUrl !== null) {
            $schema['@id'] = $siteUrl.'/cabang#'.$branchId;
            $schema['url'] = $siteUrl.'/cabang#'.$branchId;
            if ($branchId === Branch::PURWOKERTO) {
                $schema['image'] = $siteUrl.'/assets/04d1f2180453be51.webp';
            }
            $schema['parentOrganization'] = ['@id' => $orgId];
        }
        if ($telephone !== '') {
            $schema['telephone'] = $telephone;
        }
        if ($lat !== null && $lng !== null && is_numeric($lat) && is_numeric($lng)) {
            $schema['geo'] = [
                '@type' => 'GeoCoordinates',
                'latitude' => (float) $lat,
                'longitude' => (float) $lng,
            ];
        }
        // Convert an explicit daily schedule. Keep other saved hours in their existing field.
        $time = '((?:[01][0-9]|2[0-3])[.:][0-5][0-9])';
        if (preg_match('/^(?:Mo-Su|Setiap hari) '.$time.'\s*[-\x{2013}]\s*'.$time.'(?: WIB)?$/iu', $openingHours, $hours)) {
            $opens = str_replace('.', ':', $hours[1]);
            $closes = str_replace('.', ':', $hours[2]);
            $schema['openingHours'] = 'Mo-Su '.$opens.'-'.$closes;
            $schema['openingHoursSpecification'] = [[
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
                'opens' => $opens,
                'closes' => $closes,
            ]];
        } elseif ($openingHours !== '') {
            $schema['openingHours'] = $openingHours;
        }

        return $schema;
    }

    private function findActiveDbBranch(string $slug): ?Branch
    {
        try {
            if (! Schema::hasTable('branches')) {
                return null;
            }

            return Branch::query()->where('slug', $slug)->where('is_active', true)->first();
        } catch (\Throwable) {
            return null;
        }
    }

    private function renderHeadHtml(array $data): string
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $siteName = $this->metadata['site']['name'] ?? 'Planet Shoes';
        $locale = $this->metadata['site']['locale'] ?? 'id_ID';
        $ogImageAlt = $this->metadata['site']['ogImageAlt'] ?? $siteName;
        $ogImageW = (string) ($this->metadata['site']['ogImageWidth'] ?? 1200);
        $ogImageH = (string) ($this->metadata['site']['ogImageHeight'] ?? 630);

        $lines = [
            '<title>'.$e($data['title']).'</title>',
            '<meta name="description" content="'.$e($data['description']).'">',
            '<meta name="robots" content="'.$e($data['robots']).'">',
        ];

        if (! empty($this->config['google_site_verification'])) {
            $lines[] = '<meta name="google-site-verification" content="'.$e((string) $this->config['google_site_verification']).'">';
        }
        if (! empty($this->config['bing_site_verification'])) {
            $lines[] = '<meta name="msvalidate.01" content="'.$e((string) $this->config['bing_site_verification']).'">';
        }
        if (! empty($data['canonicalUrl'])) {
            $lines[] = '<link rel="canonical" href="'.$e($data['canonicalUrl']).'">';
        }
        if (! empty($data['prevUrl'])) {
            $lines[] = '<link rel="prev" href="'.$e($data['prevUrl']).'">';
        }
        if (! empty($data['nextUrl'])) {
            $lines[] = '<link rel="next" href="'.$e($data['nextUrl']).'">';
        }

        $lines[] = '<meta property="og:type" content="'.$e($data['ogType']).'">';
        $lines[] = '<meta property="og:locale" content="'.$e($locale).'">';
        $lines[] = '<meta property="og:site_name" content="'.$e($siteName).'">';
        $lines[] = '<meta property="og:title" content="'.$e($data['title']).'">';
        $lines[] = '<meta property="og:description" content="'.$e($data['description']).'">';
        if (! empty($data['canonicalUrl'])) {
            $lines[] = '<meta property="og:url" content="'.$e($data['canonicalUrl']).'">';
        }
        if (! empty($data['ogImageUrl'])) {
            $lines[] = '<meta property="og:image" content="'.$e($data['ogImageUrl']).'">';
            if (empty($data['productImage'])) {
                $lines[] = '<meta property="og:image:width" content="'.$ogImageW.'">';
                $lines[] = '<meta property="og:image:height" content="'.$ogImageH.'">';
            }
            $lines[] = '<meta property="og:image:alt" content="'.$e($data['productImage'] ? $data['productName'] : $ogImageAlt).'">';
        }

        $productMeta = is_array($data['product'] ?? null) ? $data['product'] : [];
        if ($data['page'] === 'product' && $productMeta !== []) {
            if (! empty($productMeta['brand'])) {
                $lines[] = '<meta property="product:brand" content="'.$e((string) $productMeta['brand']).'">';
            }
            if (isset($productMeta['price']) && is_numeric($productMeta['price']) && (float) $productMeta['price'] > 0) {
                $lines[] = '<meta property="product:price:amount" content="'.$e((string) (float) $productMeta['price']).'">';
                $lines[] = '<meta property="product:price:currency" content="IDR">';
                $availability = ($productMeta['soldOut'] ?? true) === false ? 'in stock' : 'out of stock';
                $lines[] = '<meta property="product:availability" content="'.$availability.'">';
            }
        }

        $lines[] = '<meta name="twitter:card" content="summary_large_image">';
        $lines[] = '<meta name="twitter:title" content="'.$e($data['title']).'">';
        $lines[] = '<meta name="twitter:description" content="'.$e($data['description']).'">';
        if (! empty($data['ogImageUrl'])) {
            $lines[] = '<meta name="twitter:image" content="'.$e($data['ogImageUrl']).'">';
        }

        if ($data['page'] === 'home') {
            $lines[] = '<link rel="preload" as="image" href="/assets/6f5515a5e2a7de21.webp" imagesrcset="/assets/6f5515a5e2a7de21-1280.webp 1280w, /assets/6f5515a5e2a7de21.webp 1920w" imagesizes="100vw" media="(min-width: 651px)" fetchpriority="high">';
            $lines[] = '<link rel="preload" as="image" href="/assets/3a00c57e38c5087c.webp" media="(max-width: 650px)" fetchpriority="high">';
        } elseif ($data['page'] === 'product' && is_array($productMeta['storefrontImage'] ?? null) && ! empty($productMeta['storefrontImage']['src'])) {
            $preloadAttrs = 'rel="preload" as="image" href="'.$e((string) $productMeta['storefrontImage']['src']).'"';
            if (! empty($productMeta['storefrontImage']['srcset'])) {
                $preloadAttrs .= ' imagesrcset="'.$e((string) $productMeta['storefrontImage']['srcset']).'" imagesizes="'.$e(ProductImageDelivery::DETAIL_SIZES).'"';
            }
            $lines[] = '<link '.$preloadAttrs.' fetchpriority="high">';
        }

        $ga4 = trim((string) ($this->config['ga4_measurement_id'] ?? ''));
        if ($ga4 !== '' && preg_match('/^G-[A-Z0-9]+$/', $ga4) && ! empty($data['canonicalUrl']) && ! str_contains($data['robots'], 'noindex')) {
            $lines[] = '<meta name="planet-shoes-ga4" content="'.$e($ga4).'">';
        }

        foreach ($data['schemas'] as $schema) {
            $json = json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
            if ($json !== false) {
                $lines[] = '<script type="application/ld+json">'.$json.'</script>';
            }
        }

        return implode("\n", $lines);
    }

    private function absoluteImageUrl(string $image, ?string $siteUrl): ?string
    {
        if ($image === '' || $siteUrl === null) {
            return null;
        }
        if (str_starts_with($image, 'https://')) {
            return $this->isLocalOrPrivateHost((string) parse_url($image, PHP_URL_HOST)) ? null : $image;
        }
        if (str_starts_with($image, '/') && ! str_starts_with($image, '//')) {
            return $siteUrl.$image;
        }

        return null;
    }

    private function publicCategories(?Branch $branch): Collection
    {
        return Category::query()->where('is_active', true)
            ->whereHas('products', fn ($query) => $query->public()->forBranch($branch))->orderBy('name')->get(['name', 'slug', 'updated_at']);
    }

    private function publicBrands(?Branch $branch): Collection
    {
        return Brand::query()->where('is_active', true)
            ->whereHas('products', fn ($query) => $query->public()->forBranch($branch))->orderBy('name')->get(['name', 'updated_at']);
    }

    private function buildProductTitle(array $product): string
    {
        $custom = trim(strip_tags((string) ($product['metaTitle'] ?? '')));
        if ($custom !== '') {
            return $custom;
        }

        $name = trim(strip_tags((string) ($product['name'] ?? 'Detail Produk')));
        $brand = trim(strip_tags((string) ($product['brand'] ?? '')));
        $category = trim(strip_tags((string) ($product['category'] ?? '')));

        $suffixParts = [];
        if ($brand !== '' && mb_stripos($name, $brand) === false) {
            $suffixParts[] = $brand;
        }
        if ($category !== '' && mb_stripos($name, $category) === false && mb_strlen($name.' '.implode(' ', $suffixParts)) < 36) {
            $suffixParts[] = $category;
        }

        $descriptor = $suffixParts !== [] ? ' — '.implode(' ', $suffixParts) : '';

        return $name.$descriptor.' | '.($product['branchName'] ?? 'Planet Shoes Purwokerto');
    }

    private function buildProductDescription(array $product): string
    {
        $custom = trim(strip_tags((string) ($product['metaDescription'] ?? '')));
        if ($custom !== '') {
            return $custom;
        }

        $name = trim(strip_tags((string) ($product['name'] ?? 'Produk')));
        $brand = trim(strip_tags((string) ($product['brand'] ?? '')));
        $rawDesc = preg_replace('/\s+/', ' ', trim(strip_tags((string) ($product['description'] ?? '')))) ?? '';

        $facts = [];
        if (isset($product['price']) && is_numeric($product['price']) && (float) $product['price'] > 0) {
            $facts[] = 'Harga Rp'.number_format((float) $product['price'], 0, ',', '.');
        }
        $sizes = array_values(array_filter(
            is_array($product['sizes'] ?? null) ? $product['sizes'] : [],
            static fn ($s) => is_string($s) && trim($s) !== ''
        ));
        if ($sizes !== []) {
            $sizeText = count($sizes) > 1
                ? 'Ukuran '.($sizes[0] === 'One size' ? 'One size' : $sizes[0].'–'.$sizes[count($sizes) - 1])
                : 'Ukuran '.$sizes[0];
            $facts[] = $sizeText;
        }
        if (array_key_exists('soldOut', $product)) {
            $facts[] = ($product['soldOut'] === false) ? 'Stok tersedia' : 'Stok habis';
        }

        $factSentence = $facts !== [] ? implode(', ', $facts).'. ' : '';
        $storeName = $product['branchName'] ?? 'Planet Shoes Purwokerto & Purbalingga';
        $storeTail = 'Tersedia di '.$storeName.'.';

        if ($rawDesc !== '') {
            $base = rtrim($rawDesc, '. ').'. ';
            $combined = trim($base.$factSentence.$storeTail);

            return mb_strlen($combined) > 160 ? rtrim(mb_substr($combined, 0, 157)).'...' : $combined;
        }

        $brandText = ($brand !== '' && mb_stripos($name, $brand) === false) ? ' '.$brand : '';

        return trim("Beli {$name}{$brandText} original di {$storeName}. {$factSentence}Cek detail & pesan online.");
    }

    private function publicCategoryMap(?Branch $branch): array
    {
        $static = $this->categoryMap();
        $map = [];
        $aliases = [];
        foreach ($this->publicCategories($branch) as $category) {
            $name = $category->name;
            $meta = $static[$name]
                ?? collect($static)->first(static fn (array $item): bool => mb_strtolower((string) ($item['label'] ?? '')) === mb_strtolower($name))
                ?? [
                    'value' => $name,
                    'label' => $name,
                    'title' => $name.' Purwokerto & Purbalingga — Koleksi | Planet Shoes',
                    'description' => 'Temukan koleksi '.$name.' original di Planet Shoes Purwokerto & Purbalingga. Cek harga, ukuran, dan ketersediaan stok.',
                ];
            // Index the name used by the real catalog; existing slug/label aliases
            // canonicalize to this single collection URL.
            $alias = $meta['value'];
            $meta['value'] = $name;
            $map[$name] = $meta;
            $aliases[$alias] = $aliases[$category->slug] = $meta;
            if (! empty($meta['label']) && $meta['label'] !== $name) {
                $aliases[$meta['label']] = $meta;
            }
        }

        return $map + $aliases;
    }

    private function categoryMap(): array
    {
        $map = [];
        foreach ($this->categoryGroups() as $group) {
            foreach ($group['categories'] as $category) {
                $map[$category['value']] = $category;
            }
        }

        return $map;
    }

    private function defaultBreadcrumbs(string $page, array $pageMeta): array
    {
        $labels = [
            'categories' => 'Kategori',
            'brands' => 'Brand',
            'catalog' => 'Katalog',
            'branches' => 'Cabang',
            'about' => 'Tentang Kami',
            'contact' => 'Kontak',
            'ai.chat' => 'Planet AI',
            'sizeguide' => 'Panduan Ukuran',
            'policies.privacy' => 'Kebijakan Privasi',
            'policies.terms' => 'Syarat dan Ketentuan',
            'policies.returns' => 'Kebijakan Retur dan Refund',
            'policies.shipping' => 'Kebijakan Pengiriman',
            'policies.cookies' => 'Kebijakan Cookie',
            'policies.warranty' => 'Kebijakan Garansi',
            'events' => 'Event',
            'event' => 'Sunday 5K Run',
        ];
        if (! isset($labels[$page])) {
            return [];
        }
        if ($page === 'event') {
            return [
                ['name' => 'Beranda', 'path' => '/'],
                ['name' => 'Event', 'path' => '/kegiatan'],
                ['name' => $labels[$page], 'path' => $pageMeta['path'] ?? '/kegiatan/sunday-5k-run'],
            ];
        }

        return [
            ['name' => 'Beranda', 'path' => '/'],
            ['name' => $labels[$page], 'path' => $pageMeta['path'] ?? '/'],
        ];
    }

    private function catalogBreadcrumbs(?array $categoryMeta): array
    {
        $items = [
            ['name' => 'Beranda', 'path' => '/'],
            ['name' => 'Katalog', 'path' => '/katalog'],
        ];
        if ($categoryMeta !== null) {
            $items[] = [
                'name' => $categoryMeta['label'],
                'path' => '/katalog?category='.rawurlencode($categoryMeta['value']),
            ];
        }

        return $items;
    }

    private function isLocalOrPrivateHost(string $host): bool
    {
        $bare = trim($host, '[]');
        if (in_array($bare, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            return true;
        }
        if (! str_contains($bare, '.') || filter_var($bare, FILTER_VALIDATE_IP)) {
            return true;
        }
        foreach (['.localhost', '.local', '.test', '.invalid', '.vercel.app', '.netlify.app', '.onrender.com', '.pages.dev'] as $suffix) {
            if (str_ends_with($bare, $suffix)) {
                return true;
            }
        }

        return false;
    }
}
