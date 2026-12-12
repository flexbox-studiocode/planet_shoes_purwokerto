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

    public function test_preview_does_not_expose_authentication_submission_endpoints(): void
    {
        foreach (['/masuk', '/daftar', '/login', '/register'] as $path) {
            $this->post($path)->assertStatus(405);
        }
    }
}
