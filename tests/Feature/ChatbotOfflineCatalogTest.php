<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ChatbotSetting;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Chatbot\ChatbotFallbackEngine;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Regression for Planet AI: catalog questions must still be answered from the
 * database when every AI provider is offline or no provider is configured.
 *
 * The deterministic engine (ChatbotFallbackEngine) is the source of truth for
 * product facts. These tests lock:
 *   - intent routing for all 15 catalog/service intents,
 *   - grounded answers (names, prices, stock, URLs come from the DB),
 *   - max 10 discovery / max 5 recommendation results,
 *   - the football → futsal alternative with an explicit disclaimer,
 *   - provider failure is never reported as "product not found",
 *   - no hardcoded WhatsApp number in the AI fallback messages.
 */
class ChatbotOfflineCatalogTest extends TestCase
{
    private function product(
        string $name,
        string $categorySlug = 'running',
        string $categoryName = 'Running',
        ?string $brand = null,
        string $price = '500000.00',
        ?int $stock = 5,
        string $size = '42',
    ): Product {
        $category = Category::firstOrCreate(['slug' => $categorySlug], ['name' => $categoryName, 'is_active' => true]);
        $brandId = $brand ? Brand::firstOrCreate(['slug' => str()->slug($brand)], ['name' => $brand, 'is_active' => true])->id : null;

        $product = Product::create([
            'category_id' => $category->id,
            'brand_id' => $brandId,
            'name' => $name,
            'slug' => str()->slug($name),
            'status' => ProductStatus::Active,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => strtoupper(str()->slug($name)).'-'.$size,
            'size' => $size,
            'color' => 'Hitam',
            'price' => $price,
            'is_active' => true,
        ]);

        if ($stock !== null) {
            Inventory::create(['product_variant_id' => $variant->id, 'quantity_on_hand' => $stock]);
        }

        return $product;
    }

    private function engine(): ChatbotFallbackEngine
    {
        return app(ChatbotFallbackEngine::class);
    }

    public function test_deterministic_intent_routing_covers_all_supported_intents(): void
    {
        $cases = [
            'sepatu apa saja yang tersedia?' => 'product_discovery',
            'rekomendasi sepatu sepak bola' => 'product_recommendation',
            'ada sepatu puma?' => 'product_search',
            'harga sepatu di bawah 500rb' => 'product_price',
            'stok sepatu ukuran 42' => 'product_stock',
            'ukuran apa saja yang tersedia' => 'product_variant',
            'kategori apa saja' => 'category_search',
            'brand apa saja' => 'brand_search',
            'ada promo?' => 'promotion_search',
            'cabang planet shoes dimana' => 'branch_information',
            'ongkir ke purwokerto berapa' => 'shipping_information',
            'metode pembayaran apa saja' => 'payment_information',
            'cara jadi member' => 'membership_information',
        ];

        foreach ($cases as $message => $intent) {
            $this->assertSame($intent, $this->engine()->detectIntent($message), 'Pesan: '.$message);
        }

        // Chit-chat is left to the AI provider.
        $this->assertNull($this->engine()->detectIntent('halo apa kabar'));
    }

    public function test_discovery_returns_grounded_products_from_db_and_is_capped_at_ten(): void
    {
        foreach (range(1, 12) as $i) {
            $this->product('Sepatu Model '.$i);
        }

        $result = $this->engine()->answer('sepatu apa saja yang tersedia?');

        $this->assertTrue($result['handled']);
        $this->assertTrue($result['ok']);
        $this->assertSame('product_discovery', $result['intent']);
        $this->assertCount(10, $result['products'], 'Discovery must be capped at 10.');
        $this->assertStringContainsString('halaman 2', $result['text']);
        $this->assertStringContainsString('/produk/sepatu-model-1', $result['text']);

        $secondPage = $this->engine()->answer('halaman 2');
        $this->assertCount(2, $secondPage['products']);
    }

    public function test_recommendation_is_capped_at_five_and_uses_real_db_rows(): void
    {
        foreach (range(1, 7) as $i) {
            $this->product('Sepatu Futsal '.$i, 'futsal', 'Futsal');
        }

        $result = $this->engine()->answer('rekomendasi sepatu futsal');

        $this->assertSame('product_recommendation', $result['intent']);
        $this->assertCount(5, $result['products']);
        $this->assertStringStartsWith('Sepatu Futsal ', $result['products'][0]['name']);
        $this->assertStringContainsString('Rp500.000', $result['text']);
    }

    public function test_football_question_falls_back_to_futsal_with_explicit_disclaimer(): void
    {
        $this->product('Sepatu Futsal Pro', 'futsal', 'Futsal');

        $result = $this->engine()->answer('rekomendasi sepatu sepak bola');

        $this->assertSame('product_recommendation', $result['intent']);
        $this->assertNotEmpty($result['products']);
        $this->assertStringContainsString('belum ada produk yang cocok', $result['text']);
        $this->assertStringContainsString('bukan sepakbola', $result['text']);
        $this->assertStringContainsString('Futsal Pro', $result['text']);
    }

    public function test_price_filter_uses_variant_prices_and_parses_budget(): void
    {
        $this->product('Sepatu Murah', price: '150000.00');
        $this->product('Sepatu Mahal', price: '2500000.00');

        $result = $this->engine()->answer('harga sepatu di bawah 500rb');

        $this->assertSame('product_price', $result['intent']);
        $this->assertCount(1, $result['products']);
        $this->assertSame('Sepatu Murah', $result['products'][0]['name']);
    }

    public function test_stock_intent_reports_available_vs_sold_out_from_inventory(): void
    {
        $this->product('Sepatu Ready', price: '100000.00', stock: 4);
        $this->product('Sepatu Kosong', price: '100000.00', stock: 0);

        $result = $this->engine()->answer('stok sepatu ukuran 42');

        $this->assertSame('product_stock', $result['intent']);
        $labels = collect($result['products'])->pluck('in_stock', 'name')->all();
        $this->assertTrue($labels['Sepatu Ready']);
        $this->assertFalse($labels['Sepatu Kosong']);
    }

    public function test_unknown_product_never_returns_fictional_data(): void
    {
        $this->product('Sepatu Lari Hebat');

        $result = $this->engine()->answer('ada sepatu astronot terbang?');

        $this->assertTrue($result['handled']);
        $this->assertSame([], $result['products']);
        $this->assertStringContainsString('belum menemukan', $result['text']);
        $this->assertStringNotContainsString('Rp', $result['text']);
    }

    public function test_offline_providers_still_answer_catalog_questions_via_deterministic_engine(): void
    {
        $this->product('Sepatu Lari Cepat', price: '500000.00', stock: 3);

        ChatbotSetting::updateOrCreate(
            ['provider' => 'openai'],
            ['encrypted_api_key' => 'sk-broken', 'is_enabled' => true],
        );
        Http::fake(['api.openai.com/*' => Http::response(['error' => 'down'], 500)]);

        $response = $this->postJson(route('chatbot.message'), ['message' => 'sepatu apa saja yang tersedia?'])
            ->assertOk();

        $response->assertJsonPath('source', 'catalog');
        $this->assertStringContainsString('Sepatu Lari Cepat', $response->json('text'));
        $this->assertSame('Sepatu Lari Cepat', $response->json('products.0.name'));
        $this->assertSame('Rp500.000', $response->json('products.0.price'));
    }

    public function test_no_configured_provider_still_answers_catalog_questions(): void
    {
        $this->product('Sepatu Futsal Andalan', 'futsal', 'Futsal', price: '300000.00');

        $response = $this->postJson(route('chatbot.message'), ['message' => 'rekomendasi sepatu futsal'])
            ->assertOk();

        $this->assertSame('catalog', $response->json('source'));
        $this->assertNotEmpty($response->json('products'));
        $this->assertSame('Sepatu Futsal Andalan', $response->json('products.0.name'));
    }

    public function test_provider_failure_is_never_reported_as_product_not_found(): void
    {
        ChatbotSetting::updateOrCreate(
            ['provider' => 'openai'],
            ['encrypted_api_key' => 'sk-bad', 'is_enabled' => true],
        );
        Http::fake(['api.openai.com/*' => Http::response(['error' => 'down'], 500)]);

        $response = $this->postJson(route('chatbot.message'), ['message' => 'Halo'])
            ->assertOk();

        $text = (string) $response->json('text');
        $this->assertStringContainsString('tidak dapat dihubungi', $text);
        $this->assertStringNotContainsString('belum menemukan produk', $text);
        $this->assertStringNotContainsString('0898', $text);
        $this->assertStringNotContainsString('WhatsApp', $text);
    }

    public function test_ai_unavailable_messages_do_not_embed_a_phone_number(): void
    {
        $conversation = \App\Models\ChatbotConversation::create([
            'session_id' => 'offline-msg', 'last_activity_at' => now(), 'message_count' => 0,
        ]);

        $reply = app(\App\Services\Chatbot\ChatbotService::class)->reply($conversation, null, 'Halo, apa kabar?');

        $this->assertStringNotContainsString('0898', $reply['text']);
        $this->assertStringNotContainsString('WhatsApp', $reply['text']);
    }
}
