<?php

namespace App\Services\Chatbot;

use App\Models\ChatbotConversation;
use App\Models\ChatbotKnowledgeEntry;
use App\Models\ChatbotMessage;
use App\Models\ChatbotSetting;
use App\Models\Customer;
use App\Models\Product;
use App\Services\Chatbot\Providers\ChatbotProviderInterface;
use App\Services\Chatbot\Providers\ClaudeProvider;
use App\Services\Chatbot\Providers\DeepSeekProvider;
use App\Services\Chatbot\Providers\GeminiProvider;
use App\Services\Chatbot\Providers\OpenAiCompatibleProvider;
use App\Services\Chatbot\Providers\OpenAiProvider;
use App\Support\Money;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Orchestrator chatbot: prompt-based JSON tool-calling loop yang seragam untuk
 * semua provider (OpenAI, Gemini, Claude, DeepSeek, OpenAI Compatible).
 *
 * Alur satu giliran:
 *  1. Susun konteks (system prompt + knowledge base + riwayat terbatas).
 *  2. Minta model menjawab JSON {"tool": "...", "args": {...}} atau {"answer": "..."}.
 *  3. Bila tool dipanggil, jalankan ChatbotToolService, kirim hasilnya balik.
 *  4. Ulangi sampai model memberi {"answer": "..."} (maks 4 iterasi).
 *  5. Jika provider aktif gagal (timeout/401/429), lanjut ke provider lain
 *     yang punya kunci tersimpan (failover).
 */
class ChatbotService
{
    public const MAX_TOOL_ITERATIONS = 4;

    private const OFF_TOPIC_ANSWER = 'Maaf, saya hanya dapat membantu mengenai produk, layanan, dan informasi Planet Shoes.';

    private const NOT_FOUND_ANSWER = 'Saya belum menemukan produk tersebut di katalog Planet Shoes.';

    private const UNAVAILABLE_ANSWER = 'Saat ini informasi tersebut belum tersedia dalam sistem Planet Shoes. Silakan hubungi customer service.';

    public function __construct(
        private readonly ChatbotToolService $tools,
        private readonly ChatbotEndpointValidator $endpointValidator,
        private readonly ChatbotFallbackEngine $fallback,
    ) {}

    /** @return array<string, ChatbotProviderInterface> */
    public function providers(): array
    {
        return [
            'gemini' => app(GeminiProvider::class),
            'openai' => app(OpenAiProvider::class),
            'claude' => app(ClaudeProvider::class),
            'deepseek' => app(DeepSeekProvider::class),
            'openai_compatible' => app(OpenAiCompatibleProvider::class),
        ];
    }

    /**
     * Susun urutan provider yang akan dicoba: provider aktif dulu, lalu
     * sisanya (failover) yang punya kunci API tersimpan.
     *
     * @return list<array{provider: string, api_key: string, model: ?string, endpoint: ?string, config: array{temperature: ?float, max_tokens: ?int, timeout_seconds: ?int}}>
     */
    public function providerChain(?ChatbotSetting $preferred = null): array
    {
        $settings = ChatbotSetting::query()
            ->whereNotNull('encrypted_api_key')
            ->where('encrypted_api_key', '!=', '')
            ->get()
            ->keyBy('provider');

        $active = $preferred?->provider ?? $settings->keys()->first();

        $ordered = collect([$active])
            ->filter()
            ->merge($settings->keys())
            ->unique()
            ->values();

        return $ordered
            ->filter(fn ($name) => $settings->has($name))
            ->map(fn ($name) => [
                'provider' => $name,
                'api_key' => (string) $settings[$name]->encrypted_api_key,
                'model' => filled($settings[$name]->model) ? (string) $settings[$name]->model : null,
                'endpoint' => filled($settings[$name]->endpoint) ? (string) $settings[$name]->endpoint : null,
                'config' => array_filter([
                    'temperature' => $settings[$name]->temperature !== null ? (float) $settings[$name]->temperature : null,
                    'max_tokens' => $settings[$name]->max_tokens !== null ? (int) $settings[$name]->max_tokens : null,
                    'timeout_seconds' => $settings[$name]->timeout_seconds !== null ? (int) $settings[$name]->timeout_seconds : null,
                ], fn ($value) => $value !== null),
            ])
            ->all();
    }

    /**
     * Jalankan satu giliran chat. Mengembalikan jawaban final + provider yang dipakai.
     *
     * Alur:
     *   1. Bila provider AI tersedia, coba LLM dulu (tool loop-nya menjawab
     *      dari data DB juga).
     *   2. Bila SEMUA provider AI gagal / belum ada kunci, jawab deterministik
     *      dari database lewat ChatbotFallbackEngine — katalog, harga, stok,
     *      promo, cabang, pengiriman, pembayaran tetap bisa dijawab.
     *   3. Bila pesan bukan pertanyaan katalog dan AI tidak tersedia, beri
     *      pesan "layanan AI tidak tersedia" — bukan "data tidak ditemukan".
     *
     * @return array{text: string, provider: ?string, products: list<array<string, mixed>>, source?: string, intent?: ?string}
     */
    public function reply(ChatbotConversation $conversation, ?Customer $customer, string $userMessage): array
    {
        $setting = ChatbotSetting::query()->where('is_enabled', true)->first();
        $widgetConfig = ChatbotSetting::widgetConfig();

        // === DETERMINISTIC PATH: catalog/factual questions answered from DB first ===
        // The fallback engine detects intent and returns a grounded answer from the
        // database. This is always attempted before any AI provider, so that product
        // names, prices, and stock information always come from the DB even when
        // AI providers are configured and (partially) functional.
        $context = ['last_bot_product_ids' => $this->lastAssistantProductIds($conversation)];
        $fallback = $this->fallback->answer($userMessage, null, $context);

        // If the fallback engine produced a deterministic answer for a catalog intent,
        // return it immediately — regardless of whether AI providers are configured.
        if ($fallback['handled'] === true && ($fallback['intent'] ?? null) !== null) {
            if (blank($conversation->title)) {
                $conversation->update(['title' => Str::limit(trim($userMessage), 80)]);
            }

            return [
                'text' => (string) $fallback['text'],
                'provider' => null,
                'products' => $fallback['products'] ?? [],
                'source' => 'catalog',
                'intent' => $fallback['intent'],
            ];
        }

        // === AI PATH: general chit-chat, rephrasing, recommendations ===
        $chain = $this->providerChain($setting);

        if ($chain === []) {
            // No AI provider configured and message is not a catalog question.
            return [
                'text' => 'Asisten AI Planet Shoes belum diaktifkan oleh admin. Untuk pertanyaan seputar produk, stok, harga, cabang, atau promo, silakan tanyakan langsung.',
                'provider' => null,
                'products' => [],
            ];
        }

        foreach ($chain as $candidate) {
            $provider = $this->providers()[$candidate['provider']] ?? null;
            if (! $provider) {
                continue;
            }

            if ($candidate['endpoint'] !== null && $this->endpointValidator->validate($candidate['endpoint']) !== null) {
                Log::warning('Chatbot endpoint kustom ditolak validator SSRF', [
                    'provider' => $provider->name(),
                ]);

                continue;
            }

            try {
                $productRefs = [];
                $text = $this->runLoop(
                    $provider,
                    $candidate['api_key'],
                    $conversation,
                    $customer,
                    $userMessage,
                    $candidate['model'],
                    $candidate['endpoint'],
                    $widgetConfig['system_prompt'],
                    $candidate['config'] ?? [],
                    $productRefs,
                );

                $updates = ['provider' => $provider->name()];
                if (blank($conversation->title)) {
                    $updates['title'] = Str::limit(trim($userMessage), 80);
                }
                $conversation->update($updates);

                return [
                    'text' => $text,
                    'provider' => $provider->name(),
                    'products' => $this->productCards($productRefs),
                ];
            } catch (\Throwable $exception) {
                // Failover: catat tanpa membocorkan API key.
                Log::warning('Chatbot provider gagal, mencoba failover', [
                    'provider' => $provider->name(),
                    'error' => class_basename($exception),
                ]);
            }
        }

        // Semua provider AI gagal dan pesan bukan pertanyaan katalog →
        // pesan "layanan AI tidak tersedia" yang dapat diatur admin.
        return ['text' => $this->serviceUnavailableMessage($setting), 'provider' => null, 'products' => []];
    }

    /**
     * Product IDs referenced by the most recent assistant reply in this
     * conversation, so follow-up questions ("Berapa harganya?", "Kalau ukuran
     * 42?") can be scoped to the products that were just discussed.
     *
     * @return list<int|string>
     */
    private function lastAssistantProductIds(ChatbotConversation $conversation): array
    {
        $message = $conversation->messages()
            ->where('role', ChatbotMessage::ROLE_ASSISTANT)
            ->latest('id')
            ->first();

        if (! $message) {
            return [];
        }

        $products = $message->metadata['products'] ?? [];

        if (! is_array($products)) {
            return [];
        }

        $ids = [];

        foreach ($products as $product) {
            if (is_array($product) && isset($product['id'])) {
                $ids[] = $product['id'];
            } elseif (is_int($product) || is_string($product)) {
                $ids[] = $product;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Distinct message when every AI provider failed (timeout/401/429). This
     * is NOT the same as "data not found": it tells the customer the AI
     * service is down rather than that the product doesn't exist, which was
     * the source of the misleading "Saat ini informasi tersebut belum
     * tersedia..." replies.
     */
    private function serviceUnavailableMessage(?ChatbotSetting $setting): string
    {
        $configured = trim((string) ($setting?->fallback_message ?? ''));

        if ($configured !== '') {
            return $configured;
        }

        return 'Maaf, asisten AI Planet Shoes sedang tidak dapat dihubungi. Silakan coba beberapa saat lagi, atau tanyakan langsung kebutuhan produk, stok, harga, promo, dan cabang yang ingin Anda ketahui.';
    }

    /**
     * Bangun data kartu produk dari referensi id yang dikembalikan tool.
     *
     * @param  list<int|string>  $productIds
     * @return list<array<string, mixed>>
     */
    private function productCards(array $productIds): array
    {
        $ids = array_values(array_unique($productIds));
        if ($ids === []) {
            return [];
        }

        $products = Product::query()
            ->public()
            ->with(['variants.inventory', 'brand', 'images'])
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        return collect($ids)
            ->map(function ($id) use ($products) {
                $product = $products->get($id);
                if (! $product) {
                    return null;
                }

                $activeVariants = $product->variants->filter(fn ($v) => $v->is_active !== false);
                $prices = $activeVariants->pluck('price')->filter(fn ($price) => $price !== null);
                $stock = $activeVariants->sum(fn ($v) => max(0, (int) ($v->inventory?->quantity_on_hand ?? 0)));

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'brand' => $product->brand?->name,
                    'url' => route('product', $product->slug),
                    'price' => $prices->isNotEmpty() ? Money::rupiahFromAmount($prices->min()) : null,
                    'image' => $product->storefront_thumbnail,
                    'in_stock' => $stock > 0,
                    'stock_label' => $stock > 0 ? 'Tersedia' : 'Stok habis',
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Pesan cadangan yang dapat diatur admin ketika seluruh provider gagal
     * atau layanan AI sedang tidak tersedia.
     */
    private function fallbackMessage(?ChatbotSetting $setting): string
    {
        $configured = $setting?->fallback_message;

        if (blank($configured)) {
            $configured = ChatbotSetting::query()
                ->whereNotNull('fallback_message')
                ->where('fallback_message', '!=', '')
                ->value('fallback_message');
        }

        return filled($configured) ? trim((string) $configured) : self::UNAVAILABLE_ANSWER;
    }

    private function runLoop(
        ChatbotProviderInterface $provider,
        string $apiKey,
        ChatbotConversation $conversation,
        ?Customer $customer,
        string $userMessage,
        ?string $model = null,
        ?string $endpoint = null,
        string $customSystemPrompt = '',
        array $config = [],
        &$productRefs = []
    ): string {
        $registry = $customer
            ? $this->tools->registry($customer)
            : array_diff_key($this->tools->registry($this->syntheticCustomer()), [
                'get_customer_order_status' => true,
            ]);

        $toolDefinitions = array_keys($registry);

        $messages = $this->baseMessages($conversation, $userMessage, $toolDefinitions, $customSystemPrompt);

        // Nudge the model to actually call a tool for catalog/product
        // questions instead of replying "informasi belum tersedia".
        if ($this->looksLikeCatalogQuestion($userMessage)) {
            $messages[] = [
                'role' => 'system',
                'content' => 'Pertanyaan ini tentang produk/katalog. WAJIB panggil tool yang relevan (mis. search_products) dulu dan jawab berdasarkan hasilnya. Jangan menjawab "belum tersedia" tanpa memanggil tool.',
            ];
        }

        for ($i = 0; $i < self::MAX_TOOL_ITERATIONS; $i++) {
            $raw = trim($provider->complete($apiKey, $messages, $toolDefinitions, $model, $endpoint, $config));

            $parsed = $this->parseJson($raw);

            // Model mengembalikan jawaban final.
            if (isset($parsed['answer']) && is_string($parsed['answer'])) {
                return $this->sanitizeAnswer($parsed['answer']);
            }

            // Model memanggil tool.
            if (isset($parsed['tool']) && is_string($parsed['tool'])) {
                $toolName = $parsed['tool'];
                $args = is_array($parsed['args'] ?? null) ? $parsed['args'] : [];

                if (! isset($registry[$toolName])) {
                    // Tool tidak dikenal → tolak, minta model memilih yang ada.
                    $messages[] = ['role' => 'assistant', 'content' => $raw];
                    $messages[] = ['role' => 'user', 'content' => 'Tool "'.$toolName.'" tidak tersedia. Pilih dari: '.implode(', ', $toolDefinitions).'.'];

                    continue;
                }

                $result = $registry[$toolName]($args);

                // Kumpulkan referensi produk dari hasil tool
                if (isset($result['products'])) {
                    foreach ($result['products'] as $p) {
                        if (isset($p['id']) && ! in_array($p['id'], $productRefs)) {
                            $productRefs[] = $p['id'];
                        }
                    }
                }
                if (isset($result['id']) && ! in_array($result['id'], $productRefs)) {
                    $productRefs[] = $result['id'];
                }

                $messages[] = ['role' => 'assistant', 'content' => $raw];
                $messages[] = ['role' => 'user', 'content' => 'HASIL TOOL '.$toolName.': '.json_encode($result, JSON_UNESCAPED_UNICODE)."\nJika data tidak ditemukan, jawab persis: \"".self::NOT_FOUND_ANSWER.'"'];
                $messages[] = ['role' => 'system', 'content' => 'Balas hanya JSON: {"answer": "..."}'];

                continue;
            }

            // Respons tidak bisa diparse: anggap jawaban teks biasa.
            if ($raw !== '') {
                return $this->sanitizeAnswer($raw);
            }
        }

        return self::UNAVAILABLE_ANSWER;
    }

    private function baseMessages(
        ChatbotConversation $conversation,
        string $userMessage,
        array $toolDefinitions,
        string $customSystemPrompt = '',
    ): array {
        $system = $this->systemPrompt($toolDefinitions, $userMessage, $customSystemPrompt);

        $history = $conversation->messages()
            ->latest('id')
            ->limit(ChatbotConversation::MAX_CONTEXT_MESSAGES)
            ->get()
            ->reverse()
            ->map(fn (ChatbotMessage $m) => [
                'role' => $m->role === ChatbotMessage::ROLE_ASSISTANT ? 'assistant' : 'user',
                'content' => $m->content,
            ])
            ->values()
            ->all();

        // The controller saves the current user message BEFORE calling
        // reply(), so the freshly stored row is already the tail of the
        // history. Drop it so the current message is sent exactly once.
        if ($history !== []) {
            $last = $history[array_key_last($history)];
            if (($last['role'] ?? null) === 'user' && trim((string) ($last['content'] ?? '')) === trim($userMessage)) {
                array_pop($history);
            }
        }

        return array_merge(
            [['role' => 'system', 'content' => $system]],
            $history,
            [['role' => 'user', 'content' => $userMessage]],
        );
    }

    private function systemPrompt(array $toolDefinitions, string $userMessage, string $customSystemPrompt = ''): string
    {
        $tools = implode(', ', $toolDefinitions);

        $prompt = <<<PROMPT
Anda adalah asisten pelayanan Planet Shoes Purwokerto & Purbalingga.
Aturan WAJIB:
1. Jawab HANYA berdasarkan data yang diberikan oleh tool (database Planet Shoes) dan pengetahuan resmi toko di bawah.
2. JANGAN PERNAH mengarang nama produk, harga, stok, nomor order, atau data pelanggan.
3. Jika data tidak ditemukan, jawab persis: "Saya belum menemukan produk tersebut di katalog Planet Shoes."
4. Jika informasi di luar katalog/toko, jawab persis: "Maaf, saya hanya dapat membantu mengenai produk, layanan, dan informasi Planet Shoes."
5. Jika informasi tidak tersedia dalam sistem, jawab persis: "Saat ini informasi tersebut belum tersedia dalam sistem Planet Shoes. Silakan hubungi customer service."
6. Jawab dalam Bahasa Indonesia, singkat dan ramah.
7. Satu-satunya format respons: JSON. Untuk memakai tool: {"tool": "<nama>", "args": {...}}. Untuk menjawab: {"answer": "..."}.
Tool yang tersedia: {$tools}.
PROMPT;

        $knowledgeBlock = $this->buildKnowledgeBlock($userMessage);
        if ($knowledgeBlock !== '') {
            $prompt .= "\n\nPENGETAHUAN TAMBAHAN TOKO (KNOWLEDGE MANAGEMENT):\n".$knowledgeBlock;
        }

        if (trim($customSystemPrompt) !== '') {
            $prompt .= "\n\nINSTRUKSI TAMBAHAN ADMIN:\n".trim($customSystemPrompt);
        }

        return $prompt;
    }

    private function buildKnowledgeBlock(string $userMessage): string
    {
        try {
            if (! Schema::hasTable('chatbot_knowledge_entries')) {
                return '';
            }

            $entries = ChatbotKnowledgeEntry::query()
                ->active()
                ->orderByDesc('priority')
                ->latest()
                ->get();
        } catch (\Throwable) {
            return '';
        }

        if ($entries->isEmpty()) {
            return '';
        }

        $tokens = collect(preg_split('/[^\p{L}\p{N}]+/u', Str::lower($userMessage)) ?: [])
            ->filter(fn (string $word) => mb_strlen($word) >= 3)
            ->unique()
            ->values();

        $ranked = $entries->map(function (ChatbotKnowledgeEntry $entry) use ($tokens): array {
            $haystack = Str::lower(implode(' ', [$entry->title, $entry->keywords, $entry->category, $entry->content]));
            $score = 0;

            foreach ($tokens as $token) {
                if (str_contains($haystack, $token)) {
                    $score += 2;
                    if (str_contains(Str::lower((string) $entry->keywords), $token) || str_contains(Str::lower($entry->title), $token)) {
                        $score += 3;
                    }
                }
            }

            return ['entry' => $entry, 'score' => $score];
        })->sortByDesc(fn (array $item) => [$item['score'], $item['entry']->priority, $item['entry']->id])
            ->take(8)
            ->pluck('entry');

        return $ranked->map(function (ChatbotKnowledgeEntry $entry): string {
            return sprintf('- [%s] %s: %s', $entry->categoryLabel(), $entry->title, trim($entry->content));
        })->implode("\n");
    }

    /** @return array<string, mixed> */
    private function parseJson(string $raw): array
    {
        $candidate = trim($raw);

        // Buang code fence markdown bila ada.
        if (preg_match('/```(?:json)?\s*(.*?)\s*```/s', $candidate, $m)) {
            $candidate = trim($m[1]);
        }

        // Ambil objek JSON pertama.
        if (! str_starts_with($candidate, '{')) {
            $start = strpos($candidate, '{');
            $end = strrpos($candidate, '}');
            if ($start !== false && $end !== false && $end > $start) {
                $candidate = substr($candidate, $start, $end - $start + 1);
            }
        }

        $decoded = json_decode($candidate, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function sanitizeAnswer(string $answer): string
    {
        $answer = trim($answer);

        return $answer !== '' ? $answer : self::UNAVAILABLE_ANSWER;
    }

    /**
     * Heuristic: does the user message ask about products/catalog/stock?
     * Used only to nudge the model to call a tool first — never a hard
     * gate; the model can still answer directly for chit-chat.
     */
    private function looksLikeCatalogQuestion(string $message): bool
    {
        $text = Str::lower($message);

        foreach ([
            'sepatu', 'produk', 'katalog', 'stok', 'harga', 'ukuran', 'rekomendasi',
            'tersedia', 'ready', 'ada yang', 'brand', 'merek', 'model', 'warna',
            'sandal', 'kaos', 'jersey', 'aksesoris', 'promo', 'diskon', 'voucher',
            'basket', 'running', 'futsal', 'badminton', 'training', 'sneakers',
            'sneaker', 'shoes', 'list', 'daftar', 'termurah', 'terbaik', 'populer',
        ] as $keyword) {
            if (str_contains($text, $keyword)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Customer kosong untuk sesi tamu (hanya tool non-order yang terpakai).
     * Tidak pernah dipakai untuk membaca order siapa pun.
     */
    private function syntheticCustomer(): Customer
    {
        return new Customer(['name' => 'Tamu']);
    }
}
