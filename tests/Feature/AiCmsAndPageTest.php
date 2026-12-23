<?php

namespace Tests\Feature;

use App\Models\ChatbotConversation;
use App\Models\ChatbotKnowledgeEntry;
use App\Models\ChatbotSetting;
use App\Models\Customer;
use App\Models\User;
use App\Services\Chatbot\ChatbotEndpointValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiCmsAndPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('storefront.chatbot_launcher');
    }

    private function admin(string $role = User::ROLE_ADMIN): User
    {
        return User::create([
            'name' => 'Admin AI '.$role,
            'email' => $role.'-ai@qa.test',
            'password' => 'password',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_menu_ai_rbac_restricts_access_to_super_admin(): void
    {
        $routes = [
            route('admin.ai.settings.index'),
            route('admin.ai.knowledge.index'),
            route('admin.ai.conversations.index'),
        ];

        foreach ($routes as $url) {
            $this->get($url)->assertRedirect(route('admin.login'));
        }

        foreach ([User::ROLE_PRODUCT, User::ROLE_ORDER, User::ROLE_SERVICE] as $role) {
            $user = $this->admin($role);
            foreach ($routes as $url) {
                $this->actingAs($user)->get($url)->assertForbidden();
            }
        }

        $superAdmin = $this->admin(User::ROLE_ADMIN);
        foreach ($routes as $url) {
            $this->actingAs($superAdmin)->get($url)->assertOk();
        }
    }

    public function test_ssrf_endpoint_validator_blocks_insecure_and_internal_urls(): void
    {
        $validator = app(ChatbotEndpointValidator::class);

        $this->assertNotNull($validator->validate('http://api.openai.com/v1'));
        $this->assertNotNull($validator->validate('https://localhost/v1'));
        $this->assertNotNull($validator->validate('https://127.0.0.1/v1'));
        $this->assertNotNull($validator->validate('https://169.254.169.254/latest/meta-data'));
        $this->assertNotNull($validator->validate('https://10.0.0.1/v1'));
        $this->assertNotNull($validator->validate('https://service.local/v1'));
        $this->assertNotNull($validator->validate('https://user:pass@api.openai.com/v1'));
        $this->assertNotNull($validator->validate('https://api.openai.com/v1?key=secret'));

        $this->assertNull($validator->validate('https://generativelanguage.googleapis.com/v1beta/models'));
        $this->assertNull($validator->validate('https://openrouter.ai/api/v1'));
    }

    public function test_admin_can_configure_verify_toggle_and_encrypt_gemini_and_openai_compatible(): void
    {
        $admin = $this->admin();

        // Reject SSRF endpoint.
        $this->actingAs($admin)->post(route('admin.ai.settings.update'), [
            'provider' => 'openai_compatible',
            'endpoint' => 'https://127.0.0.1:8080/v1',
            'model' => 'test-model',
            'api_key' => 'secret-local-key',
        ])->assertSessionHasErrors('endpoint');

        // Cannot toggle on without an API key.
        $this->actingAs($admin)->post(route('admin.ai.settings.toggle'), [
            'provider' => 'gemini',
        ])->assertSessionHasErrors('api_key');

        // Save Gemini with custom model + endpoint + verify_on_save using header auth (not query param).
        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models' => Http::response(['models' => []], 200),
            'openrouter.ai/api/v1/models' => Http::response(['data' => []], 200),
        ]);

        $this->actingAs($admin)->post(route('admin.ai.settings.update'), [
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash-lite',
            'endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models',
            'api_key' => 'AIza-secret-gemini-value',
            'is_enabled' => '1',
            'verify_on_save' => '1',
        ])->assertRedirect()->assertSessionHas('success');

        $gemini = ChatbotSetting::where('provider', 'gemini')->firstOrFail();
        $this->assertTrue($gemini->is_enabled);
        $this->assertTrue($gemini->is_verified);
        $this->assertNotNull($gemini->last_checked_at);
        $this->assertSame('gemini-2.5-flash-lite', $gemini->model);
        $this->assertSame('AIza-secret-gemini-value', $gemini->encrypted_api_key);

        $raw = DB::table('chatbot_settings')->where('id', $gemini->id)->value('encrypted_api_key');
        $this->assertNotSame('AIza-secret-gemini-value', $raw);

        Http::assertSent(fn ($request) => $request->hasHeader('x-goog-api-key', 'AIza-secret-gemini-value')
            && ! str_contains($request->url(), 'AIza-secret-gemini-value'));

        // Secret never appears in admin HTML.
        $this->actingAs($admin)->get(route('admin.ai.settings.index'))
            ->assertOk()
            ->assertSee('Aktif · terverifikasi')
            ->assertDontSee('AIza-secret-gemini-value');

        // Save OpenAI-compatible provider and verify.
        $this->actingAs($admin)->post(route('admin.ai.settings.update'), [
            'provider' => 'openai_compatible',
            'model' => 'llama-3.3-70b-versatile',
            'endpoint' => 'https://openrouter.ai/api/v1',
            'api_key' => 'sk-or-secret-value',
            'verify_on_save' => '1',
        ])->assertRedirect()->assertSessionHas('success');

        $compat = ChatbotSetting::where('provider', 'openai_compatible')->firstOrFail();
        $this->assertTrue($compat->is_verified);

        // Blank API key preserves existing encrypted key.
        $this->actingAs($admin)->post(route('admin.ai.settings.update'), [
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
            'endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models',
            'api_key' => '',
            'is_enabled' => '1',
        ])->assertRedirect();

        $this->assertSame('AIza-secret-gemini-value', $gemini->fresh()->encrypted_api_key);
        $this->assertSame('gemini-2.5-flash', $gemini->fresh()->model);
        $this->assertFalse($gemini->fresh()->is_verified);

        // Toggle off.
        $this->actingAs($admin)->post(route('admin.ai.settings.toggle'), ['provider' => 'gemini'])->assertRedirect();
        $this->assertFalse($gemini->fresh()->is_enabled);
    }

    public function test_knowledge_management_crud_and_prompt_grounding(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.ai.knowledge.store'), [
            'title' => 'Tukar Ukuran 7 Hari',
            'category' => 'retur',
            'content' => 'Pelanggan dapat menukar ukuran maksimal 7 hari selama tag masih terpasang.',
            'keywords' => 'tukar, ukuran, retur',
            'priority' => 10,
            'is_active' => '1',
        ])->assertRedirect(route('admin.ai.knowledge.index'));

        $entry = ChatbotKnowledgeEntry::firstOrFail();

        $this->actingAs($admin)->get(route('admin.ai.knowledge.index', ['category' => 'retur', 'q' => 'Tukar']))
            ->assertOk()
            ->assertSee('Tukar Ukuran 7 Hari');

        // Verify active knowledge entry is injected into chatbot provider prompt.
        ChatbotSetting::create([
            'provider' => 'openai_compatible',
            'model' => 'llama-3.3-70b-versatile',
            'endpoint' => 'https://openrouter.ai/api/v1',
            'encrypted_api_key' => 'sk-or-chat-test',
            'is_enabled' => true,
        ]);

        $capturedSystem = '';
        Http::fake([
            'openrouter.ai/api/v1/chat/completions' => function ($request) use (&$capturedSystem) {
                $capturedSystem = (string) ($request['messages'][0]['content'] ?? '');

                return Http::response([
                    'choices' => [['message' => ['content' => '{"answer":"Bisa tukar ukuran maksimal 7 hari."}']]],
                ]);
            },
        ]);

        $this->postJson(route('chatbot.message'), ['message' => 'Bagaimana cara tukar ukuran sepatu?'])
            ->assertOk()
            ->assertJsonPath('provider', 'openai_compatible')
            ->assertJsonPath('text', 'Bisa tukar ukuran maksimal 7 hari.');

        $this->assertStringContainsString('Tukar Ukuran 7 Hari', $capturedSystem);
        $this->assertStringContainsString('maksimal 7 hari', $capturedSystem);

        // Update and delete knowledge entry.
        $this->actingAs($admin)->put(route('admin.ai.knowledge.update', $entry), [
            'title' => 'Tukar Ukuran 14 Hari',
            'category' => 'retur',
            'content' => 'Diperpanjang menjadi 14 hari.',
            'keywords' => 'tukar, ukuran',
            'priority' => 5,
            'is_active' => '1',
        ])->assertRedirect(route('admin.ai.knowledge.index'));

        $this->assertSame('Tukar Ukuran 14 Hari', $entry->fresh()->title);

        $this->actingAs($admin)->delete(route('admin.ai.knowledge.destroy', $entry))
            ->assertRedirect(route('admin.ai.knowledge.index'));

        $this->assertDatabaseMissing('chatbot_knowledge_entries', ['id' => $entry->id]);
    }

    public function test_floating_launcher_redirects_to_asisten_ai_and_respects_toggle(): void
    {
        $this->withoutVite();

        foreach (['/', '/katalog', '/tentang'] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertSee('data-chatbot-widget', false)
                ->assertSee('id="chatbot-panel"', false)
                ->assertSee('data-chatbot-form', false)
                ->assertSee('data-chatbot-toggle', false)
                ->assertSee('href="'.route('ai.chat').'"', false);
        }

        // Dedicated /asisten-ai page does not render the floating launcher itself.
        $this->get(route('ai.chat'))
            ->assertOk()
            ->assertDontSee('data-chatbot-widget', false)
            ->assertSee('Planet AI')
            ->assertSee('Asisten AI sedang dalam pemeliharaan');

        // Disable popup launcher via CMS.
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.ai.settings.widget'), [
            'display_name' => 'Planet Helper',
            'popup_label' => 'Buka Planet Helper',
            'popup_greeting' => 'Halo, butuh bantuan?',
            'welcome_message' => 'Selamat datang di Planet Helper!',
            'system_prompt' => 'Jawab sopan dan ringkas.',
            'quick_prompts_text' => "Rekomendasi lari\nCek cabang",
            // popup_enabled omitted => false
        ])->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertDontSee('data-chatbot-widget', false);

        // Dedicated page still works and shows customized persona & quick prompts.
        $this->get(route('ai.chat'))
            ->assertOk()
            ->assertSee('Planet Helper')
            ->assertSee('Selamat datang di Planet Helper!')
            ->assertSee('Rekomendasi lari');
    }

    public function test_chat_page_persists_history_reset_and_admin_conversations_log(): void
    {
        $this->withoutVite();
        $admin = $this->admin();
        $customer = Customer::create([
            'name' => 'Rina Pelanggan',
            'email' => 'rina-ai@qa.test',
            'password' => 'password123',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        ChatbotSetting::create([
            'provider' => 'openai',
            'encrypted_api_key' => 'sk-test-history',
            'is_enabled' => true,
        ]);

        Http::fake([
            'api.openai.com/*' => Http::response([
                'choices' => [['message' => ['content' => '{"answer":"Silakan cek katalog running kami."}']]],
            ]),
        ]);

        $this->actingAs($customer, 'customer')
            ->postJson(route('chatbot.message'), ['message' => 'Rekomendasi sepatu lari dong'])
            ->assertOk();

        $conversation = ChatbotConversation::firstOrFail();
        $this->assertSame($customer->id, $conversation->customer_id);
        $this->assertSame('openai', $conversation->provider);
        $this->assertNotEmpty($conversation->title);

        $this->actingAs($customer, 'customer')
            ->get(route('ai.chat'))
            ->assertOk()
            ->assertSee('Rekomendasi sepatu lari dong')
            ->assertSee('Silakan cek katalog running kami.');

        // Reset session starts a new empty conversation on /asisten-ai.
        $this->actingAs($customer, 'customer')
            ->postJson(route('chatbot.reset'))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->actingAs($customer, 'customer')
            ->get(route('ai.chat'))
            ->assertOk()
            ->assertDontSee('Silakan cek katalog running kami.');

        // Admin can inspect and delete conversation logs.
        $this->actingAs($admin, 'web')->get(route('admin.ai.conversations.index', ['visitor_type' => 'customer']))
            ->assertOk()
            ->assertSee('Rina Pelanggan')
            ->assertSee('Rekomendasi sepatu lari dong');

        $this->actingAs($admin, 'web')->get(route('admin.ai.conversations.show', $conversation))
            ->assertOk()
            ->assertSee('Silakan cek katalog running kami.');

        $this->actingAs($admin, 'web')->delete(route('admin.ai.conversations.destroy', $conversation))
            ->assertRedirect(route('admin.ai.conversations.index'));

        $this->assertDatabaseMissing('chatbot_conversations', ['id' => $conversation->id]);
    }
}
