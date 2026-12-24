<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Singleton configuration for the AI chatbot (one row per provider).
 * The encrypted_api_key column holds the key encrypted at rest; it is never
 * exposed to the browser (masked in admin UI, absent from JSON responses).
 */
class ChatbotSetting extends Model
{
    public const PROVIDERS = ['gemini', 'openai', 'claude', 'deepseek', 'openai_compatible'];

    protected $fillable = [
        'provider',
        'display_name',
        'description',
        'model',
        'endpoint',
        'temperature',
        'max_tokens',
        'timeout_seconds',
        'fallback_message',
        'encrypted_api_key',
        'is_enabled',
        'is_verified',
        'last_checked_at',
        'last_check_error',
        'system_prompt',
        'welcome_message',
        'popup_enabled',
        'popup_label',
        'popup_greeting',
        'quick_prompts',
        'updated_by',
    ];

    protected $hidden = ['encrypted_api_key'];

    protected function casts(): array
    {
        return [
            'encrypted_api_key' => 'encrypted',
            'is_enabled' => 'boolean',
            'is_verified' => 'boolean',
            'popup_enabled' => 'boolean',
            'quick_prompts' => 'array',
            'last_checked_at' => 'datetime',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function hasApiKey(): bool
    {
        return filled($this->encrypted_api_key);
    }

    public static function defaultModel(string $provider): string
    {
        $configured = (string) config("chatbot.providers.{$provider}.default_model", '');

        if ($configured !== '') {
            return $configured;
        }

        $fallback = (array) config("chatbot.providers.{$provider}.fallback_models", []);

        return (string) ($fallback[0] ?? 'gpt-4o-mini');
    }

    /**
     * Base endpoint for a provider — no `/models`, no `/chat/completions`
     * suffix. Discovery and chat paths are appended separately by the adapter
     * so the three URLs can never be confused with one another.
     */
    public static function defaultEndpoint(string $provider): string
    {
        $endpoint = (string) config("chatbot.providers.{$provider}.base_endpoint", '');

        return $endpoint !== '' ? $endpoint : (string) config('chatbot.providers.openai.base_endpoint', 'https://api.openai.com/v1');
    }

    /** Full model-discovery URL for the provider (GET). */
    public static function discoveryEndpoint(string $provider, ?string $endpoint = null): string
    {
        $base = rtrim(self::resolveBaseEndpoint($provider, $endpoint), '/');
        $path = (string) config("chatbot.providers.{$provider}.models_path", '/models');

        return $base.'/'.ltrim($path, '/');
    }

    /**
     * Resolve a stored/custom endpoint back to a base URL, stripping known
     * operation suffixes so a saved discovery or chat URL can never be used
     * as a base endpoint (or vice versa).
     */
    public static function resolveBaseEndpoint(string $provider, ?string $endpoint = null): string
    {
        $url = rtrim(filled($endpoint) ? trim((string) $endpoint) : self::defaultEndpoint($provider), '/');

        $suffixes = array_filter([
            '/chat/completions',
            '/messages',
            ':generateContent',
            (string) config("chatbot.providers.{$provider}.models_path", '/models'),
        ]);

        foreach ($suffixes as $suffix) {
            if ($suffix !== '' && str_ends_with($url, $suffix)) {
                $url = substr($url, 0, -strlen($suffix));
                break;
            }
        }

        // Gemini style `/models/{model}:generateContent` — strip the model path too.
        if ($provider === 'gemini' && preg_match('#/models/[^/]+$#', $url) === 1) {
            $url = (string) preg_replace('#/models/[^/]+$#', '', $url);
        }

        return rtrim($url, '/');
    }

    /**
     * Whether the stored endpoint differs from the provider default (i.e. the
     * admin deliberately configured a custom endpoint). Custom endpoints must
     * never be silently overwritten when the provider changes.
     */
    public static function isCustomEndpoint(string $provider, ?string $endpoint): bool
    {
        if (blank($endpoint)) {
            return false;
        }

        return rtrim((string) $endpoint, '/') !== rtrim(self::defaultEndpoint($provider), '/');
    }

    /**
     * Models a provider may be configured with. Used as a validated fallback
     * when the provider's live discovery API is unavailable.
     *
     * @return list<string>
     */
    public static function fallbackModels(string $provider): array
    {
        return array_values((array) config("chatbot.providers.{$provider}.fallback_models", []));
    }

    /**
     * True when the model id is plausible for chat/text generation on this
     * provider. Rejects embedding/image/audio models and, on the provider's
     * default endpoint, enforces the provider's chat-model allowlist.
     */
    public static function isChatCompatibleModel(string $provider, string $model, ?string $endpoint = null): bool
    {
        $model = trim($model);
        if ($model === '') {
            return false;
        }

        foreach ((array) config("chatbot.providers.{$provider}.blocked_model_patterns", []) as $pattern) {
            if (preg_match($pattern, $model) === 1) {
                return false;
            }
        }

        $allowlist = (array) config("chatbot.providers.{$provider}.chat_model_allowlist", []);
        $useAllowlist = $allowlist !== [] && ! self::isCustomEndpoint($provider, $endpoint)
            && (bool) config('chatbot.model_filtering.allowlist_when_default_endpoint', true);

        if ($useAllowlist) {
            foreach ($allowlist as $pattern) {
                if (preg_match($pattern, $model) === 1) {
                    return true;
                }
            }

            return false;
        }

        return true;
    }

    public static function providerLabel(string $provider): string
    {
        return match ($provider) {
            'gemini' => 'Google Gemini',
            'openai' => 'OpenAI',
            'claude' => 'Anthropic Claude',
            'deepseek' => 'DeepSeek',
            'openai_compatible' => 'OpenAI Compatible',
            default => ucfirst($provider),
        };
    }

    public static function providerDescription(string $provider): string
    {
        return match ($provider) {
            'gemini' => 'Asisten AI Google Gemini untuk menjawab pertanyaan produk, ukuran, cabang, dan pesanan Planet Shoes.',
            'openai' => 'Integrasi resmi OpenAI GPT untuk percakapan belanja cepat dengan tool katalog terstruktur.',
            'claude' => 'Model Anthropic Claude yang natural dan akurat untuk rekomendasi produk serta panduan pelanggan.',
            'deepseek' => 'Model DeepSeek hemat biaya sebagai layanan utama atau cadangan failover otomatis.',
            'openai_compatible' => 'Endpoint OpenAI-compatible kustom (OpenRouter, Groq, Together, dll.) dengan validasi HTTPS aman.',
            default => 'Layanan provider AI untuk Planet Shoes.',
        };
    }

    public function statusLabel(): string
    {
        if (! $this->hasApiKey()) {
            return 'Belum dikonfigurasi';
        }

        if (! $this->is_enabled) {
            return 'Nonaktif';
        }

        return $this->is_verified ? 'Aktif · terverifikasi' : 'Aktif · belum terverifikasi';
    }

    public function statusTone(): string
    {
        if (! $this->hasApiKey() || ! $this->is_enabled) {
            return 'muted';
        }

        return $this->is_verified ? 'green' : 'yellow';
    }

    /** @return list<string> */
    public static function defaultQuickPrompts(): array
    {
        return [
            'Cari produk',
            'Cek stok',
            'Rekomendasi sepatu',
            'Informasi ukuran',
            'Pengiriman',
            'Status pesanan',
        ];
    }

    /**
     * Resolve shared assistant persona & floating launcher configuration.
     * Prefers an active row with widget customization, then any row with
     * widget customization, then sensible Planet Shoes defaults.
     *
     * @return array{
     *     display_name: string,
     *     welcome_message: string,
     *     system_prompt: string,
     *     popup_enabled: bool,
     *     popup_label: string,
     *     popup_greeting: string,
     *     quick_prompts: list<string>,
     *     active_provider: ?string,
     *     active_model: ?string,
     *     is_active: bool
     * }
     */
    public static function widgetConfig(): array
    {
        $rows = static::query()->orderByDesc('is_enabled')->orderBy('id')->get();
        $active = $rows->first(fn (self $row) => $row->is_enabled && $row->hasApiKey());
        $source = $rows->first(fn (self $row) => filled($row->welcome_message) || filled($row->popup_label) || filled($row->system_prompt) || filled($row->popup_greeting) || $row->quick_prompts !== null)
            ?? $active
            ?? $rows->first();

        $quickPrompts = collect($source?->quick_prompts ?? [])
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->values()
            ->take(6)
            ->all();

        if ($quickPrompts === []) {
            $quickPrompts = self::defaultQuickPrompts();
        }

        return [
            'display_name' => filled($source?->display_name) ? (string) $source->display_name : 'Planet AI',
            'welcome_message' => filled($source?->welcome_message)
                ? (string) $source->welcome_message
                : "Halo! Selamat datang di Planet Shoes.\n\nAda yang bisa saya bantu? Saya siap membantu mencari produk, mengecek ukuran dan stok, serta memberikan informasi layanan Planet Shoes.",
            'system_prompt' => (string) ($source?->system_prompt ?? ''),
            'popup_enabled' => $source !== null ? (bool) $source->popup_enabled : true,
            'popup_label' => filled($source?->popup_label) ? (string) $source->popup_label : 'Butuh bantuan?',
            'popup_greeting' => $source !== null && $source->popup_greeting !== null
                ? (string) $source->popup_greeting
                : 'Butuh bantuan? Tanya Planet AI!',
            'quick_prompts' => $quickPrompts,
            'active_provider' => $active?->provider,
            'active_model' => $active ? ($active->model ?: self::defaultModel($active->provider)) : null,
            'is_active' => $active !== null,
        ];
    }
}
