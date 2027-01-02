<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Services\CatalogListingCache;
use Tests\TestCase;

class HomeTest extends TestCase
{
    public function test_language_control_is_a_button_inside_a_complete_header(): void
    {
        $this->withoutVite();
        $response = $this->get('/')->assertOk();
        $document = new \DOMDocument;
        $previousErrors = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($response->getContent());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
        $xpath = new \DOMXPath($document);

        $this->assertSame(1, $xpath->query('//header//button[@id="language-toggle" and @type="button"]')->length);
        $this->assertSame(1, $xpath->query('//header//button[@id="open-search"]')->length);
        $this->assertSame(1, $xpath->query('//header//a[@id="open-account"]')->length);
        $this->assertSame(1, $xpath->query('//header//a[@id="open-cart"]')->length);
        $this->assertSame(0, $xpath->query('//header//main | //header//footer')->length);
        $this->assertSame(1, $xpath->query('//header//form[@id="search-form" and @role="search" and @method="get" and @action="/katalog"]')->length);
        $this->assertSame(0, $xpath->query('//dialog//*[@id="search-form"]')->length);
    }

    public function test_home_renders_with_the_downloaded_asset_manifest(): void
    {
        $this->withoutVite();

        $this->get('/')
            ->assertOk()
            ->assertSee('Temukan langkahmu.')
            ->assertDontSee('Info katalog')
            ->assertViewHas('availableAssets', function (object $assets): bool {
                $manifest = (array) $assets;

                return count($manifest) > 0
                    && isset($manifest['551d40425f15fd56.png'])
                    && isset($manifest['69a52fc5136bc055.png']);
            });
    }

    public function test_card_metrics_use_approved_reviews_and_real_variants(): void
    {
        $category = Category::create(['name' => 'QA shoes', 'slug' => 'qa-shoes', 'is_active' => true]);
        $product = Product::create(['name' => 'QA card', 'slug' => 'qa-card', 'category_id' => $category->id, 'status' => 'active']);
        $variant = $product->variants()->create(['sku' => 'QA-40', 'size' => '40', 'color' => 'Biru', 'price' => 100000, 'compare_at_price' => 200000, 'is_active' => true]);
        $product->reviews()->create(['author_name' => 'Approved', 'rating' => 5, 'is_approved' => true]);
        $product->reviews()->create(['author_name' => 'Approved 2', 'rating' => 4, 'is_approved' => true]);
        $product->reviews()->create(['author_name' => 'Pending', 'rating' => 1, 'is_approved' => false]);
        $this->withoutVite();

        $this->assertSame('#1769c2', $variant->color_hex);
        $this->get('/')->assertOk()->assertSee('Rating 4.5 / 5')->assertSee('Terjual 0')->assertSee('--swatch:#1769c2', false);
        $this->get('/katalog')->assertOk()->assertSee('Rating 4.5 / 5');
        $product->reviews()->delete();
        CatalogListingCache::invalidate();
        $this->get('/')->assertOk()->assertDontSee('Rating 4.5 / 5');
    }

    public function test_category_directory_is_a_separate_page(): void
    {
        $this->withoutVite();

        $this->get('/kategori')->assertOk()->assertSee('Belanja berdasarkan kategori')->assertSee('category-directory-groups')->assertSee('data-category-carousel', false);
        $this->get('/')->assertOk()->assertSee('href="/kategori"', false);
        $this->get('/katalog?category=Running')->assertOk()->assertSee('catalog-filters');
    }

    public function test_account_preview_pages_are_accessible_from_the_profile_link(): void
    {
        $this->withoutVite();

        $this->get('/masuk')->assertOk()->assertSee('Masuk akun');
        $this->get('/daftar')->assertOk()->assertSee('Buat akun');
        $this->get('/login')->assertRedirect('/masuk');
        $this->get('/register')->assertRedirect('/daftar');
    }

    public function test_main_navigation_has_separate_content_pages(): void
    {
        $this->withoutVite();

        $this->get('/brand')->assertOk()->assertSee('brand-directory')->assertSee('brand-feature-title');
        $this->get('/tentang')->assertOk()->assertSee('Kenali Planet Shoes.');
        $this->get('/kegiatan')->assertOk()->assertSee('Event Planet Shoes')->assertSee('href="/kegiatan/sunday-5k-run"', false);
        $this->get('/kegiatan/sunday-5k-run')->assertOk()->assertSee('Pendaftaran belum dibuka')->assertSee('disabled', false);
        $this->get('/kegiatan/tidak-ada')->assertNotFound();
        $this->post('/kegiatan/sunday-5k-run')->assertStatus(405);

        $response = $this->get('/')->assertOk();
        foreach (['/kategori', '/brand', '/kegiatan', '/tentang', '/cabang'] as $path) {
            $response->assertSee('href="'.$path.'"', false);
        }
        foreach (['/#brand', '/#kegiatan', '/#tentang'] as $anchor) {
            $response->assertDontSee('href="'.$anchor.'"', false);
        }
    }

    public function test_authentication_forms_accept_post(): void
    {
        // Registration and login forms must accept POST requests.
        $this->post('/masuk')->assertStatus(302);
        $this->post('/daftar')->assertStatus(302);
    }
}
