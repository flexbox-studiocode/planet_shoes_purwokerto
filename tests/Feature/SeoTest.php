<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Event;
use App\Models\Product;
use App\Services\SeoManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
