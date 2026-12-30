<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use App\Services\SeoManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_indexable_pages_have_unique_metadata_and_json_ld_in_production(): void
    {
        config([
            'app.env' => 'production',
            'seo.canonical_url' => 'https://planetshoes.example.id',
            'seo.indexable' => true,
        ]);

        $seo = new SeoManager(null, array_merge(config('seo'), ['app_env' => 'production']));
        $home = $seo->resolve('home');
        $branches = $seo->resolve('branches');

        $this->assertTrue($home['indexable']);
        $this->assertNotSame($home['title'], $branches['title']);
        $this->assertNotSame($home['description'], $branches['description']);
        $this->assertSame('https://planetshoes.example.id/', $home['canonicalUrl']);
        $this->assertCount(1, $home['schemas']);
    }

    public function test_robots_and_sitemap_endpoints_enforce_environment_and_indexability(): void
    {
        $this->withoutVite();

        config([
            'app.env' => 'production',
            'seo.canonical_url' => 'https://planetshoes.example.id',
            'seo.indexable' => true,
        ]);

        $this->get('https://planetshoes.example.id/robots.txt')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
            ->assertSee('Sitemap: https://planetshoes.example.id/sitemap.xml', false);

        $this->get('https://planetshoes.example.id/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=utf-8')
            ->assertSee('https://planetshoes.example.id/cabang', false)
            ->assertDontSee('https://planetshoes.example.id/keranjang', false)
            ->assertDontSee('https://planetshoes.example.id/masuk', false);

        $this->get('https://planetshoes.example.id/keranjang')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow');
        $this->get('https://planetshoes.example.id/masuk')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('https://planetshoes.example.id/katalog?q=sepatu')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow');
    }

    public function test_localhost_never_leaks_into_sitemap_or_canonicals(): void
    {
        config([
            'app.env' => 'local',
            'seo.canonical_url' => 'http://127.0.0.1:4173',
            'seo.indexable' => null,
        ]);

        $this->get('/robots.txt')->assertOk()->assertSee("Disallow: /\n", false);
        $this->get('/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('127.0.0.1', false);
    }

    public function test_production_host_gate_rejects_preview_even_with_indexing_enabled(): void
    {
        config(['app.env' => 'production', 'seo.canonical_url' => 'https://planetshoes.id', 'seo.indexable' => true]);
        $this->get('https://preview.planetshoes.id/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee('rel="canonical"', false);
        $this->get('https://preview.planetshoes.id/sitemap.xml')->assertOk()->assertDontSee('<loc>', false);
        $this->get('https://planetshoes.id/admin/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        config(['app.env' => 'local']);
        $this->get('https://planetshoes.id/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('https://planetshoes.id/robots.txt')->assertSee('Disallow: /', false);
    }

    public function test_live_sitemap_and_product_metadata_match_public_database_records(): void
    {
        config(['app.env' => 'production', 'seo.canonical_url' => 'https://planetshoes.id', 'seo.indexable' => true]);
        $category = Category::create(['name' => 'Sepatu Running', 'slug' => 'sepatu-running', 'is_active' => true]);
        $brand = Brand::create(['name' => 'Brand QA', 'slug' => 'brand-qa', 'is_active' => true]);
        $product = Product::create(['category_id' => $category->id, 'brand_id' => $brand->id, 'name' => 'Sepatu Uji SEO', 'slug' => 'sepatu-uji-seo', 'description' => 'Deskripsi produk asli.', 'meta_title' => 'Sepatu Uji SEO | Planet Shoes', 'meta_description' => 'Meta deskripsi SEO asli.', 'status' => 'active']);
        $product->images()->create(['path' => 'products/seo-qa.webp', 'is_primary' => true, 'is_active' => true]);
        $variant = $product->variants()->create(['sku' => 'SEO-QA-42', 'size' => '42', 'price' => 350000, 'is_active' => true]);
        $variant->inventory()->create(['quantity_on_hand' => 3]);
        Product::create(['category_id' => $category->id, 'name' => 'Draft', 'slug' => 'draft-seo', 'status' => 'draft']);
        Category::create(['name' => 'Kosong', 'slug' => 'kosong', 'is_active' => true]);
        Event::create(['slug' => 'event-publik-qa', 'title_id' => 'Event QA', 'status' => 'published', 'is_published' => true, 'is_active' => true]);
        Event::create(['slug' => 'event-draft-qa', 'title_id' => 'Draft QA', 'status' => 'draft', 'is_published' => false, 'is_active' => true]);
        $sitemap = $this->get('https://planetshoes.id/sitemap.xml')->assertOk()->getContent();
        $xml = simplexml_load_string($sitemap);
        $urls = array_map('strval', iterator_to_array($xml->xpath('//*[local-name()="loc"]')));
        $this->assertContains('https://planetshoes.id/produk/sepatu-uji-seo', $urls);
        $this->assertContains('https://planetshoes.id/katalog?category=Sepatu%20Running', $urls);
        $this->assertContains('https://planetshoes.id/brand?brand=Brand%20QA', $urls);
        $this->assertContains('https://planetshoes.id/kegiatan/event-publik-qa', $urls);
        $this->assertStringNotContainsString('draft-seo', $sitemap);
        $this->assertStringNotContainsString('event-draft-qa', $sitemap);
        $this->assertStringNotContainsString('category=Kosong', $sitemap);
        $this->assertSame(count($urls), count(array_unique($urls)));
        $this->get('https://planetshoes.id/katalog?category=Kosong')->assertHeader('X-Robots-Tag', 'noindex, follow');
        $this->get('https://planetshoes.id/katalog?category=Sepatu%20Running&utm_source=qa')->assertOk()->assertSee('href="https://planetshoes.id/katalog?category=Sepatu%20Running"', false)->assertSee('href="https://planetshoes.id/produk/sepatu-uji-seo"', false);
        $this->get('https://planetshoes.id/katalog?category=Sepatu%20Running&color=Hitam')->assertHeader('X-Robots-Tag', 'noindex, follow');
        $response = $this->get('https://planetshoes.id/produk/sepatu-uji-seo')->assertOk()->assertSee('<h1>Sepatu Uji SEO</h1>', false)->assertSee('<title>Sepatu Uji SEO | Planet Shoes</title>', false)->assertSee('content="Meta deskripsi SEO asli."', false);
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $response->getContent(), $matches);
        $graph = json_decode($matches[1], true)['@graph'];
        $schema = collect($graph)->firstWhere('@type', 'Product');
        $this->assertEquals(350000, $schema['offers']['price']);
        $this->assertSame('IDR', $schema['offers']['priceCurrency']);
        $this->assertSame('https://schema.org/InStock', $schema['offers']['availability']);
        $this->assertSame('https://planetshoes.id/storage/products/seo-qa.webp', $schema['image']);
        $variant->inventory()->update(['quantity_on_hand' => 0]);
        $this->get('https://planetshoes.id/produk/sepatu-uji-seo')->assertSee('https://schema.org/OutOfStock', false);
        $product->update(['status' => 'inactive']);
        $this->get('https://planetshoes.id/produk/sepatu-uji-seo')->assertNotFound();
        $this->get('https://planetshoes.id/sitemap.xml')->assertDontSee('sepatu-uji-seo', false);
    }

    public function test_policy_contact_and_sizeguide_pages_are_in_sitemap_and_emit_structured_data(): void
    {
        config(['app.env' => 'production', 'seo.canonical_url' => 'https://planetshoes.id', 'seo.indexable' => true]);

        $sitemap = $this->get('https://planetshoes.id/sitemap.xml')->assertOk()->getContent();
        $expected = [
            '/kebijakan-privasi' => 'WebPage',
            '/syarat-dan-ketentuan' => 'WebPage',
            '/kebijakan-retur' => 'WebPage',
            '/kebijakan-pengiriman' => 'WebPage',
            '/kebijakan-cookie' => 'WebPage',
            '/kebijakan-garansi' => 'WebPage',
            '/kontak' => 'ContactPage',
            '/panduan-ukuran' => 'WebPage',
        ];

        $titles = [];
        $descriptions = [];
        foreach ($expected as $route => $schemaType) {
            $url = 'https://planetshoes.id'.$route;
            $this->assertStringContainsString('<loc>'.$url.'</loc>', $sitemap);

            $response = $this->get($url)->assertOk()
                ->assertSee('<link rel="canonical" href="'.$url.'">', false)
                ->assertSee('<meta name="robots" content="index, follow, max-image-preview:large">', false);

            $html = $response->getContent();
            preg_match('~<title>(.*?)</title>~s', $html, $t);
            preg_match('~<meta name="description" content="([^"]*)"~', $html, $d);
            $this->assertNotEmpty($t[1] ?? '');
            $this->assertNotEmpty($d[1] ?? '');
            $titles[] = $t[1];
            $descriptions[] = $d[1];

            preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $m);
            $this->assertNotEmpty($m[1] ?? '', "Missing JSON-LD on {$route}");
            $types = collect(json_decode($m[1], true)['@graph'] ?? [])->pluck('@type')->all();
            $this->assertContains($schemaType, $types, $route);
            $this->assertContains('BreadcrumbList', $types, $route);
        }

        $this->assertCount(count($expected), array_unique($titles));
        $this->assertCount(count($expected), array_unique($descriptions));
    }

    public function test_private_customer_and_auth_routes_enforce_noindex_without_home_fallback_or_ga4(): void
    {
        config([
            'app.env' => 'production',
            'seo.canonical_url' => 'https://planetshoes.id',
            'seo.indexable' => true,
            'seo.ga4_measurement_id' => 'G-TEST1234',
        ]);

        $customer = Customer::create([
            'name' => 'SEO Customer',
            'email' => 'seo-customer@example.test',
            'password' => 'secret-password',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $routes = [
            '/akun/lupa-kata-sandi' => null,
            '/akun/reset-kata-sandi/qa-token?email=seo-customer%40example.test' => null,
            '/checkout/masuk' => null,
            '/akun' => $customer,
        ];

        foreach ($routes as $route => $user) {
            $request = $user ? $this->actingAs($user, 'customer') : $this;
            $response = $request->get('https://planetshoes.id'.$route)
                ->assertOk()
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
                ->assertDontSee('name="planet-shoes-ga4"', false)
                ->assertDontSee('<link rel="canonical" href="https://planetshoes.id/">', false)
                ->assertDontSee('Planet Shoes Purwokerto — Toko Sepatu', false);

            $this->assertStringNotContainsString('rel="canonical" href="https://planetshoes.id/masuk"', $route === '/checkout/masuk' ? $response->getContent() : '');
        }

        $seo = new SeoManager(null, array_merge(config('seo'), ['app_env' => 'production']));
        $unknown = $seo->resolve('non-existent-route-key');
        $this->assertSame('noindex, nofollow', $unknown['robots']);
        $this->assertFalse($unknown['indexable']);
        $this->assertNull($unknown['canonicalUrl']);
    }

    public function test_sitemap_includes_lastmod_and_image_entries_for_public_products_and_events(): void
    {
        config(['app.env' => 'production', 'seo.canonical_url' => 'https://planetshoes.id', 'seo.indexable' => true]);

        $category = Category::create(['name' => 'Sepatu Running', 'slug' => 'sepatu-running', 'is_active' => true]);
        $brand = Brand::create(['name' => 'Ortuseight', 'slug' => 'ortuseight', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => 'Ortuseight Hyperblast 2',
            'slug' => 'ortuseight-hyperblast-2',
            'status' => 'active',
        ]);
        $product->images()->create([
            'path' => 'products/ortuseight-hyperblast-2-side.webp',
            'alt' => 'Ortuseight Hyperblast 2 tampak samping',
            'is_primary' => true,
            'is_active' => true,
        ]);
        Event::create([
            'slug' => 'purwokerto-fun-run-2026',
            'title_id' => 'Purwokerto Fun Run 2026',
            'banner_path' => 'events/purwokerto-fun-run-2026.webp',
            'status' => 'published',
            'is_published' => true,
            'is_active' => true,
        ]);

        $sitemap = $this->get('https://planetshoes.id/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"', $sitemap);
        $this->assertStringContainsString('<lastmod>', $sitemap);
        $this->assertStringContainsString('<image:loc>https://planetshoes.id/storage/products/ortuseight-hyperblast-2-side.webp</image:loc>', $sitemap);
        $this->assertStringNotContainsString('<image:title>', $sitemap);
        $this->assertStringContainsString('<image:loc>https://planetshoes.id/storage/events/purwokerto-fun-run-2026.webp</image:loc>', $sitemap);
    }

    public function test_sitemap_and_storefront_signals_respect_the_resolved_catalog_branch(): void
    {
        config(['app.env' => 'production', 'seo.canonical_url' => 'https://planetshoes.id', 'seo.indexable' => true]);
        $purwokerto = Branch::create(['slug' => 'purwokerto', 'name' => 'Planet Shoes Purwokerto', 'is_active' => true]);
        $purbalingga = Branch::create(['slug' => 'purbalingga', 'name' => 'Planet Shoes Purbalingga', 'is_active' => true]);
        $inactive = Branch::create(['slug' => 'nonaktif', 'name' => 'Cabang Nonaktif', 'is_active' => false]);
        $category = Category::create(['name' => 'Sepatu Trail Run', 'slug' => 'sepatu-trail-run', 'is_active' => true]);
        $brand = Brand::create(['name' => 'Ortuseight', 'slug' => 'ortuseight', 'is_active' => true]);
        $product = Product::create([
            'branch_id' => $purbalingga->id,
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => 'Sepatu Trail Uji',
            'slug' => 'sepatu-trail-uji',
            'status' => 'active',
        ]);
        $product->variants()->create(['sku' => 'TRAIL-UJI', 'size' => '42', 'price' => 450000, 'is_active' => true]);
        Product::create([
            'branch_id' => $inactive->id,
            'category_id' => $category->id,
            'name' => 'Produk Cabang Nonaktif',
            'slug' => 'produk-cabang-nonaktif',
            'status' => 'active',
        ]);
        $origin = 'https://planetshoes.id';
        $productPath = '/produk/sepatu-trail-uji?cabang=purbalingga';
        $categoryPath = '/katalog?category=Sepatu%20Trail%20Run&cabang=purbalingga';
        $brandPath = '/brand?brand=Ortuseight&cabang=purbalingga';
        $sitemap = simplexml_load_string($this->get($origin.'/sitemap.xml')->assertOk()->getContent());
        $urls = array_map('strval', $sitemap->xpath('//*[local-name()="url"]/*[local-name()="loc"]'));

        $this->assertContains($origin.$productPath, $urls);
        $this->assertContains($origin.$categoryPath, $urls);
        $this->assertContains($origin.$brandPath, $urls);
        $this->assertNotContains($origin.'/produk/sepatu-trail-uji', $urls);
        $this->assertNotContains($origin.'/katalog?category=Sepatu%20Trail%20Run', $urls);
        $this->assertNotContains($origin.'/brand?brand=Ortuseight', $urls);
        $this->assertStringNotContainsString('produk-cabang-nonaktif', implode(' ', $urls));

        $this->get($origin.'/produk/sepatu-trail-uji?cabang='.$purwokerto->slug)->assertNotFound();
        $this->get($origin.'/katalog?category=Sepatu%20Trail%20Run')->assertHeader('X-Robots-Tag', 'noindex, follow');
        $this->get($origin.'/brand?brand=Ortuseight')->assertHeader('X-Robots-Tag', 'noindex, follow');

        foreach ([$categoryPath, $brandPath] as $path) {
            $this->get($origin.$path)->assertOk()
                ->assertSee('<link rel="canonical" href="'.e($origin.$path).'">', false)
                ->assertSee('href="'.$origin.$productPath.'"', false);
        }
        $html = $this->get($origin.$productPath)->assertOk()
            ->assertSee('<link rel="canonical" href="'.$origin.$productPath.'">', false)
            ->assertSee('<meta property="og:url" content="'.$origin.$productPath.'">', false)
            ->getContent();

        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $json);
        $graph = collect(json_decode($json[1], true, flags: JSON_THROW_ON_ERROR)['@graph']);
        $schema = $graph->firstWhere('@type', 'Product');
        $this->assertSame($origin.$productPath, $schema['url']);
        $this->assertSame($origin.$productPath, $schema['offers']['url']);
        $this->get($origin.'/produk/sepatu-trail-uji')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow');
    }

    public function test_configured_www_alias_redirects_to_https_with_the_original_path_and_query(): void
    {
        config(['app.env' => 'production', 'seo.canonical_url' => 'https://planetshoes.id', 'seo.indexable' => true]);

        $uri = '/katalog?category=Sepatu%20Running&page=2';
        $this->get('http://www.planetshoes.id'.$uri)
            ->assertStatus(301)
            ->assertRedirect('https://planetshoes.id'.$uri);
        $this->head('https://www.planetshoes.id/sitemap.xml')
            ->assertStatus(301)
            ->assertRedirect('https://planetshoes.id/sitemap.xml');
        $this->get('https://preview.planetshoes.id/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        config(['app.env' => 'staging']);
        $this->get('https://www.planetshoes.id/robots.txt')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Disallow: /', false);
    }

    public function test_public_utility_endpoints_exclude_json_from_search(): void
    {
        config(['app.env' => 'production', 'seo.canonical_url' => 'https://planetshoes.id', 'seo.indexable' => true]);
        $category = Category::create(['name' => 'Sepatu', 'slug' => 'sepatu', 'is_active' => true]);
        Product::create(['category_id' => $category->id, 'name' => 'Produk Uji', 'slug' => 'produk-uji', 'status' => 'active']);

        foreach (['/produk/produk-uji/ulasan', '/chatbot/status'] as $path) {
            $this->getJson('https://planetshoes.id'.$path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
    }

    public function test_catalog_pagination_emits_self_canonical_and_prev_next_while_blocking_invalid_pages(): void
    {
        config(['app.env' => 'production', 'seo.canonical_url' => 'https://planetshoes.id', 'seo.indexable' => true]);

        $category = Category::create(['name' => 'Sepatu Futsal', 'slug' => 'sepatu-futsal', 'is_active' => true]);
        for ($i = 1; $i <= 18; $i++) {
            Product::create([
                'category_id' => $category->id,
                'name' => "Specs Futsal {$i}",
                'slug' => "specs-futsal-{$i}",
                'status' => 'active',
            ]);
        }

        $this->get('https://planetshoes.id/katalog')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="https://planetshoes.id/katalog">', false)
            ->assertSee('<link rel="next" href="https://planetshoes.id/katalog?page=2">', false);

        $this->get('https://planetshoes.id/katalog?page=2')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="https://planetshoes.id/katalog?page=2">', false)
            ->assertSee('<link rel="prev" href="https://planetshoes.id/katalog">', false)
            ->assertSee('<meta name="robots" content="index, follow, max-image-preview:large">', false)
            ->assertSee('Halaman 2 — ', false);

        $this->get('https://planetshoes.id/katalog?page=1')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertSee('<link rel="canonical" href="https://planetshoes.id/katalog">', false);

        $this->get('https://planetshoes.id/katalog?page=99')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertSee('<link rel="canonical" href="https://planetshoes.id/katalog">', false);
    }

    public function test_multivariant_product_emits_product_group_genuine_reviews_policies_and_category_breadcrumb(): void
    {
        config(['app.env' => 'production', 'seo.canonical_url' => 'https://planetshoes.id', 'seo.indexable' => true]);

        $category = Category::create(['name' => 'Sepatu Voli', 'slug' => 'sepatu-voli', 'is_active' => true]);
        $brand = Brand::create(['name' => 'Mizuno', 'slug' => 'mizuno', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => 'Mizuno Wave Momentum 3',
            'slug' => 'mizuno-wave-momentum-3',
            'description' => 'Sepatu voli indoor dengan bantalan responsif untuk lompatan stabil.',
            'status' => 'active',
        ]);
        $product->images()->create(['path' => 'products/mizuno-1.webp', 'alt' => 'Mizuno Wave Momentum 3 samping', 'is_primary' => true, 'is_active' => true]);
        $product->images()->create(['path' => 'products/mizuno-2.webp', 'alt' => 'Mizuno Wave Momentum 3 outsole', 'is_primary' => false, 'is_active' => true]);

        // Lowest-priced variant is out of stock while second variant IS in stock: product must stay in stock.
        $v1 = $product->variants()->create(['sku' => 'MIZ-41', 'size' => '41', 'color' => 'Putih', 'price' => 1499000, 'is_active' => true]);
        $v1->inventory()->create(['quantity_on_hand' => 0]);
        $v2 = $product->variants()->create(['sku' => 'MIZ-42', 'size' => '42', 'color' => 'Biru', 'price' => 1599000, 'is_active' => true]);
        $v2->inventory()->create(['quantity_on_hand' => 4]);

        // Pending review must NOT be emitted; approved review MUST be emitted.
        Review::create(['product_id' => $product->id, 'author_name' => 'Pending User', 'rating' => 1, 'comment' => 'Belum disetujui', 'is_approved' => false]);
        Review::create(['product_id' => $product->id, 'author_name' => 'Raka Purwokerto', 'rating' => 5, 'comment' => 'Grip mantap di lapangan indoor.', 'is_approved' => true]);

        $response = $this->get('https://planetshoes.id/produk/mizuno-wave-momentum-3')
            ->assertOk()
            ->assertSee('<meta property="product:availability" content="in stock">', false)
            ->assertSee('<meta property="product:price:currency" content="IDR">', false)
            ->assertSee('Mizuno Wave Momentum 3', false);

        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $response->getContent(), $matches);
        $graph = json_decode($matches[1], true)['@graph'];

        $group = collect($graph)->firstWhere('@type', 'ProductGroup');
        $this->assertNotNull($group);
        $this->assertSame('mizuno-wave-momentum-3', $group['productGroupID']);
        $this->assertContains('https://schema.org/size', $group['variesBy']);
        $this->assertContains('https://schema.org/color', $group['variesBy']);
        $this->assertCount(2, $group['hasVariant']);
        $this->assertSame('https://schema.org/OutOfStock', $group['hasVariant'][0]['offers']['availability']);
        $this->assertSame('https://schema.org/InStock', $group['hasVariant'][1]['offers']['availability']);
        $this->assertSame('ID', $group['hasVariant'][1]['offers']['hasMerchantReturnPolicy']['applicableCountry']);
        $this->assertSame(2, $group['hasVariant'][1]['offers']['hasMerchantReturnPolicy']['merchantReturnDays']);
        $this->assertArrayNotHasKey('shippingDetails', $group['hasVariant'][1]['offers']);
        $this->assertEquals(5.0, $group['aggregateRating']['ratingValue']);
        $this->assertSame(1, $group['aggregateRating']['reviewCount']);
        $this->assertCount(1, $group['review']);
        $this->assertSame('Raka Purwokerto', $group['review'][0]['author']['name']);

        $breadcrumb = collect($graph)->firstWhere('@type', 'BreadcrumbList');
        $this->assertCount(4, $breadcrumb['itemListElement']);
        $this->assertSame('Sepatu Voli', $breadcrumb['itemListElement'][2]['name']);
    }

    public function test_local_business_syncs_verified_branch_records_about_faqs_match_visible_html_and_event_schema_requires_date_and_location(): void
    {
        config(['app.env' => 'production', 'seo.canonical_url' => 'https://planetshoes.id', 'seo.indexable' => true]);

        Branch::create([
            'slug' => 'purwokerto',
            'name' => 'Planet Shoes Purwokerto',
            'address' => 'Jl. Dr. Angka, Purwokerto Timur',
            'opening_hours' => 'Mo-Su 09:00-21:00',
            'latitude' => -7.419,
            'longitude' => 109.247,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Branch::create([
            'slug' => 'purbalingga',
            'name' => 'Planet Shoes Purbalingga',
            'address' => 'Alamat fixture Purbalingga',
            'opening_hours' => "Setiap hari 09.00 \u{2013} 20.00 WIB",
            'is_active' => true,
            'sort_order' => 2,
        ]);
        $branchesHtml = $this->get('https://planetshoes.id/cabang')->assertOk()->getContent();
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $branchesHtml, $m);
        $pwt = collect(json_decode($m[1], true)['@graph'])->firstWhere('name', 'Planet Shoes Purwokerto');
        $this->assertSame('Jl. Dr. Angka, Purwokerto Timur', $pwt['address']['streetAddress']);
        $this->assertSame('Mo-Su 09:00-21:00', $pwt['openingHours']);
        $this->assertSame('09:00', $pwt['openingHoursSpecification'][0]['opens']);
        $this->assertSame('21:00', $pwt['openingHoursSpecification'][0]['closes']);
        $this->assertCount(7, $pwt['openingHoursSpecification'][0]['dayOfWeek']);
        $this->assertStringEndsWith('/assets/04d1f2180453be51.webp', $pwt['image']);
        $pbg = collect(json_decode($m[1], true)['@graph'])->firstWhere('@id', 'https://planetshoes.id/cabang#purbalingga');
        $this->assertArrayNotHasKey('image', $pbg);
        $this->assertSame('20:00', $pbg['openingHoursSpecification'][0]['closes']);
        $this->assertEquals(-7.419, $pwt['geo']['latitude']);

        // About FAQPage must match visible HTML questions verbatim.
        $aboutHtml = $this->get('https://planetshoes.id/tentang')->assertOk()->getContent();
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $aboutHtml, $am);
        $faq = collect(json_decode($am[1], true)['@graph'])->firstWhere('@type', 'FAQPage');
        $this->assertNotEmpty($faq['mainEntity']);
        foreach ($faq['mainEntity'] as $q) {
            $this->assertStringContainsString($q['name'], $aboutHtml);
        }

        // /asisten-ai must emit WebPage and BreadcrumbList.
        $aiHtml = $this->get('https://planetshoes.id/asisten-ai')->assertOk()->getContent();
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $aiHtml, $aim);
        $aiTypes = collect(json_decode($aim[1], true)['@graph'])->pluck('@type')->all();
        $this->assertContains('WebPage', $aiTypes);
        $this->assertContains('BreadcrumbList', $aiTypes);

        // Event schema emitted only when date and location are confirmed.
        Event::create([
            'slug' => 'event-tbd',
            'title_id' => 'Event TBD',
            'status' => 'published',
            'is_published' => true,
            'is_active' => true,
        ]);
        Event::create([
            'slug' => 'event-resmi',
            'title_id' => 'Sunday 5K Purwokerto',
            'description_id' => 'Lari bersama komunitas Purwokerto.',
            'location' => 'Alun-Alun Purwokerto',
            'starts_at' => now()->addDays(10),
            'status' => 'published',
            'is_published' => true,
            'is_active' => true,
        ]);

        $tbdHtml = $this->get('https://planetshoes.id/kegiatan/event-tbd')->assertOk()->getContent();
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $tbdHtml, $tbdM);
        $this->assertNotContains('Event', collect(json_decode($tbdM[1], true)['@graph'])->pluck('@type')->all());

        $resmiHtml = $this->get('https://planetshoes.id/kegiatan/event-resmi')->assertOk()->getContent();
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $resmiHtml, $resmiM);
        $eventNode = collect(json_decode($resmiM[1], true)['@graph'])->firstWhere('@type', 'Event');
        $this->assertNotNull($eventNode);
        $this->assertSame('Alun-Alun Purwokerto', $eventNode['location']['name']);
    }

    public function test_admin_product_image_upload_uses_meaningful_slug_filename_and_descriptive_alt(): void
    {
        Storage::fake('public');

        $admin = User::create([
            'name' => 'Admin SEO',
            'email' => 'admin-seo@example.test',
            'password' => bcrypt('password'),
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
        $category = Category::create(['name' => 'Sepatu Running', 'slug' => 'sepatu-running', 'is_active' => true]);
        $brand = Brand::create(['name' => 'Nineten', 'slug' => 'nineten', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => 'Nineten Haze Veloce',
            'slug' => 'nineten-haze-veloce',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.products.images.store', $product), [
                'image' => UploadedFile::fake()->image('IMG_9981.png', 600, 600),
                'alt' => '',
                'is_primary' => true,
            ])
            ->assertRedirect();

        $image = $product->images()->first();
        $this->assertNotNull($image);
        $this->assertMatchesRegularExpression('~^products/nineten-haze-veloce-[a-z0-9]{8}\.png$~', $image->path);
        $this->assertSame('Nineten Haze Veloce — Sepatu Running', $image->alt);
    }
}
