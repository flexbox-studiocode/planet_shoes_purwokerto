<?php

namespace Tests\Feature;

use App\Models\ChatbotSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Provider endpoint/model automatic synchronisation tests.
 *
 * Covers the mapping OpenAI → Gemini → Claude → DeepSeek, endpoint switching,
 * model dropdown isolation, custom-endpoint preservation, and model discovery
 * success/failure paths.
 */
class ChatbotProviderAutoSyncTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin Provider Sync',
            'email' => 'admin-provider-sync@qa.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    /** @return array<string, mixed> */
    private function providerMetaFromPage(): array
    {
        $html = $this->actingAs($this->admin())
            ->get(route('admin.ai.settings.index'))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/<script type="application\/json" id="ai-provider-meta">(.*?)<\/script>/s', $html);
        preg_match('/<script type="application\/json" id="ai-provider-meta">(.*?)<\/script>/s', $html, $m);

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_default_endpoint_mapping_matches_official_provider_base_urls(): void
    {
        $this->assertSame('https://api.openai.com/v1', ChatbotSetting::defaultEndpoint('openai'));
        $this->assertSame('https://generativelanguage.googleapis.com/v1beta', ChatbotSetting::defaultEndpoint('gemini'));
        $this->assertSame('https://api.anthropic.com/v1', ChatbotSetting::defaultEndpoint('claude'));
        $this->assertSame('https://api.deepseek.com/v1', ChatbotSetting::defaultEndpoint('deepseek'));
    }

    public function test_endpoint_mapping_has_no_local_urls_or_insecure_http(): void
    {
        foreach (['openai', 'gemini', 'claude', 'deepseek'] as $provider) {
            $endpoint = ChatbotSetting::defaultEndpoint($provider);
            $this->assertStringStartsWith('https://', $endpoint, "$provider endpoint must be HTTPS");
            $this->assertStringNotContainsString('localhost', $endpoint);
            $this->assertStringNotContainsString('127.0.0.1', $endpoint);
        }
    }

    public function test_discovery_endpoint_is_separate_from_base_and_chat_endpoint(): void
    {
        $this->assertSame('https://api.openai.com/v1/models', ChatbotSetting::discoveryEndpoint('openai'));
        $this->assertSame('https://generativelanguage.googleapis.com/v1beta/models', ChatbotSetting::discoveryEndpoint('gemini'));
        $this->assertSame('https://api.anthropic.com/v1/models', ChatbotSetting::discoveryEndpoint('claude'));
        $this->assertSame('https://api.deepseek.com/v1/models', ChatbotSetting::discoveryEndpoint('deepseek'));

        // Base endpoint never carries the discovery suffix.
        foreach (['openai', 'gemini', 'claude', 'deepseek'] as $provider) {
            $this->assertStringNotContainsString('/models', ChatbotSetting::defaultEndpoint($provider), "$provider base endpoint must not end with /models");
        }
    }

    public function test_resolve_base_endpoint_strips_known_operation_suffixes(): void
    {
        $cases = [
            ['openai', 'https://api.openai.com/v1/chat/completions', 'https://api.openai.com/v1'],
            ['openai', 'https://api.openai.com/v1/models', 'https://api.openai.com/v1'],
            ['gemini', 'https://generativelanguage.googleapis.com/v1beta/models', 'https://generativelanguage.googleapis.com/v1beta'],
            ['gemini', 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent', 'https://generativelanguage.googleapis.com/v1beta'],
            ['claude', 'https://api.anthropic.com/v1/messages', 'https://api.anthropic.com/v1'],
            ['claude', 'https://api.anthropic.com/v1/models', 'https://api.anthropic.com/v1'],
            ['deepseek', 'https://api.deepseek.com/v1/chat/completions', 'https://api.deepseek.com/v1'],
        ];

        foreach ($cases as [$provider, $input, $expected]) {
            $this->assertSame($expected, ChatbotSetting::resolveBaseEndpoint($provider, $input), "$provider: $input");
        }
    }

    public function test_provider_meta_exposes_distinct_endpoints_models_and_keys_per_provider(): void
    {
        ChatbotSetting::create([
            'provider' => 'openai',
            'encrypted_api_key' => 'sk-openai',
            'model' => 'gpt-4o-mini',
            'is_enabled' => true,
        ]);
        ChatbotSetting::create([
            'provider' => 'gemini',
            'encrypted_api_key' => 'AIza-gemini',
            'model' => 'gemini-2.5-flash',
            'is_enabled' => false,
        ]);

        $meta = $this->providerMetaFromPage();

        // Each provider carries its own endpoint and model — never a leftover
        // from the previously selected provider.
        $this->assertSame('https://api.openai.com/v1', $meta['openai']['endpoint']);
        $this->assertSame('https://generativelanguage.googleapis.com/v1beta', $meta['gemini']['endpoint']);
        $this->assertSame('https://api.anthropic.com/v1', $meta['claude']['endpoint']);
        $this->assertSame('https://api.deepseek.com/v1', $meta['deepseek']['endpoint']);

        $this->assertSame('gpt-4o-mini', $meta['openai']['model']);
        $this->assertSame('gemini-2.5-flash', $meta['gemini']['model']);
        $this->assertNotSame($meta['openai']['model'], $meta['gemini']['model']);

        $this->assertTrue($meta['openai']['hasKey']);
        $this->assertTrue($meta['gemini']['hasKey']);
        $this->assertFalse($meta['claude']['hasKey']);
        $this->assertFalse($meta['deepseek']['hasKey']);
    }

    public function test_custom_endpoint_is_preserved_and_not_overwritten_by_provider_default(): void
    {
        ChatbotSetting::create([
            'provider' => 'openai',
            'encrypted_api_key' => 'sk-proxy',
            'model' => 'gpt-4o-mini',
            'endpoint' => 'https://proxy.example.com/v1',
            'is_enabled' => false,
        ]);

        $meta = $this->providerMetaFromPage();

        $this->assertSame('https://proxy.example.com/v1', $meta['openai']['endpoint']);
        $this->assertTrue($meta['openai']['isCustomEndpoint']);
        $this->assertFalse($meta['gemini']['isCustomEndpoint']);
        $this->assertNotSame($meta['openai']['endpoint'], $meta['gemini']['endpoint']);
    }

    public function test_is_custom_endpoint_distinguishes_default_from_custom(): void
    {
        $this->assertFalse(ChatbotSetting::isCustomEndpoint('openai', null));
        $this->assertFalse(ChatbotSetting::isCustomEndpoint('openai', 'https://api.openai.com/v1'));
        $this->assertFalse(ChatbotSetting::isCustomEndpoint('gemini', 'https://generativelanguage.googleapis.com/v1beta'));
        $this->assertTrue(ChatbotSetting::isCustomEndpoint('openai', 'https://openrouter.ai/api/v1'));
        $this->assertTrue(ChatbotSetting::isCustomEndpoint('gemini', 'https://proxy.example.com/v1beta'));
    }

    public function test_switching_provider_and_testing_connection_uses_that_providers_endpoint(): void
    {
        $admin = $this->admin();

        // OpenAI → Gemini
        Http::fake(['generativelanguage.googleapis.com/v1beta/models' => Http::response(['models' => []], 200)]);
        $this->actingAs($admin)->postJson(route('admin.ai.settings.test'), [
            'provider' => 'gemini',
            'api_key' => 'AIza-key',
            'model' => 'gemini-2.5-flash',
        ])->assertOk()->assertJsonPath('ok', true);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://generativelanguage.googleapis.com/v1beta/models'));

        // Gemini → Claude
        Http::fake(['api.anthropic.com/v1/messages' => Http::response(['content' => [['text' => 'ok']]], 200)]);
        $this->actingAs($admin)->postJson(route('admin.ai.settings.test'), [
            'provider' => 'claude',
            'api_key' => 'sk-ant-key',
            'model' => 'claude-3-5-haiku-latest',
        ])->assertOk()->assertJsonPath('ok', true);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://api.anthropic.com/v1/messages'));

        // Claude → DeepSeek
        Http::fake(['api.deepseek.com/v1/models' => Http::response(['data' => [['id' => 'deepseek-chat']]], 200)]);
        $this->actingAs($admin)->postJson(route('admin.ai.settings.test'), [
            'provider' => 'deepseek',
            'api_key' => 'sk-deepseek-key',
            'model' => 'deepseek-chat',
        ])->assertOk()->assertJsonPath('ok', true);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://api.deepseek.com/v1/models'));
    }

    public function test_model_discovery_success_returns_only_chat_compatible_models_per_provider(): void
    {
        $admin = $this->admin();

        // OpenAI: embedding/image models filtered out.
        Http::fake(['api.openai.com/v1/models' => Http::response(['data' => [
            ['id' => 'gpt-4o-mini'],
            ['id' => 'text-embedding-3-small'],
            ['id' => 'dall-e-3'],
            ['id' => 'whisper-1'],
        ]], 200)]);
        $this->actingAs($admin)->postJson(route('admin.ai.settings.models'), [
            'provider' => 'openai', 'api_key' => 'sk-key',
        ])->assertOk()->assertJson(['models' => ['gpt-4o-mini']]);

        // Gemini: generateContent only; embedding/imagen filtered.
        Http::fake(['generativelanguage.googleapis.com/v1beta/models' => Http::response(['models' => [
            ['name' => 'models/gemini-2.5-flash', 'supportedGenerationMethods' => ['generateContent']],
            ['name' => 'models/gemini-embedding-001', 'supportedGenerationMethods' => ['embedContent']],
            ['name' => 'models/imagen-4', 'supportedGenerationMethods' => ['predict']],
        ]], 200)]);
        $result = $this->actingAs($admin)->postJson(route('admin.ai.settings.models'), [
            'provider' => 'gemini', 'api_key' => 'AIza-key',
        ])->assertOk();
        $this->assertSame(['gemini-2.5-flash'], $result->json('models'));

        // Claude: claude models only.
        Http::fake(['api.anthropic.com/v1/models' => Http::response(['data' => [
            ['id' => 'claude-3-5-haiku-latest'],
            ['id' => 'claude-sonnet-4-5'],
        ]], 200)]);
        $this->actingAs($admin)->postJson(route('admin.ai.settings.models'), [
            'provider' => 'claude', 'api_key' => 'sk-ant',
        ])->assertOk()->assertJson(['models' => ['claude-3-5-haiku-latest', 'claude-sonnet-4-5']]);

        // DeepSeek: deepseek models only.
        Http::fake(['api.deepseek.com/v1/models' => Http::response(['data' => [
            ['id' => 'deepseek-chat'],
            ['id' => 'deepseek-reasoner'],
            ['id' => 'deepseek-embedding'],
        ]], 200)]);
        $this->actingAs($admin)->postJson(route('admin.ai.settings.models'), [
            'provider' => 'deepseek', 'api_key' => 'sk-ds',
        ])->assertOk()->assertJson(['models' => ['deepseek-chat', 'deepseek-reasoner']]);
    }

    public function test_model_discovery_failure_is_422_with_message(): void
    {
        Http::fake(['api.openai.com/v1/models' => Http::response([], 401)]);

        $this->actingAs($this->admin())
            ->postJson(route('admin.ai.settings.models'), [
                'provider' => 'openai', 'api_key' => 'sk-bad',
            ])
            ->assertStatus(422)
            ->assertJsonPath('models', []);
    }

    public function test_incompatible_embedding_model_is_rejected_on_save(): void
    {
        Http::fake();

        $this->actingAs($this->admin())
            ->postJson(route('admin.ai.settings.simpan_aktifkan'), [
                'provider' => 'openai',
                'api_key' => 'sk-key',
                'model' => 'text-embedding-3-small',
            ])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        Http::assertNothingSent();
        $this->assertNull(ChatbotSetting::query()->where('provider', 'openai')->first());
    }

    public function test_incompatible_image_model_is_rejected_on_save_for_all_providers(): void
    {
        Http::fake();
        $admin = $this->admin();

        foreach ([
            ['openai', 'dall-e-3'],
            ['gemini', 'imagen-4'],
            ['claude', 'claude-embedding-v1'],
            ['deepseek', 'deepseek-embedding'],
        ] as [$provider, $model]) {
            $this->actingAs($admin)
                ->postJson(route('admin.ai.settings.simpan_aktifkan'), [
                    'provider' => $provider,
                    'api_key' => 'key',
                    'model' => $model,
                ])
                ->assertStatus(422)
                ->assertJsonPath('ok', false);
        }

        Http::assertNothingSent();
    }

    public function test_custom_endpoint_allows_non_standard_model_names(): void
    {
        Http::fake(['proxy.example.com/v1/models' => Http::response(['data' => [['id' => 'my-local-llm']]], 200)]);

        $this->actingAs($this->admin())
            ->postJson(route('admin.ai.settings.simpan_aktifkan'), [
                'provider' => 'openai',
                'api_key' => 'sk-proxy',
                'model' => 'my-local-llm',
                'endpoint' => 'https://proxy.example.com/v1',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $setting = ChatbotSetting::query()->where('provider', 'openai')->firstOrFail();
        $this->assertSame('https://proxy.example.com/v1', $setting->endpoint);
        $this->assertSame('my-local-llm', $setting->model);
    }

    public function test_saved_endpoint_is_normalised_to_base_url_even_when_a_chat_url_is_submitted(): void
    {
        Http::fake(['api.openai.com/v1/models' => Http::response(['data' => []], 200)]);

        $this->actingAs($this->admin())
            ->postJson(route('admin.ai.settings.simpan_aktifkan'), [
                'provider' => 'openai',
                'api_key' => 'sk-key',
                'model' => 'gpt-4o-mini',
                'endpoint' => 'https://api.openai.com/v1/chat/completions',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertSame('https://api.openai.com/v1', ChatbotSetting::query()->where('provider', 'openai')->firstOrFail()->endpoint);
    }

    public function test_model_change_in_form_payload_keeps_provider_endpoint_and_marks_unvalidated(): void
    {
        // Backend: saving a valid model with the provider's own endpoint keeps it.
        ChatbotSetting::create([
            'provider' => 'openai',
            'encrypted_api_key' => 'sk-key',
            'model' => 'gpt-4o-mini',
            'endpoint' => 'https://api.openai.com/v1',
            'is_enabled' => true,
            'is_verified' => true,
        ]);

        Http::fake(['api.openai.com/v1/models' => Http::response(['data' => []], 200)]);

        $this->actingAs($this->admin())
            ->postJson(route('admin.ai.settings.simpan_aktifkan'), [
                'provider' => 'openai',
                'api_key' => 'sk-key',
                'model' => 'gpt-4o',
                'endpoint' => 'https://api.openai.com/v1',
            ])
            ->assertOk()
            ->assertJsonPath('model', 'gpt-4o');

        $setting = ChatbotSetting::query()->where('provider', 'openai')->firstOrFail();
        $this->assertSame('https://api.openai.com/v1', $setting->endpoint);
        $this->assertSame('gpt-4o', $setting->model);
    }

    public function test_save_with_invalid_api_key_keeps_old_provider_active(): void
    {
        $old = ChatbotSetting::create([
            'provider' => 'gemini',
            'encrypted_api_key' => 'AIza-old',
            'model' => 'gemini-2.5-flash',
            'endpoint' => 'https://generativelanguage.googleapis.com/v1beta',
            'is_enabled' => true,
            'is_verified' => true,
        ]);

        Http::fake(['api.anthropic.com/*' => Http::response([], 401)]);

        $this->actingAs($this->admin())
            ->postJson(route('admin.ai.settings.simpan_aktifkan'), [
                'provider' => 'claude',
                'api_key' => 'sk-ant-bad',
                'model' => 'claude-3-5-haiku-latest',
            ])
            ->assertStatus(422);

        $this->assertTrue($old->fresh()->is_enabled);
        $this->assertNull(ChatbotSetting::query()->where('provider', 'claude')->first());
    }

    public function test_successful_save_with_valid_api_key_and_model_activates_new_provider_only(): void
    {
        $old = ChatbotSetting::create([
            'provider' => 'gemini',
            'encrypted_api_key' => 'AIza-old',
            'model' => 'gemini-2.5-flash',
            'is_enabled' => true,
            'is_verified' => true,
        ]);

        Http::fake(['api.anthropic.com/v1/messages' => Http::response(['content' => [['text' => 'ok']]], 200)]);

        $this->actingAs($this->admin())
            ->postJson(route('admin.ai.settings.simpan_aktifkan'), [
                'provider' => 'claude',
                'api_key' => 'sk-ant-valid',
                'model' => 'claude-3-5-haiku-latest',
                'endpoint' => 'https://api.anthropic.com/v1',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('provider', 'claude');

        $claude = ChatbotSetting::query()->where('provider', 'claude')->firstOrFail();
        $this->assertTrue($claude->is_enabled);
        $this->assertTrue($claude->is_verified);
        $this->assertSame('https://api.anthropic.com/v1', $claude->endpoint);
        $this->assertFalse($old->fresh()->is_enabled);
        $this->assertSame('AIza-old', $old->fresh()->encrypted_api_key);
        $this->assertSame(1, ChatbotSetting::query()->where('is_enabled', true)->count());
    }

    public function test_frontend_script_syncs_provider_change_to_endpoint_model_and_validation_state(): void
    {
        $blade = file_get_contents(resource_path('views/admin/ai/settings.blade.php'));

        // Provider change handler exists and resets endpoint, model, validation.
        $this->assertStringContainsString("providerSelect.addEventListener('change'", $blade);
        $this->assertStringContainsString('endpointInput.value = meta.endpoint', $blade);
        $this->assertStringContainsString("setValidation('unknown')", $blade);

        // Model change marks config unvalidated but keeps endpoint.
        $this->assertStringContainsString("modelSelect.addEventListener('change', function () { setValidation('unknown'); })", $blade);

        // No confirmation alert()/confirm() calls.
        $this->assertStringNotContainsString('alert(', $blade);
        $this->assertStringNotContainsString('confirm(', $blade);
    }

    public function test_provider_meta_script_renders_all_four_providers_with_endpoints(): void
    {
        $html = $this->actingAs($this->admin())->get(route('admin.ai.settings.index'))->assertOk()->getContent();

        $this->assertStringContainsString('id="ai-provider-meta"', $html);
        foreach (['openai', 'gemini', 'claude', 'deepseek'] as $provider) {
            $this->assertStringContainsString('"'.$provider.'"', $html);
        }
    }
}
