<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ChatbotConversation;
use App\Models\ChatbotSetting;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Chatbot\ChatbotFallbackEngine;
use App\Services\Chatbot\ChatbotService;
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
        $conversation = ChatbotConversation::create([
            'session_id' => 'offline-msg', 'last_activity_at' => now(), 'message_count' => 0,
        ]);

        $reply = app(ChatbotService::class)->reply($conversation, null, 'Halo, apa kabar?');

        $this->assertStringNotContainsString('0898', $reply['text']);
        $this->assertStringNotContainsString('WhatsApp', $reply['text']);
    }

    // ------------------------------------------------------------------
    // Regression suite: reported production issues (quick prompts, price,
    // stock, size filtering, brand normalization, conversation context).
    // ------------------------------------------------------------------

    /**
     * Regression (production screenshot): the quick prompt "Cek stok" used to
     * return intent null (no product noun in the message) → fell through to a
     * failing AI provider → "asisten sedang tidak dapat dihubungi". It must
     * now be a deterministic product_stock answer from the DB.
     */
    public function test_quick_prompt_cek_stok_answers_deterministically_without_ai(): void
    {
        $this->product('Sepatu Stok Ada', stock: 4);
        $this->product('Sepatu Stok Kosong', stock: 0);

        ChatbotSetting::updateOrCreate(
            ['provider' => 'openai'],
            ['encrypted_api_key' => 'sk-broken', 'is_enabled' => true],
        );
        Http::fake(['api.openai.com/*' => Http::response(['error' => 'down'], 500)]);

        $response = $this->postJson(route('chatbot.message'), ['message' => 'Cek stok'])->assertOk();

        $response->assertJsonPath('source', 'catalog');
        $this->assertStringNotContainsString('tidak dapat dihubungi', $response->json('text'));
        $this->assertStringContainsString('Sepatu Stok Ada', $response->json('text'));

        Http::assertNothingSent();
    }

    /**
     * Regression: the quick prompt "Cari produk" used to produce intent
     * product_search with a null keyword → spurious "belum menemukan produk".
     * With an empty keyword it must now list the catalog.
     */
    public function test_quick_prompt_cari_produk_lists_catalog_without_ai(): void
    {
        $this->product('Sepatu Katalog Satu');
        $this->product('Sepatu Katalog Dua');

        ChatbotSetting::updateOrCreate(
            ['provider' => 'openai'],
            ['encrypted_api_key' => 'sk-broken', 'is_enabled' => true],
        );
        Http::fake(['api.openai.com/*' => Http::response(['error' => 'down'], 500)]);

        $response = $this->postJson(route('chatbot.message'), ['message' => 'Cari produk'])->assertOk();

        $response->assertJsonPath('source', 'catalog');
        $this->assertStringContainsString('Sepatu Katalog Satu', $response->json('text'));
        $this->assertNotEmpty($response->json('products'));
        Http::assertNothingSent();
    }

    public function test_price_question_with_brand_filters_to_that_brand_not_whole_catalog(): void
    {
        $this->product('Sepatu Nike Air', brand: 'Nike', price: '900000.00');
        $this->product('Sepatu Adidas Boost', brand: 'Adidas', price: '100000.00');

        $result = $this->engine()->answer('Berapa harga sepatu Nike?');

        $this->assertSame('product_price', $result['intent']);
        $names = collect($result['products'])->pluck('name')->all();
        $this->assertSame(['Sepatu Nike Air'], $names);
        $this->assertStringContainsString('Rp900.000', $result['text']);
        $this->assertStringNotContainsString('Adidas Boost', $result['text']);
    }

    public function test_price_question_with_brand_and_size_shows_only_matching_variant_price(): void
    {
        $nike = $this->product('Sepatu Nike Air', brand: 'Nike', price: '900000.00', size: '42');

        $extra = ProductVariant::create([
            'product_id' => $nike->id, 'sku' => 'NIKE-44', 'size' => '44',
            'color' => 'Putih', 'price' => '1100000.00', 'is_active' => true,
        ]);
        Inventory::create(['product_variant_id' => $extra->id, 'quantity_on_hand' => 2]);

        $this->product('Sepatu Nike Lain', brand: 'Nike', price: '800000.00', size: '40');

        $result = $this->engine()->answer('Berapa harga sepatu Nike ukuran 42?');

        $this->assertSame('product_price', $result['intent']);
        $names = collect($result['products'])->pluck('name')->all();
        $this->assertContains('Sepatu Nike Air', $names);
        $this->assertNotContains('Sepatu Nike Lain', $names);
        $this->assertStringContainsString('Rp900.000', $result['text']);
        $this->assertStringNotContainsString('Rp1.100.000', $result['text']);
    }

    public function test_size_question_answers_only_products_with_that_size_variant(): void
    {
        $this->product('Sepatu Ukuran 43', brand: 'Adidas', size: '43');
        $this->product('Sepatu Ukuran 38', brand: 'Adidas', size: '38');

        $result = $this->engine()->answer('Apakah ada Adidas ukuran 43?');

        $this->assertSame('product_stock', $result['intent']);
        $names = collect($result['products'])->pluck('name')->all();
        $this->assertContains('Sepatu Ukuran 43', $names);
        $this->assertNotContains('Sepatu Ukuran 38', $names);
    }

    public function test_size_question_for_missing_size_returns_honest_no_match(): void
    {
        $this->product('Sepatu Adidas', brand: 'Adidas', size: '42');

        $result = $this->engine()->answer('Apakah ada Adidas ukuran 43?');

        $this->assertSame([], $result['products']);
        $this->assertStringContainsString('belum ditemukan', $result['text']);
        $this->assertStringNotContainsString('Rp', $result['text']);
    }

    /**
     * Regression: size detection used to match the "50" inside a price
     * ("Rp500.000") and the "35" inside "08981103354", misreading price and
     * phone numbers as shoe sizes.
     */
    public function test_size_detection_does_not_confuse_prices_or_phone_numbers(): void
    {
        $this->product('Sepatu Murah', price: '150000.00', size: '41');
        $this->product('Sepatu Mahal', price: '2500000.00', size: '41');

        // "Below Rp500.000" contains 500 → the old regex matched "50".
        $result = $this->engine()->answer('harga sepatu di bawah Rp500.000');

        $this->assertSame('product_price', $result['intent']);
        $names = collect($result->products ?? [])->pluck('name')->all();
        $this->assertSame(['Sepatu Murah'], collect($result['products'])->pluck('name')->all());
        $this->assertNull($result['facts']['size'] ?? null);

        // A phone number contains 35 → must not be read as size 35.
        $stockResult = $this->engine()->answer('cek stok sepatu, wa saya 08981103354');
        $this->assertNotSame('35', (string) ($stockResult['facts']['size'] ?? ''));
    }

    public function test_brand_detection_handles_informal_merk_nike_variants(): void
    {
        $this->product('Sepatu Nike Air', brand: 'Nike', price: '900000.00');
        $this->product('Sepatu Puma Run', brand: 'Puma', price: '500000.00');

        foreach (['merk nike', 'nike', 'NIKE', 'brand nike', 'merek nike'] as $phrase) {
            $result = $this->engine()->answer('Ada sepatu '.$phrase.'?');
            $names = collect($result['products'])->pluck('name')->all();
            $this->assertContains('Sepatu Nike Air', $names, 'Pesan: '.$phrase);
            $this->assertNotContains('Sepatu Puma Run', $names, 'Pesan: '.$phrase);
        }
    }

    /**
     * Follow-up context: "Berapa harganya?" after a product answer must stay
     * scoped to the products that were just discussed — not the whole catalog.
     */
    public function test_follow_up_price_question_uses_conversation_context(): void
    {
        $this->product('Sepatu Nike Air', brand: 'Nike', price: '900000.00');
        $this->product('Sepatu Adidas Boost', brand: 'Adidas', price: '100000.00');

        $context = ['last_bot_product_ids' => [['id' => Product::query()->where('name', 'Sepatu Nike Air')->value('id')]]];

        $result = $this->engine()->answer('Berapa harganya?', null, $context);

        $this->assertSame('product_price', $result['intent']);
        $names = collect($result['products'])->pluck('name')->all();
        $this->assertSame(['Sepatu Nike Air'], $names);

        // And a follow-up about size stays scoped to the context product too.
        $sizeResult = $this->engine()->answer('Kalau ukuran 42?', null, $context);
        $this->assertSame('product_stock', $sizeResult['intent']);
        $names = collect($sizeResult['products'])->pluck('name')->all();
        $this->assertSame(['Sepatu Nike Air'], $names);
    }

    public function test_follow_up_without_context_does_not_hijack_chit_chat(): void
    {
        $this->product('Sepatu Nike Air', brand: 'Nike', price: '900000.00');

        // Chit-chat must still be left to the AI (intent null) even after products exist.
        $this->assertNull($this->engine()->detectIntent('Halo'));
        $this->assertNull($this->engine()->detectIntent('makasih ya'));
    }

    /**
     * The stock answer must show name, brand, size, color, availability,
     * price, and a product link per variant — each from the DB.
     */
    public function test_stock_answer_includes_brand_size_color_price_and_link(): void
    {
        $product = $this->product('Sepatu Lari Pro', brand: 'Nike', price: '750000.00', stock: 2, size: '42');

        $result = $this->engine()->answer('Berapa stok sepatu Nike?');

        $text = $result['text'];
        $this->assertStringContainsString('Sepatu Lari Pro', $text);
        $this->assertStringContainsString('Nike', $text);
        $this->assertStringContainsString('42', $text);
        $this->assertStringContainsString('Hitam', $text);
        $this->assertStringContainsString('Rp750.000', $text);
        $this->assertStringContainsString('/produk/sepatu-lari-pro', $text);
    }

    public function test_stock_question_for_missing_size_or_color_is_honest(): void
    {
        $this->product('Sepatu Nike Air', brand: 'Nike', size: '42', price: '900000.00');

        $byColor = $this->engine()->answer('ada sepatu Nike warna merah?');
        $this->assertStringContainsString('belum ditemukan', $byColor['text']);
        $this->assertStringNotContainsString('Rp', $byColor['text']);
    }

    public function test_catalog_questions_never_call_ai_even_when_provider_works(): void
    {
        $this->product('Sepatu Nike Air', brand: 'Nike', price: '900000.00', stock: 3);

        ChatbotSetting::updateOrCreate(
            ['provider' => 'openai'],
            ['encrypted_api_key' => 'sk-works', 'is_enabled' => true],
        );

        Http::fake([
            'api.openai.com/*' => Http::response(
                $this->openAiAnswer('{"answer":"JANGAN PAKAI INI"}'),
            ),
        ]);

        $response = $this->postJson(route('chatbot.message'), ['message' => 'Berapa harga sepatu Nike?'])->assertOk();

        $response->assertJsonPath('source', 'catalog');
        $this->assertStringNotContainsString('JANGAN PAKAI INI', $response->json('text'));
        $this->assertStringContainsString('Rp900.000', $response->json('text'));
        Http::assertNothingSent();

        // Chit-chat still goes to the AI provider.
        $this->postJson(route('chatbot.message'), ['message' => 'Halo apa kabar?'])
            ->assertOk()
            ->assertJsonPath('provider', 'openai');
    }

    /**
     * End-to-end conversation context: the endpoint persists product cards in
     * assistant metadata, and the next "Berapa harganya?" must be scoped to
     * exactly those products.
     */
    public function test_conversation_context_round_trip_through_message_endpoint(): void
    {
        $this->product('Sepatu Nike Air', brand: 'Nike', price: '900000.00');
        $this->product('Sepatu Adidas Boost', brand: 'Adidas', price: '100000.00');

        $first = $this->postJson(route('chatbot.message'), ['message' => 'Ada sepatu Nike?'])->assertOk();
        $this->assertSame(['Sepatu Nike Air'], collect($first->json('products'))->pluck('name')->all());

        $second = $this->postJson(route('chatbot.message'), ['message' => 'Berapa harganya?'])->assertOk();

        $second->assertJsonPath('source', 'catalog');
        $this->assertSame(['Sepatu Nike Air'], collect($second->json('products'))->pluck('name')->all());
        $this->assertStringContainsString('Rp900.000', $second->json('text'));
        $this->assertStringNotContainsString('Adidas Boost', $second->json('text'));
    }

    private function openAiAnswer(string $content): array
    {
        return ['choices' => [['message' => ['content' => $content]]]];
    }
}
