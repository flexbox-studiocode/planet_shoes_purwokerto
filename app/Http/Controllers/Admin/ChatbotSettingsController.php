<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatbotConversation;
use App\Models\ChatbotKnowledgeEntry;
use App\Models\ChatbotMessage;
use App\Models\ChatbotSetting;
use App\Services\Chatbot\ChatbotEndpointValidator;
use App\Services\Chatbot\ChatbotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ChatbotSettingsController extends Controller
{
    public const LAUNCHER_CACHE_KEY = 'storefront.chatbot_launcher';

    public function index(ChatbotService $chatbot): View
    {
        $settings = ChatbotSetting::query()->with('updatedBy')->get()->keyBy('provider');
        $widgetConfig = ChatbotSetting::widgetConfig();

        $activeKnowledge = Schema::hasTable('chatbot_knowledge_entries')
            ? ChatbotKnowledgeEntry::query()->active()->count()
            : 0;

        $totalConversations = Schema::hasTable('chatbot_conversations')
            ? ChatbotConversation::query()->count()
            : 0;

        $messagesToday = Schema::hasTable('chatbot_messages')
            ? ChatbotMessage::query()->where('created_at', '>=', now()->startOfDay())->count()
            : 0;

        return view('admin.ai.settings', [
            'settings' => $settings,
            'providers' => array_keys($chatbot->providers()),
            'widgetConfig' => $widgetConfig,
            'stats' => [
                'activeKnowledge' => $activeKnowledge,
                'totalConversations' => $totalConversations,
                'messagesToday' => $messagesToday,
            ],
            'isSettingsTab' => request()->routeIs('admin.settings.chatbot'),
        ]);
    }

    public function update(Request $request, ChatbotEndpointValidator $validator, ChatbotService $chatbot): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'in:'.implode(',', ChatbotSetting::PROVIDERS)],
            'api_key' => ['nullable', 'string', 'max:500'],
            'model' => ['nullable', 'string', 'max:120'],
            'endpoint' => ['nullable', 'string', 'max:300'],
            'display_name' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:300'],
            'is_enabled' => ['nullable', 'boolean'],
            'verify_on_save' => ['nullable', 'boolean'],
            'temperature' => ['nullable', 'numeric', 'between:0,2'],
            'max_tokens' => ['nullable', 'integer', 'min:1', 'max:8192'],
            'timeout_seconds' => ['nullable', 'integer', 'min:5', 'max:120'],
            'fallback_message' => ['nullable', 'string', 'max:500'],
        ]);

        $endpoint = isset($data['endpoint']) ? trim($data['endpoint']) : '';
        if ($endpoint !== '') {
            $endpointError = $validator->validate($endpoint);
            if ($endpointError !== null) {
                return back()->withInput($request->except('api_key'))->withErrors(['endpoint' => $endpointError]);
            }
        }

        $setting = ChatbotSetting::query()->firstOrNew(['provider' => $data['provider']]);
        $model = isset($data['model']) ? trim($data['model']) : '';
        $newEndpoint = $endpoint !== '' ? $endpoint : null;
        $newModel = $model !== '' ? $model : null;

        $connectionChanged = ($newModel !== $setting->model) || ($newEndpoint !== $setting->endpoint);

        // Kunci baru hanya ditulis bila diisi; kunci kosong tidak menghapus.
        if (filled($data['api_key'] ?? null)) {
            $setting->encrypted_api_key = trim($data['api_key']);
            $connectionChanged = true;
        }

        $setting->model = $newModel;
        $setting->endpoint = $newEndpoint;

        if (array_key_exists('display_name', $data) && $data['display_name'] !== null) {
            $setting->display_name = trim($data['display_name']) ?: null;
        }

        if (array_key_exists('description', $data) && $data['description'] !== null) {
            $setting->description = trim($data['description']) ?: null;
        }

        $setting->is_enabled = (bool) ($data['is_enabled'] ?? false);
        if ($connectionChanged) {
            $setting->is_verified = false;
            $setting->last_check_error = null;
        }

        if (array_key_exists('temperature', $data) && $data['temperature'] !== null) {
            $setting->temperature = (float) $data['temperature'];
        }
        if (array_key_exists('max_tokens', $data) && $data['max_tokens'] !== null) {
            $setting->max_tokens = (int) $data['max_tokens'];
        }
        if (array_key_exists('timeout_seconds', $data) && $data['timeout_seconds'] !== null) {
            $setting->timeout_seconds = (int) $data['timeout_seconds'];
        }
        if (array_key_exists('fallback_message', $data) && $data['fallback_message'] !== null) {
            $setting->fallback_message = trim($data['fallback_message']) ?: null;
        }

        $setting->updated_by = $request->user()?->id;
        $setting->save();

        $this->forgetLauncherCache();

        if (! empty($data['verify_on_save']) && $setting->hasApiKey()) {
            $ok = $this->runVerification($setting, $chatbot);
            if (! $ok) {
                return back()->withErrors(['api_key' => 'Konfigurasi disimpan, tetapi verifikasi koneksi gagal untuk '.ChatbotSetting::providerLabel($setting->provider).'.']);
            }

            return back()->with('success', 'Pengaturan '.ChatbotSetting::providerLabel($setting->provider).' disimpan dan terverifikasi.');
        }

        return back()->with('success', 'Pengaturan chatbot disimpan.');
    }

    public function updateWidget(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:100'],
            'welcome_message' => ['required', 'string', 'max:1000'],
            'system_prompt' => ['nullable', 'string', 'max:2000'],
            'popup_enabled' => ['nullable', 'boolean'],
            'popup_label' => ['required', 'string', 'max:100'],
            'popup_greeting' => ['nullable', 'string', 'max:200'],
            'quick_prompts_text' => ['nullable', 'string', 'max:1200'],
        ]);

        $quickPrompts = collect(preg_split('/\r\n|\r|\n/', (string) ($data['quick_prompts_text'] ?? '')) ?: [])
            ->map(fn (string $line) => trim($line))
            ->filter()
            ->values()
            ->take(6)
            ->all();

        $target = ChatbotSetting::query()->where('is_enabled', true)->orderBy('id')->first()
            ?? ChatbotSetting::query()->orderBy('id')->first()
            ?? new ChatbotSetting(['provider' => 'gemini', 'is_enabled' => false]);

        $target->fill([
            'display_name' => trim($data['display_name']),
            'welcome_message' => trim($data['welcome_message']),
            'system_prompt' => trim((string) ($data['system_prompt'] ?? '')) ?: null,
            'popup_enabled' => (bool) ($data['popup_enabled'] ?? false),
            'popup_label' => trim($data['popup_label']),
            'popup_greeting' => trim((string) ($data['popup_greeting'] ?? '')),
            'quick_prompts' => $quickPrompts,
            'updated_by' => $request->user()?->id,
        ]);
        $target->save();

        // Keep shared launcher/persona fields consistent across rows that store them.
        ChatbotSetting::query()->whereKeyNot($target->id)->update([
            'display_name' => $target->display_name,
            'welcome_message' => $target->welcome_message,
            'system_prompt' => $target->system_prompt,
            'popup_enabled' => $target->popup_enabled,
            'popup_label' => $target->popup_label,
            'popup_greeting' => $target->popup_greeting,
            'quick_prompts' => $target->quick_prompts === [] ? null : json_encode($target->quick_prompts, JSON_UNESCAPED_UNICODE),
        ]);

        $this->forgetLauncherCache();

        return back()->with('success', 'Pengaturan pop-up chatbot dan persona AI berhasil disimpan.');
    }

    public function toggle(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'in:'.implode(',', ChatbotSetting::PROVIDERS)],
        ]);

        $setting = ChatbotSetting::query()->firstOrNew(['provider' => $data['provider']]);

        if (! $setting->is_enabled && ! $setting->hasApiKey()) {
            return back()->withErrors(['api_key' => 'Konfigurasikan API key terlebih dahulu sebelum mengaktifkan layanan AI.']);
        }

        $setting->is_enabled = ! $setting->is_enabled;
        $setting->updated_by = $request->user()?->id;
        $setting->save();

        $this->forgetLauncherCache();

        return back()->with('success', ChatbotSetting::providerLabel($setting->provider).' berhasil '.($setting->is_enabled ? 'diaktifkan.' : 'dinonaktifkan.'));
    }

    public function testConnection(Request $request, ChatbotService $chatbot): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'in:'.implode(',', ChatbotSetting::PROVIDERS)],
        ]);

        $setting = ChatbotSetting::query()->where('provider', $data['provider'])->first();

        if (! $setting || blank($setting->encrypted_api_key)) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Simpan kunci API terlebih dahulu.', 'checked_at' => null], 422);
            }

            return back()->withErrors(['api_key' => 'Simpan kunci API terlebih dahulu.']);
        }

        $ok = $this->runVerification($setting, $chatbot);
        $checkedAt = $setting->fresh()?->last_checked_at?->toIso8601String();

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => $ok,
                'message' => $ok
                    ? 'Koneksi '.ChatbotSetting::providerLabel($data['provider']).' berhasil.'
                    : 'Koneksi gagal. Periksa kunci API, model, dan endpoint.',
                'checked_at' => $checkedAt,
            ], $ok ? 200 : 422);
        }

        if (! $ok) {
            return back()->withErrors(['api_key' => 'Koneksi gagal. Periksa kunci API provider '.$data['provider'].'.']);
        }

        return back()->with('success', 'Koneksi '.$data['provider'].' berhasil.');
    }

    /**
     * Ambil daftar model dari endpoint resmi provider memakai kunci yang sudah
     * tersimpan di server. API key tidak pernah dikirim ke browser.
     */
    public function models(Request $request, ChatbotService $chatbot): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'in:'.implode(',', ChatbotSetting::PROVIDERS)],
            'endpoint' => ['nullable', 'string', 'max:300'],
        ]);

        $setting = ChatbotSetting::query()->where('provider', $data['provider'])->first();

        if (! $setting || blank($setting->encrypted_api_key)) {
            return response()->json(['models' => [], 'message' => 'Simpan kunci API terlebih dahulu untuk memuat daftar model.'], 422);
        }

        $provider = $chatbot->providers()[$data['provider']] ?? null;
        if (! $provider) {
            return response()->json(['models' => [], 'message' => 'Provider tidak dikenal.'], 422);
        }

        $endpoint = filled($data['endpoint'] ?? null)
            ? (string) $data['endpoint']
            : (filled($setting->endpoint) ? (string) $setting->endpoint : null);

        if ($endpoint !== null) {
            $error = app(ChatbotEndpointValidator::class)->validate($endpoint);
            if ($error !== null) {
                return response()->json(['models' => [], 'message' => $error], 422);
            }
        }

        try {
            $models = $provider->listModels((string) $setting->encrypted_api_key, $endpoint);

            return response()->json(['models' => $models]);
        } catch (\Throwable $exception) {
            return response()->json([
                'models' => [],
                'message' => $exception instanceof \RuntimeException ? $exception->getMessage() : 'Gagal memuat daftar model dari provider.',
            ], 422);
        }
    }

    public function destroyKey(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'in:'.implode(',', ChatbotSetting::PROVIDERS)],
        ]);

        $setting = ChatbotSetting::query()->where('provider', $data['provider'])->first();
        $setting?->update([
            'encrypted_api_key' => null,
            'is_enabled' => false,
            'is_verified' => false,
            'last_check_error' => null,
            'updated_by' => $request->user()?->id,
        ]);

        $this->forgetLauncherCache();

        return back()->with('success', 'Kunci API '.$data['provider'].' dihapus.');
    }

    private function runVerification(ChatbotSetting $setting, ChatbotService $chatbot): bool
    {
        $provider = $chatbot->providers()[$setting->provider] ?? null;

        if (! $provider) {
            return false;
        }

        $ok = $provider->testConnection(
            (string) $setting->encrypted_api_key,
            filled($setting->model) ? (string) $setting->model : null,
            filled($setting->endpoint) ? (string) $setting->endpoint : null,
        );

        $setting->update([
            'is_verified' => $ok,
            'last_checked_at' => now(),
            'last_check_error' => $ok ? null : 'Verifikasi koneksi gagal. Periksa API key, model, dan endpoint.',
        ]);

        $this->forgetLauncherCache();

        return $ok;
    }

    public function simpanAktifkan(Request $request, ChatbotService $chatbot): RedirectResponse
    {
        $settings = ChatbotSetting::query()
            ->whereNotNull('encrypted_api_key')
            ->where('encrypted_api_key', '!=', '')
            ->get()
            ->keyBy('provider');

        $first = null;
        foreach ($settings as $setting) {
            if ($setting->is_enabled && $setting->hasApiKey()) {
                $first = $setting;
                break;
            }
        }

        if (! $first) {
            return back()->withErrors(['api_key' => 'Tidak ada provider AI yang dikonfigurasi dengan kunci API.']);
        }

        $ok = $this->runVerification($first, $chatbot);

        if (! $ok) {
            return back()->withErrors(['api_key' => 'Koneksi provider '.$first->provider.' gagal. Periksa kunci API, model, dan endpoint.']);
        }

        $first->is_enabled = true;
        $first->is_verified = true;
        $first->last_checked_at = now();
        $first->last_check_error = null;
        $first->updated_by = $request->user()?->id;
        $first->save();

        $this->forgetLauncherCache();

        return back()->with('success', 'Provider '.$first->provider.' berhasil diaktifkan dan disimpan.');
    }

    private function forgetLauncherCache(): void
    {
        Cache::forget(self::LAUNCHER_CACHE_KEY);
    }
}
