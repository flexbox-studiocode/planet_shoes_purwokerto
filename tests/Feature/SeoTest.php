<?php

namespace Tests\Feature;

use App\Services\SeoManager;
use Tests\TestCase;

class SeoTest extends TestCase
{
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

        $this->get('/robots.txt')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
            ->assertSee('Sitemap: https://planetshoes.example.id/sitemap.xml', false);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=utf-8')
            ->assertSee('https://planetshoes.example.id/cabang', false)
            ->assertDontSee('https://planetshoes.example.id/keranjang', false)
            ->assertDontSee('https://planetshoes.example.id/masuk', false);

        $this->get('/keranjang')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow');
        $this->get('/masuk')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/katalog?q=sepatu')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow');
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
}
