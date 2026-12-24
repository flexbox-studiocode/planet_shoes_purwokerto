<?php

namespace Tests\Feature;

use App\Models\ChatbotSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminUnifiedAiSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin AI Unified',
            'email' => 'admin-unified@qa.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    public function test_page_has_single_unified_form_with_four_providers(): void
    {
        $this->actingAs($this->admin())->get(route('admin.ai.settings.index'))
            ->assertOk()
            ->assertSee('Pengaturan Chatbot AI')
            ->assertSee('Hubungkan model AI pilihan Anda untuk menjalankan Planet AI.')
            ->assertSee('name="provider"', false)
            ->assertSee('OpenAI')
            ->assertSee('Google Gemini')
            ->assertSee('Anthropic Claude')
            ->assertSee('DeepSeek')
            ->assertSee('Muat Model')
            ->assertSee('Uji Koneksi')
            ->assertSee('Simpan dan Aktifkan')
            ->assertSee('name="api_key"', false)
            ->assertSee('type="password"', false)
            ->assertDontSee('Knowledge Management')
            ->assertDontSee('Data Pengguna AI');
    }

    public function test_models_discovery_accepts_candidate_api_key_without_persisting(): void
    {
        Http::fake([
            'api.openai.com/v1/models' => Http::response(['data' => [
                ['id' => 'gpt-4o-mini'],
                ['id' => 'text-embedding-3-small'],
            ]], 200),
        ]);

        $this->actingAs($this->admin())
            ->postJson(route('admin.ai.settings.models'), [
                'provider' => 'openai',
                'api_key' => 'sk-candidate-not-saved',
            ])
            ->assertOk()
            ->assertJson(['models' => ['gpt-4o-mini']])
            ->assertDontSee('sk-candidate-not-saved');

        // Kunci kandidat tidak pernah ikut tersimpan.
        $this->assertNull(ChatbotSetting::query()->where('provider', 'openai')->first());
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer sk-candidate-not-saved'));
    }

    public function test_test_connection_with_candidate_key_reports_model_tested(): void
    {
        Http::fake(['api.openai.com/v1/models' => Http::response(['data' => []], 200)]);

        $this->actingAs($this->admin())
            ->postJson(route('admin.ai.settings.test'), [
                'provider' => 'openai',
                'api_key' => 'sk-candidate',
                'model' => 'gpt-4o-mini',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('model_tested', 'gpt-4o-mini');
    }

    public function test_failed_save_and_activate_preserves_old_active_provider(): void
    {
        $old = ChatbotSetting::create([
            'provider' => 'gemini',
            'encrypted_api_key' => 'AIza-old-active',
            'model' => 'gemini-2.5-flash',
            'is_enabled' => true,
            'is_verified' => true,
        ]);
        Cache::put('storefront.chatbot_launcher', ['x' => 1], 300);

        Http::fake(['api.openai.com/v1/models' => Http::response([], 401)]);

        $this->actingAs($this->admin())
            ->postJson(route('admin.ai.settings.simpan_aktifkan'), [
                'provider' => 'openai',
                'api_key' => 'sk-new-broken',
                'model' => 'gpt-4o-mini',
            ])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        $this->assertTrue($old->fresh()->is_enabled);
        $this->assertNull(ChatbotSetting::query()->where('provider', 'openai')->first());
        $this->assertTrue(Cache::has('storefront.chatbot_launcher'));
    }

    public function test_successful_save_and_activate_switches_provider_and_clears_cache(): void
    {
        $old = ChatbotSetting::create([
            'provider' => 'gemini',
            'encrypted_api_key' => 'AIza-old-active',
            'model' => 'gemini-2.5-flash',
            'is_enabled' => true,
            'is_verified' => true,
        ]);
        Cache::put('storefront.chatbot_launcher', ['x' => 1], 300);

        Http::fake(['api.openai.com/v1/models' => Http::response(['data' => []], 200)]);

        $this->actingAs($this->admin())
            ->postJson(route('admin.ai.settings.simpan_aktifkan'), [
                'provider' => 'openai',
                'api_key' => 'sk-new-valid',
                'model' => 'gpt-4o-mini',
                'endpoint' => 'https://api.openai.com/v1',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('provider', 'openai')
            ->assertJsonPath('model', 'gpt-4o-mini');

        $new = ChatbotSetting::query()->where('provider', 'openai')->firstOrFail();
        $this->assertTrue($new->is_enabled);
        $this->assertTrue($new->is_verified);
        $this->assertSame('sk-new-valid', $new->encrypted_api_key);
        $this->assertFalse($old->fresh()->is_enabled);
        $this->assertSame('AIza-old-active', $old->fresh()->encrypted_api_key);
        $this->assertFalse(Cache::has('storefront.chatbot_launcher'));
    }

    public function test_save_and_activate_requires_endpoint_ssrf_validation(): void
    {
        Http::fake();

        $this->actingAs($this->admin())
            ->postJson(route('admin.ai.settings.simpan_aktifkan'), [
                'provider' => 'openai',
                'api_key' => 'sk-x',
                'model' => 'gpt-4o-mini',
                'endpoint' => 'https://127.0.0.1/v1',
            ])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        Http::assertNothingSent();
    }

    public function test_models_and_test_endpoints_require_admin_permission(): void
    {
        foreach ([route('admin.ai.settings.models'), route('admin.ai.settings.test'), route('admin.ai.settings.simpan_aktifkan')] as $url) {
            $this->postJson($url, ['provider' => 'openai'])->assertUnauthorized();
        }

        $productAdmin = User::create([
            'name' => 'Produk', 'email' => 'produk-ai@qa.test', 'password' => 'password',
            'role' => User::ROLE_PRODUCT, 'is_active' => true,
        ]);

        foreach ([route('admin.ai.settings.models'), route('admin.ai.settings.test'), route('admin.ai.settings.simpan_aktifkan')] as $url) {
            $this->actingAs($productAdmin)->postJson($url, ['provider' => 'openai'])->assertForbidden();
        }
    }
}
