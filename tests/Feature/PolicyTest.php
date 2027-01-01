<?php

namespace Tests\Feature;

use App\Services\SeoManager;
use Tests\TestCase;

class PolicyTest extends TestCase
{
    public function test_public_policy_pages_have_their_own_content_and_shared_cookie_controls(): void
    {
        $this->withoutVite();

        foreach ([
            'privacy' => 'Kebijakan Privasi',
            'terms' => 'Syarat dan Ketentuan',
            'returns' => 'Informasi Return',
            'shipping' => 'Informasi Pengiriman',
            'cookies' => 'Kebijakan Cookie',
            'warranty' => 'Informasi Garansi',
        ] as $page => $title) {
            $this->get(route('policy.'.$page))
                ->assertOk()
                ->assertSee('<h1>'.$title.'</h1>', false)
                ->assertSee('Versi '.config('policies.version'))
                ->assertSee('id="cookie-banner"', false)
                ->assertSee('data-cookie-settings', false)
                ->assertSee('/kebijakan-privasi', false);
        }
    }

    public function test_ga4_configuration_does_not_load_tracking_scripts_in_the_rendered_head(): void
    {
        config([
            'app.env' => 'production',
            'seo.canonical_url' => 'https://planetshoes.example.id',
            'seo.indexable' => true,
            'seo.ga4_measurement_id' => 'G-TEST1234',
        ]);
        $seo = new SeoManager(null, array_merge(config('seo'), ['app_env' => 'production']));
        $head = $seo->resolve('home')['headHtml'];
        $this->assertStringContainsString('name="planet-shoes-ga4" content="G-TEST1234"', $head);
        $this->assertStringNotContainsString('googletagmanager.com', $head);
        $this->assertStringNotContainsString('planet-shoes-ga4', $seo->resolve('order')['headHtml']);
    }
}
