<?php

namespace App\Services;

use Illuminate\Http\Request;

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
            $sections[] = '<section class="category-directory-group"><h3>'.$e((string) $group['name']).'</h3><div class="menu-category-links">'.implode('', $links).'</div></section>';
        }

        return implode('', $sections);
    }

    public function renderBrandDirectoryHtml(): string
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $items = [];

        foreach ($this->brandNames() as $name) {
            $slug = str_replace(' ', '-', strtolower($name));
            $href = '/brand?brand='.rawurlencode($name);
            $items[] = '<a class="brand-directory-item" href="'.$e($href).'"><span class="brand-tile brand-'.$e($slug).'"><span class="brand-name">'.$e($name).'</span></span><span class="brand-caption">'.$e($name).'</span></a>';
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
        if (! in_array($scheme, ['http', 'https'], true) || $this->isLocalOrPrivateHost($host)) {
            return null;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return $scheme.'://'.$host.$port;
    }

    public function isSiteIndexable(): bool
    {
        $siteUrl = $this->resolveSiteUrl();
        if ($siteUrl === null) {
            return false;
        }

        $explicit = $this->config['indexable'] ?? null;
        if (is_bool($explicit)) {
            return $explicit;
        }

        return ($this->config['app_env'] ?? app()->environment()) === 'production';
    }

    public function resolveForRequest(string $page, Request $request, array $product = []): array
    {
        return $this->resolve($page, $request->query(), $product);
    }

    public function resolve(string $page, array $query = [], array $product = []): array
    {
        $pages = $this->metadata['pages'] ?? [];
        $pageMeta = $pages[$page] ?? $pages['home'];

        $title = $pageMeta['title'];
        $description = $pageMeta['description'];
        $robots = $pageMeta['robots'] ?? 'index, follow, max-image-preview:large';
        $canonicalPath = $pageMeta['path'] ?? '/';
        $ogType = $pageMeta['ogType'] ?? 'website';
        $breadcrumbItems = $this->defaultBreadcrumbs($page, $pageMeta);

        if ($page === 'catalog') {
            $resolved = $this->resolveCatalog($query, $pageMeta);
            $title = $resolved['title'];
            $description = $resolved['description'];
            $robots = $resolved['robots'];
            $canonicalPath = $resolved['canonicalPath'];
            $breadcrumbItems = $resolved['breadcrumbs'];
        } elseif ($page === 'brands') {
            $resolved = $this->resolveBrands($query, $pageMeta);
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
        } elseif ($page === 'product' && $product !== []) {
            $name = (string) ($product['name'] ?? 'Detail Produk');
            $slug = (string) ($product['slug'] ?? $product['id'] ?? '');
            $brand = (string) ($product['brand'] ?? '');
            $category = (string) ($product['category'] ?? '');
            $title = $name.($brand !== '' ? ' — '.$brand : '').' | Planet Shoes Purwokerto';
            $description = (string) ($product['description'] ?? ('Temukan '.$name.' kategori '.$category.' di Planet Shoes Purwokerto & Purbalingga.'));
            $canonicalPath = '/produk/'.rawurlencode($slug);
            $robots = 'index, follow, max-image-preview:large';
            $breadcrumbItems = [
                ['name' => 'Beranda', 'path' => '/'],
                ['name' => 'Katalog', 'path' => '/katalog'],
                ['name' => $name, 'path' => $canonicalPath],
            ];
        }

        if (! $this->isSiteIndexable()) {
            $robots = 'noindex, nofollow';
        }

        $siteUrl = $this->resolveSiteUrl();
        $canonicalUrl = $siteUrl !== null ? $siteUrl.$canonicalPath : null;
        $ogImageUrl = ($siteUrl !== null ? $siteUrl : '').($this->metadata['site']['ogImagePath'] ?? '/assets/og-planet-shoes.jpg');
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
            'ogImageUrl' => $ogImageUrl,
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

    public function buildRobotsTxt(): string
    {
        if (! $this->isSiteIndexable()) {
            return "User-agent: *\nDisallow: /\n";
        }

        $siteUrl = $this->resolveSiteUrl();
        $lines = [
            'User-agent: *',
            'Allow: /',
            'Disallow: /admin',
            'Disallow: /api/',
            'Disallow: /up',
            '',
            'Sitemap: '.$siteUrl.'/sitemap.xml',
        ];

        return implode("\n", $lines)."\n";
    }

    public function buildSitemapXml(): array
    {
        $siteUrl = $this->resolveSiteUrl();
        $indexable = $this->isSiteIndexable();

        if (! $indexable || $siteUrl === null) {
            return [
                'indexable' => false,
                'xml' => '<?xml version="1.0" encoding="UTF-8"?>'."\n"
                    ."<!-- Set APP_ENV=production and SEO_CANONICAL_URL to a public HTTPS domain to populate URLs -->\n"
                    .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>'."\n",
            ];
        }

        $urls = [];
        foreach (($this->metadata['pages'] ?? []) as $page) {
            if (! ($page['sitemap'] ?? false)) {
                continue;
            }
            $urls[] = [
                'loc' => $siteUrl.($page['path'] ?? '/'),
                'changefreq' => $page['changefreq'] ?? 'weekly',
                'priority' => $page['priority'] ?? '0.7',
            ];
        }

        foreach ($this->categoryGroups() as $group) {
            foreach ($group['categories'] as $category) {
                $urls[] = [
                    'loc' => $siteUrl.'/katalog?category='.rawurlencode($category['value']),
                    'changefreq' => 'weekly',
                    'priority' => '0.8',
                ];
            }
        }

        foreach ($this->brandNames() as $brand) {
            if ($brand === 'Adidas') {
                continue;
            }
            $urls[] = [
                'loc' => $siteUrl.'/brand?brand='.rawurlencode($brand),
                'changefreq' => 'weekly',
                'priority' => '0.7',
            ];
        }

        $entries = array_map(static function (array $item): string {
            $loc = htmlspecialchars($item['loc'], ENT_XML1 | ENT_COMPAT, 'UTF-8');

            return "  <url>\n"
                ."    <loc>{$loc}</loc>\n"
                ."    <changefreq>{$item['changefreq']}</changefreq>\n"
                ."    <priority>{$item['priority']}</priority>\n"
                .'  </url>';
        }, $urls);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n"
            .implode("\n", $entries)."\n"
            .'</urlset>'."\n";

        return ['indexable' => true, 'xml' => $xml];
    }

    public function buildProductSchema(array $product, ?string $siteUrl = null): array
    {
        $slug = (string) ($product['slug'] ?? $product['id'] ?? '');
        $url = ($siteUrl ?? '').'/produk/'.rawurlencode($slug);
        $schema = [
            '@type' => 'Product',
            'name' => (string) ($product['name'] ?? ''),
            'url' => $url,
        ];

        if (! empty($product['description'])) {
            $schema['description'] = (string) $product['description'];
        }
        if (! empty($product['image'])) {
            $image = (string) $product['image'];
            $schema['image'] = str_starts_with($image, 'http') ? $image : (($siteUrl ?? '').$image);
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
            $inStock = ! ($product['soldOut'] ?? false);
            $offer = [
                '@type' => 'Offer',
                'priceCurrency' => 'IDR',
                'price' => (float) $product['price'],
                'availability' => $inStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'url' => $url,
            ];
            if ($siteUrl !== null) {
                $offer['seller'] = ['@id' => $siteUrl.'/#organization'];
            }
            $schema['offers'] = $offer;
        }

        return $schema;
    }

    private function resolveCatalog(array $query, array $pageMeta): array
    {
        $categoryMap = $this->categoryMap();
        $validBrands = $this->brandNames();
        $allowedKeys = ['category', 'brand', 'q', 'size', 'minimum', 'maximum', 'sort'];

        $rawCategory = is_string($query['category'] ?? null) ? trim($query['category']) : '';
        $rawBrand = is_string($query['brand'] ?? null) ? trim($query['brand']) : '';
        $rawSearch = is_string($query['q'] ?? null) ? trim($query['q']) : '';
        $rawSize = is_string($query['size'] ?? null) ? trim($query['size']) : '';
        $rawMin = is_string($query['minimum'] ?? null) ? trim($query['minimum']) : '';
        $rawMax = is_string($query['maximum'] ?? null) ? trim($query['maximum']) : '';
        $rawSort = is_string($query['sort'] ?? null) ? trim($query['sort']) : '';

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
        $hasFacetParams = $rawSearch !== '' || $rawSize !== '' || $rawMin !== '' || $rawMax !== '' || ($rawSort !== '' && $rawSort !== 'featured');

        if ($hasUnknownParam || $invalidCategory || $invalidBrand || $hasFacetParams) {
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
                $title = $categoryMeta['title'];
                $description = $categoryMeta['description'];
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

        if ($categoryMeta !== null) {
            return [
                'title' => $categoryMeta['title'],
                'description' => $categoryMeta['description'],
                'robots' => 'index, follow, max-image-preview:large',
                'canonicalPath' => '/katalog?category='.rawurlencode($categoryMeta['value']),
                'breadcrumbs' => $this->catalogBreadcrumbs($categoryMeta),
            ];
        }

        return [
            'title' => $pageMeta['title'],
            'description' => $pageMeta['description'],
            'robots' => $pageMeta['robots'] ?? 'index, follow, max-image-preview:large',
            'canonicalPath' => '/katalog',
            'breadcrumbs' => $this->catalogBreadcrumbs(null),
        ];
    }

    private function resolveBrands(array $query, array $pageMeta): array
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

        $isValid = $rawBrand !== '' && in_array($rawBrand, $this->brandNames(), true);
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

        return [
            'title' => $rawBrand.' — Koleksi Brand di Planet Shoes Purwokerto',
            'description' => 'Jelajahi koleksi sepatu, apparel, dan perlengkapan olahraga '.$rawBrand.' di Planet Shoes Purwokerto & Purbalingga.',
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
            $graph[] = [
                '@type' => 'CollectionPage',
                'name' => $title,
                'description' => $description,
                'inLanguage' => 'id-ID',
                ...($canonicalUrl !== null ? ['url' => $canonicalUrl] : []),
            ];
        }

        if ($page === 'event') {
            $graph[] = [
                '@type' => 'WebPage',
                'name' => $title,
                'description' => $description,
                'inLanguage' => 'id-ID',
                ...($canonicalUrl !== null ? ['url' => $canonicalUrl] : []),
            ];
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

        $override = $this->config['branches'][$branchId] ?? [];
        $address = [
            '@type' => 'PostalAddress',
            'addressLocality' => $branch['locality'] ?? '',
            'addressRegion' => $branch['region'] ?? 'Jawa Tengah',
            'addressCountry' => $branch['country'] ?? 'ID',
        ];
        if (! empty($override['street_address'])) {
            $address['streetAddress'] = (string) $override['street_address'];
        }
        if (! empty($override['postal_code'])) {
            $address['postalCode'] = (string) $override['postal_code'];
        }

        $schema = [
            '@type' => 'SportingGoodsStore',
            'name' => $branch['name'] ?? 'Planet Shoes',
            'address' => $address,
            'areaServed' => $branch['areaServed'] ?? [],
            'hasMap' => ! empty($override['maps_url']) ? (string) $override['maps_url'] : ($branch['mapsUrl'] ?? ''),
            'sameAs' => array_values(array_filter([$branch['instagram'] ?? null])),
        ];

        if ($siteUrl !== null) {
            $schema['@id'] = $siteUrl.'/cabang#'.$branchId;
            $schema['url'] = $siteUrl.'/cabang#'.$branchId;
            $schema['image'] = $siteUrl.'/assets/04d1f2180453be51.png';
            $schema['parentOrganization'] = ['@id' => $orgId];
        }
        if (! empty($branch['telephone'])) {
            $schema['telephone'] = $branch['telephone'];
        }
        if (isset($override['latitude'], $override['longitude']) && is_numeric($override['latitude']) && is_numeric($override['longitude'])) {
            $schema['geo'] = [
                '@type' => 'GeoCoordinates',
                'latitude' => (float) $override['latitude'],
                'longitude' => (float) $override['longitude'],
            ];
        }
        if (! empty($override['opening_hours'])) {
            $schema['openingHours'] = (string) $override['opening_hours'];
        }

        return $schema;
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
            $lines[] = '<meta property="og:image:width" content="'.$ogImageW.'">';
            $lines[] = '<meta property="og:image:height" content="'.$ogImageH.'">';
            $lines[] = '<meta property="og:image:alt" content="'.$e($ogImageAlt).'">';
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
        }

        $ga4 = trim((string) ($this->config['ga4_measurement_id'] ?? ''));
        if ($ga4 !== '' && preg_match('/^G-[A-Z0-9]+$/', $ga4) && $this->isSiteIndexable()) {
            $lines[] = '<script async src="https://www.googletagmanager.com/gtag/js?id='.$e($ga4).'"></script>';
            $lines[] = '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag(\'js\',new Date());gtag(\'config\',\''.$e($ga4).'\');</script>';
        }

        foreach ($data['schemas'] as $schema) {
            $json = json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
            if ($json !== false) {
                $lines[] = '<script type="application/ld+json">'.$json.'</script>';
            }
        }

        return implode("\n", $lines);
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
        foreach (['.localhost', '.local', '.test', '.invalid'] as $suffix) {
            if (str_ends_with($bare, $suffix)) {
                return true;
            }
        }
        if (filter_var($bare, FILTER_VALIDATE_IP)) {
            return filter_var($bare, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        }

        return false;
    }
}
