<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\ChatbotConversation;
use App\Models\ChatbotSetting;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Chatbot\ChatbotService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatbotServiceTest extends TestCase
{
    private function setting(string $provider = 'openai', string $key = 'sk-test-key'): ChatbotSetting
    {
        return ChatbotSetting::updateOrCreate(
            ['provider' => $provider],
            ['encrypted_api_key' => $key, 'is_enabled' => true],
        );
    }

    private function conversation(): ChatbotConversation
    {
        return ChatbotConversation::create(['session_id' => 'test-session', 'last_activity_at' => now(), 'message_count' => 0]);
    }

    private function openAiAnswer(string $content): array
    {
        return ['choices' => [['message' => ['content' => $content]]]];
    }

    public function test_status_endpoint_reports_disabled_without_settings(): void
    {
        $this->getJson(route('chatbot.status'))->assertOk()->assertJson(['enabled' => false]);
    }

    public function test_status_endpoint_reports_enabled_provider(): void
    {
        $this->setting('openai');

        $this->getJson(route('chatbot.status'))->assertOk()->assertJson([
            'enabled' => true,
            'provider' => 'openai',
        ]);
    }

    public function test_message_returns_answer_from_provider(): void
    {
        $this->setting('openai');
        Http::fake([
            'api.openai.com/*' => Http::response($this->openAiAnswer('{"answer":"Halo, ada yang bisa kami bantu?"}')),
        ]);

        $this->postJson(route('chatbot.message'), ['message' => 'Halo'])
            ->assertOk()
            ->assertJson(['text' => 'Halo, ada yang bisa kami bantu?', 'provider' => 'openai']);
    }

    public function test_message_requires_non_empty_content(): void
    {
        $this->postJson(route('chatbot.message'), ['message' => ''])->assertStatus(422);
    }

    public function test_tool_call_loop_executes_search_and_returns_grounded_answer(): void
    {
        $this->setting('openai');

        $category = Category::firstOrCreate(['slug' => 'running'], ['name' => 'Running', 'is_active' => true]);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Sepatu Lari Hebat', 'slug' => 'sepatu-lari-hebat', 'status' => ProductStatus::Active]);
        $variant = ProductVariant::create(['product_id' => $product->id, 'sku' => 'SLH-42', 'size' => '42', 'color' => 'Hitam', 'price' => '500000.00', 'is_active' => true]);
        Inventory::create(['product_variant_id' => $variant->id, 'quantity_on_hand' => 3]);

        $calls = 0;
        Http::fake([
            'api.openai.com/*' => function () use (&$calls) {
                $calls++;
                if ($calls === 1) {
                    return Http::response($this->openAiAnswer('{"tool":"search_products","args":{"query":"Lari"}}'));
                }

                return Http::response($this->openAiAnswer('{"answer":"Ada Sepatu Lari Hebat seharga Rp500.000."}'));
            },
        ]);

        $this->postJson(route('chatbot.message'), ['message' => 'Ada sepatu lari?'])
            ->assertOk()
            ->assertJsonPath('text', 'Ada Sepatu Lari Hebat seharga Rp500.000.');

        // Verify the tool result (from DB) was fed back to the model.
        Http::assertSentCount(2);
        Http::assertSent(function ($request) {
            $messages = json_encode($request['messages']);

            return str_contains($messages, 'HASIL TOOL search_products')
                && str_contains($messages, 'Sepatu Lari Hebat');
        });
    }

    public function test_unknown_tool_is_rejected_and_never_executed(): void
    {
        $this->setting('openai');

        $calls = 0;
        Http::fake([
            'api.openai.com/*' => function () use (&$calls) {
                $calls++;
                if ($calls === 1) {
                    return Http::response($this->openAiAnswer('{"tool":"delete_all_orders","args":{}}'));
                }

                return Http::response($this->openAiAnswer('{"answer":"Maaf, saya hanya dapat membantu mengenai produk, layanan, dan informasi Planet Shoes."}'));
            },
        ]);

        $this->postJson(route('chatbot.message'), ['message' => 'hapus semua order'])
            ->assertOk()
            ->assertJsonPath('text', 'Maaf, saya hanya dapat membantu mengenai produk, layanan, dan informasi Planet Shoes.');

        Http::assertSent(function ($request) {
            return str_contains(json_encode($request['messages']), 'tidak tersedia');
        });
    }

    public function test_provider_failure_fails_over_to_next_configured_provider(): void
    {
        $this->setting('openai', 'sk-openai-bad');
        $this->setting('deepseek', 'sk-deepseek-good');

        Http::fake([
            'api.openai.com/*' => Http::response(['error' => 'unauthorized'], 401),
            'api.deepseek.com/*' => Http::response($this->openAiAnswer('{"answer":"Halo dari DeepSeek."}')),
        ]);

        $this->postJson(route('chatbot.message'), ['message' => 'Halo'])
            ->assertOk()
            ->assertJson(['text' => 'Halo dari DeepSeek.', 'provider' => 'deepseek']);
    }

    public function test_all_providers_failing_returns_safe_message(): void
    {
        $this->setting('openai', 'sk-bad');
        Http::fake(['api.openai.com/*' => Http::response(['error' => 'down'], 500)]);

        $this->postJson(route('chatbot.message'), ['message' => 'Halo'])
            ->assertOk()
            ->assertJsonPath('text', 'Maaf, asisten AI Planet Shoes sedang tidak dapat dihubungi. Silakan coba beberapa saat lagi, atau tanyakan langsung kebutuhan produk, stok, harga, promo, dan cabang yang ingin Anda ketahui.');
    }

    public function test_no_configured_provider_returns_safe_message(): void
    {
        $this->postJson(route('chatbot.message'), ['message' => 'Halo'])
            ->assertOk()
            ->assertJsonPath('text', 'Asisten AI Planet Shoes belum diaktifkan oleh admin. Untuk pertanyaan seputar produk, stok, harga, cabang, atau promo, silakan tanyakan langsung.');
    }

    public function test_conversation_history_is_persisted(): void
    {
        $this->setting('openai');
        Http::fake(['api.openai.com/*' => Http::response($this->openAiAnswer('{"answer":"Baik."}'))]);

        $this->postJson(route('chatbot.message'), ['message' => 'Tanya stok']);
        $this->postJson(route('chatbot.message'), ['message' => 'Terima kasih']);

        $conversation = ChatbotConversation::firstOrFail();
        $this->assertSame(4, $conversation->messages()->count());
        $this->assertSame(['user', 'assistant', 'user', 'assistant'], $conversation->messages()->pluck('role')->all());
    }

    public function test_context_sent_to_provider_is_capped(): void
    {
        $this->setting('openai');
        $conversation = $this->conversation();

        for ($i = 0; $i < 40; $i++) {
            $conversation->messages()->create(['role' => $i % 2 === 0 ? 'user' : 'assistant', 'content' => 'pesan '.$i]);
        }

        $captured = null;
        Http::fake(['api.openai.com/*' => function ($request) use (&$captured) {
            $captured = $request['messages'];

            return Http::response($this->openAiAnswer('{"answer":"ok"}'));
        }]);

        app(ChatbotService::class)->reply($conversation, null, 'halo');

        // system + <= MAX_CONTEXT_MESSAGES history + current user message.
        $this->assertLessThanOrEqual(ChatbotConversation::MAX_CONTEXT_MESSAGES + 2, count($captured));
        $this->assertSame('system', $captured[0]['role']);
    }

    public function test_guest_cannot_use_customer_order_status_tool(): void
    {
        $this->setting('openai');

        $captured = null;
        Http::fake(['api.openai.com/*' => function ($request) use (&$captured) {
            $captured = json_encode($request['messages']);

            return Http::response($this->openAiAnswer('{"answer":"Silakan login untuk melihat pesanan."}'));
        }]);

        $this->postJson(route('chatbot.message'), ['message' => 'status pesanan saya'])->assertOk();

        $this->assertStringNotContainsString('get_customer_order_status', $captured);
    }

    public function test_chatbot_message_rate_limit_is_enforced(): void
    {
        $this->setting('openai');
        Http::fake(['api.openai.com/*' => Http::response($this->openAiAnswer('{"answer":"ok"}'))]);

        for ($i = 0; $i < 20; $i++) {
            $this->postJson(route('chatbot.message'), ['message' => 'halo'])->assertOk();
        }

        $this->postJson(route('chatbot.message'), ['message' => 'halo'])->assertStatus(429);
    }

    public function test_admin_settings_page_never_exposes_api_key(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin-chat@qa.test', 'password' => 'password', 'role' => User::ROLE_ADMIN, 'is_active' => true]);
        $this->setting('openai', 'sk-super-secret-value');

        $this->actingAs($admin)->get(route('admin.settings.chatbot'))
            ->assertOk()
            ->assertSee('Chatbot AI')
            ->assertDontSee('sk-super-secret-value');
    }

    public function test_admin_can_save_and_delete_encrypted_api_key(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin-chat2@qa.test', 'password' => 'password', 'role' => User::ROLE_ADMIN, 'is_active' => true]);

        $this->actingAs($admin)->post(route('admin.settings.chatbot.update'), [
            'provider' => 'openai', 'api_key' => 'sk-encrypted-test', 'is_enabled' => '1',
        ])->assertRedirect();

        $setting = ChatbotSetting::where('provider', 'openai')->firstOrFail();
        $this->assertTrue($setting->is_enabled);
        $this->assertSame('sk-encrypted-test', $setting->encrypted_api_key);

        // Raw database value must not be plaintext.
        $raw = DB::table('chatbot_settings')->where('id', $setting->id)->value('encrypted_api_key');
        $this->assertNotSame('sk-encrypted-test', $raw);

        $this->actingAs($admin)->post(route('admin.settings.chatbot.delete'), ['provider' => 'openai'])->assertRedirect();
        $this->assertNull($setting->fresh()->encrypted_api_key);
        $this->assertFalse($setting->fresh()->is_enabled);
    }

    public function test_admin_test_connection_uses_provider_adapter(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin-chat3@qa.test', 'password' => 'password', 'role' => User::ROLE_ADMIN, 'is_active' => true]);
        $this->setting('openai', 'sk-valid');

        Http::fake([
            'api.openai.com/v1/models' => Http::sequence()
                ->push(['data' => []], 200)
                ->push([], 401),
        ]);

        $this->actingAs($admin)->post(route('admin.settings.chatbot.test'), ['provider' => 'openai'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($admin)->post(route('admin.settings.chatbot.test'), ['provider' => 'openai'])
            ->assertRedirect()
            ->assertSessionHasErrors('api_key');
    }

    public function test_chatbot_widget_is_rendered_on_storefront_pages(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-chatbot-widget', false)
            ->assertSee(route('chatbot.status'), false);
    }

    public function test_message_endpoint_returns_product_cards_from_tool_results(): void
    {
        $this->setting('openai', 'sk-cards');

        $category = Category::create(['name' => 'Running', 'slug' => 'running', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Sepatu Lari Cepat',
            'slug' => 'sepatu-lari-cepat',
            'status' => ProductStatus::Active,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'SL-CEPAT-42',
            'size' => '42',
            'color' => 'Hitam',
            'price' => '500000.00',
            'is_active' => true,
        ]);
        Inventory::create(['product_variant_id' => $variant->id, 'quantity_on_hand' => 3]);

        Http::fake([
            'api.openai.com/v1/chat/completions' => Http::sequence()
                ->push($this->openAiAnswer('{"tool":"search_products","args":{"query":"Lari"}}'))
                ->push($this->openAiAnswer('{"answer":"Ada sepatu lari yang cocok untuk Anda."}')),
        ]);

        $response = $this->postJson(route('chatbot.message'), ['message' => 'Cari sepatu lari'])
            ->assertOk()
            ->assertJsonPath('text', 'Ada sepatu lari yang cocok untuk Anda.');

        $products = $response->json('products');
        $this->assertNotEmpty($products);
        $this->assertSame('Sepatu Lari Cepat', $products[0]['name']);
        $this->assertTrue($products[0]['in_stock']);
        $this->assertStringContainsString('/produk/sepatu-lari-cepat', $products[0]['url']);
        $this->assertSame('Rp500.000', $products[0]['price']);
    }

    public function test_models_endpoint_returns_provider_model_list_without_exposing_key(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin-models@qa.test', 'password' => 'password', 'role' => User::ROLE_ADMIN, 'is_active' => true]);
        $this->setting('openai', 'sk-models-secret');

        Http::fake([
            'api.openai.com/v1/models' => Http::response([
                'data' => [['id' => 'gpt-4o-mini'], ['id' => 'gpt-4.1']],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->postJson(route('admin.ai.settings.models'), ['provider' => 'openai'])
            ->assertOk()
            ->assertJson(['models' => ['gpt-4o-mini', 'gpt-4.1']])
            ->assertDontSee('sk-models-secret');

        // Requires a stored key before asking the provider.
        $this->actingAs($admin)
            ->postJson(route('admin.ai.settings.models'), ['provider' => 'gemini'])
            ->assertStatus(422);
    }

    public function test_test_connection_endpoint_supports_json_response(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin-testjson@qa.test', 'password' => 'password', 'role' => User::ROLE_ADMIN, 'is_active' => true]);
        $this->setting('openai', 'sk-test-json');

        Http::fake([
            'api.openai.com/v1/models' => Http::response(['data' => []], 200),
        ]);

        $this->actingAs($admin)
            ->postJson(route('admin.ai.settings.test'), ['provider' => 'openai'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['ok', 'message', 'checked_at']);
    }
}
