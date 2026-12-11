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
            ->assertSee('Pratinjau katalog')
            ->assertViewHas('availableAssets', function (object $assets): bool {
                $manifest = (array) $assets;

                return count($manifest) > 0
                    && isset($manifest['551d40425f15fd56.png'])
                    && isset($manifest['69a52fc5136bc055.png']);
            });
    }

    public function test_customer_authentication_is_not_exposed(): void
    {
        $this->get('/register')->assertNotFound();
        $this->get('/login')->assertNotFound();
    }
}
