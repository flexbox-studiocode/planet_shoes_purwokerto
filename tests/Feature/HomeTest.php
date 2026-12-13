<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomeTest extends TestCase
{
    public function test_home_renders_with_the_downloaded_asset_manifest(): void
    {
        $this->withoutVite();

        $this->get('/')
            ->assertOk()
            ->assertSee('Temukan langkahmu.')
            ->assertSee('Info katalog')
            ->assertViewHas('availableAssets', function (object $assets): bool {
                $manifest = (array) $assets;

                return count($manifest) > 0
                    && isset($manifest['551d40425f15fd56.png'])
                    && isset($manifest['69a52fc5136bc055.png']);
            });
    }

    public function test_category_directory_is_a_separate_page(): void
    {
        $this->withoutVite();

        $this->get('/kategori')->assertOk()->assertSee('Belanja berdasarkan kategori')->assertSee('category-directory-groups')->assertSee('data-category-next', false);
        $this->get('/')->assertOk()->assertSee('href="/kategori"', false);
        $this->get('/katalog?category=Running')->assertOk()->assertSee('catalog-filters');
    }

    public function test_account_preview_pages_are_accessible_from_the_profile_link(): void
    {
        $this->withoutVite();

        $this->get('/masuk')->assertOk()->assertSee('Masuk akun')->assertSee('href="/daftar"', false)->assertSee('Masuk akun belum diaktifkan.');
        $this->get('/daftar')->assertOk()->assertSee('Buat akun')->assertSee('Konfirmasi kata sandi')->assertSee('Pendaftaran belum diaktifkan.');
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

    public function test_preview_does_not_expose_authentication_submission_endpoints(): void
    {
        foreach (['/masuk', '/daftar', '/login', '/register'] as $path) {
            $this->post($path)->assertStatus(405);
        }
    }
}
