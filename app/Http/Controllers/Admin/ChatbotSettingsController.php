<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatbotSetting;
use App\Services\Chatbot\ChatbotEndpointValidator;
use App\Services\Chatbot\ChatbotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ChatbotSettingsController extends Controller
{
    public const LAUNCHER_CACHE_KEY = 'storefront.chatbot_launcher';

    public function index(ChatbotService $chatbot): View
    {
        $settings = ChatbotSetting::query()->with('updatedBy')->get()->keyBy('provider');
        $widgetConfig = ChatbotSetting::widgetConfig();

        // Form terpadu: hanya 4 provider bernama, seperti permintaan desain.
        $dropdownProviders = ['openai', 'gemini', 'claude', 'deepseek'];
        $activeSetting = $settings->first(fn (ChatbotSetting $row) => $row->is_enabled && $row->hasApiKey());
        $activeProvider = $activeSetting?->provider ?? 'openai';
        $selected = $settings[$activeProvider] ?? null;

        $providerMeta = collect($dropdownProviders)->mapWithKeys(function (string $provider) use ($settings): array {
            $row = $settings->get($provider);
            $storedBase = filled($row?->endpoint)
                ? ChatbotSetting::resolveBaseEndpoint($provider, (string) $row->endpoint)
                : null;

            return [$provider => [
                'label' => ChatbotSetting::providerLabel($provider),
                'defaultEndpoint' => ChatbotSetting::defaultEndpoint($provider),
                // Stored custom endpoint is preserved; otherwise the provider default.
                'endpoint' => $storedBase ?? ChatbotSetting::defaultEndpoint($provider),
                'isCustomEndpoint' => ChatbotSetting::isCustomEndpoint($provider, $storedBase),
                'model' => filled($row?->model) ? (string) $row->model : ChatbotSetting::defaultModel($provider),
                'hasKey' => (bool) $row?->hasApiKey(),
                'fallbackModels' => ChatbotSetting::fallbackModels($provider),
            ]];
        })->all();

        $selectedEndpoint = $selected?->endpoint
            ? ChatbotSetting::resolveBaseEndpoint($activeProvider, (string) $selected->endpoint)
            : ChatbotSetting::defaultEndpoint($activeProvider);

        return view('admin.ai.settings', [
            'settings' => $settings,
            'providers' => array_keys($chatbot->providers()),
            'dropdownProviders' => $dropdownProviders,
            'providerMeta' => $providerMeta,
            'activeSetting' => $activeSetting,
            'activeProvider' => $activeProvider,
            'selected' => $selected,
            'selectedHasKey' => (bool) $selected?->hasApiKey(),
            'selectedModel' => $selected?->model ?: ChatbotSetting::defaultModel($activeProvider),
            'selectedEndpoint' => $selectedEndpoint,
            'selectedDefaultEndpoint' => ChatbotSetting::defaultEndpoint($activeProvider),
            'advanced' => [
                'temperature' => old('temperature', $selected?->temperature ?? ''),
                'max_tokens' => old('max_tokens', $selected?->max_tokens ?? ''),
                'timeout_seconds' => old('timeout_seconds', $selected?->timeout_seconds ?? ''),
                'fallback_message' => old('fallback_message', $selected?->fallback_message ?? ''),
            ],
            'widgetConfig' => $widgetConfig,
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

        // Model must be a chat/text model — embedding/image models rejected
        // before persisting, using the centralized config-driven filter.
        if ($newModel !== null && ! ChatbotSetting::isChatCompatibleModel($setting->provider, $newModel, $newEndpoint)) {
            return back()->withInput($request->except('api_key'))
                ->withErrors(['model' => 'Model "'.$newModel.'" tidak kompatibel untuk generasi teks pada '.ChatbotSetting::providerLabel($setting->provider).'.']);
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
            // Kandidat konfigurasi belum tersimpan: diuji langsung tanpa menulis DB.
            'api_key' => ['nullable', 'string', 'max:500'],
            'model' => ['nullable', 'string', 'max:120'],
            'endpoint' => ['nullable', 'string', 'max:300'],
        ]);

        $setting = ChatbotSetting::query()->where('provider', $data['provider'])->first();
        $candidateKey = trim((string) ($data['api_key'] ?? ''));
        $candidateModel = trim((string) ($data['model'] ?? ''));
        $candidateEndpoint = trim((string) ($data['endpoint'] ?? ''));
        $hasCandidate = $candidateKey !== '' || $candidateModel !== '' || $candidateEndpoint !== '';

        if ($candidateKey === '' && (! $setting || blank($setting->encrypted_api_key))) {
            $message = 'Simpan kunci API terlebih dahulu.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $message, 'checked_at' => null], 422);
            }

            return back()->withErrors(['api_key' => $message]);
        }

        if ($candidateEndpoint !== '') {
            $endpointError = app(ChatbotEndpointValidator::class)->validate($candidateEndpoint);
            if ($endpointError !== null) {
                if ($request->expectsJson()) {
                    return response()->json(['ok' => false, 'message' => $endpointError, 'checked_at' => null], 422);
                }

                return back()->withErrors(['endpoint' => $endpointError]);
            }
        }

        $provider = $chatbot->providers()[$data['provider']] ?? null;
        if (! $provider) {
            $message = 'Provider tidak dikenal.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $message, 'checked_at' => null], 422);
            }

            return back()->withErrors(['provider' => $message]);
        }

        $apiKey = $candidateKey !== '' ? $candidateKey : (string) $setting->encrypted_api_key;
        $model = $candidateModel !== '' ? $candidateModel : (filled($setting?->model) ? (string) $setting->model : null);
        $endpoint = $candidateEndpoint !== '' ? $candidateEndpoint : (filled($setting?->endpoint) ? (string) $setting->endpoint : null);

        $ok = $provider->testConnection($apiKey, $model ?: null, $endpoint);

        // Uji dengan konfigurasi tersimpan boleh mencatat hasil verifikasi;
        // uji kandidat belum tersimpan tidak menyentuh DB sama sekali.
        if (! $hasCandidate && $setting) {
            $setting->update([
                'is_verified' => $ok,
                'last_checked_at' => now(),
                'last_check_error' => $ok ? null : 'Verifikasi koneksi gagal. Periksa API key, model, dan endpoint.',
            ]);
            $this->forgetLauncherCache();
        }
        $checkedAt = $setting?->fresh()?->last_checked_at?->toIso8601String();

        $message = $ok
            ? 'Koneksi '.ChatbotSetting::providerLabel($data['provider']).' berhasil ('.($model ?: 'default model').').'
            : 'Koneksi gagal. Periksa kunci API, model, dan endpoint.';

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => $ok,
                'message' => $message,
                'model_tested' => $model ?: ChatbotSetting::defaultModel($data['provider']),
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
            'api_key' => ['nullable', 'string', 'max:500'],
            'endpoint' => ['nullable', 'string', 'max:300'],
        ]);

        $setting = ChatbotSetting::query()->where('provider', $data['provider'])->first();
        $candidateKey = trim((string) ($data['api_key'] ?? ''));
        $candidateEndpoint = filled($data['endpoint'] ?? null) ? (string) $data['endpoint'] : null;
        $hasCandidate = $candidateKey !== '' || $candidateEndpoint !== null;

        if ($candidateKey === '' && (! $setting || blank($setting->encrypted_api_key))) {
            return response()->json(['models' => [], 'message' => 'Simpan kunci API terlebih dahulu untuk memuat daftar model.'], 422);
        }

        if ($candidateEndpoint !== null) {
            $endpointError = app(ChatbotEndpointValidator::class)->validate($candidateEndpoint);
            if ($endpointError !== null) {
                return response()->json(['models' => [], 'message' => $endpointError], 422);
            }
        }

        $provider = $chatbot->providers()[$data['provider']] ?? null;
        if (! $provider) {
            return response()->json(['models' => [], 'message' => 'Provider tidak dikenal.'], 422);
        }

        $apiKey = $candidateKey !== '' ? $candidateKey : (string) $setting?->encrypted_api_key;
        $endpoint = $candidateEndpoint !== null ? $candidateEndpoint : (filled($setting?->endpoint) ? (string) $setting->endpoint : null);

        // Filter non-chat models: embedding/image/audio are never valid for the
        // chatbot loop. On the provider's default endpoint, an allowlist also
        // restricts to known chat-generation model families.
        try {
            $rawModels = $provider->listModels($apiKey, $endpoint);
            $models = array_values(array_filter(
                $rawModels,
                fn (string $id) => ChatbotSetting::isChatCompatibleModel($data['provider'], $id, $endpoint),
            ));

            if ($models === []) {
                return response()->json([
                    'models' => [],
                    'message' => 'Tidak ada model chat yang kompatibel dari provider.',
                ], 422);
            }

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

    /**
     * Simpan konfigurasi kandidat dari form terpadu lalu aktifkan hanya bila
     * verifikasi koneksi berhasil. Bila gagal, provider aktif lama tidak
     * disentuh sama sekali.
     */
    public function simpanAktifkan(Request $request, ChatbotService $chatbot): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'in:'.implode(',', ChatbotSetting::PROVIDERS)],
            'api_key' => ['nullable', 'string', 'max:500'],
            'model' => ['required', 'string', 'max:120'],
            'endpoint' => ['nullable', 'string', 'max:300'],
            'temperature' => ['nullable', 'numeric', 'between:0,2'],
            'max_tokens' => ['nullable', 'integer', 'min:1', 'max:8192'],
            'timeout_seconds' => ['nullable', 'integer', 'min:5', 'max:120'],
            'fallback_message' => ['nullable', 'string', 'max:500'],
        ]);

        $providerName = $data['provider'];
        $provider = $chatbot->providers()[$providerName] ?? null;

        if (! $provider) {
            return $this->saveResponse($request, false, 'Provider tidak dikenal.', 422);
        }

        $existing = ChatbotSetting::query()->where('provider', $providerName)->first();
        $candidateKey = trim((string) ($data['api_key'] ?? ''));
        $apiKey = $candidateKey !== '' ? $candidateKey : (string) $existing?->encrypted_api_key;

        if ($apiKey === '') {
            return $this->saveResponse($request, false, 'API key wajib diisi untuk provider yang belum pernah dikonfigurasi.', 422);
        }

        $candidateEndpoint = trim((string) ($data['endpoint'] ?? ''));
        if ($candidateEndpoint !== '') {
            $endpointError = app(ChatbotEndpointValidator::class)->validate($candidateEndpoint);
            if ($endpointError !== null) {
                return $this->saveResponse($request, false, $endpointError, 422);
            }
        }

        // Endpoint is normalised to a base URL: a discovery or chat URL that
        // was pasted into the field can never be persisted as the base.
        $endpoint = $candidateEndpoint !== ''
            ? ChatbotSetting::resolveBaseEndpoint($providerName, $candidateEndpoint)
            : ($existing?->endpoint ?: null);

        // Model must be a chat-generation model for this provider. Embedding,
        // image, and audio models are rejected before any HTTP call is made.
        if (! ChatbotSetting::isChatCompatibleModel($providerName, $data['model'], $endpoint)) {
            return $this->saveResponse(
                $request,
                false,
                'Model "'.$data['model'].'" tidak kompatibel untuk generasi teks pada '.ChatbotSetting::providerLabel($providerName).'. Pilih model chat yang tersedia.',
                422,
            );
        }

        // Validasi koneksi dulu sebelum ada perubahan data apa pun.
        $ok = $provider->testConnection($apiKey, $data['model'], $endpoint);

        if (! $ok) {
            return $this->saveResponse(
                $request,
                false,
                'Koneksi '.ChatbotSetting::providerLabel($providerName).' gagal. Provider aktif lama tetap dipakai.',
                422,
            );
        }

        $setting = $existing ?? new ChatbotSetting(['provider' => $providerName]);

        if ($candidateKey !== '') {
            $setting->encrypted_api_key = $candidateKey;
        }
        $setting->model = $data['model'];
        $setting->endpoint = $endpoint;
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
        $setting->is_enabled = true;
        $setting->is_verified = true;
        $setting->last_checked_at = now();
        $setting->last_check_error = null;
        $setting->updated_by = $request->user()?->id;

        // Atomic: activation of the new provider and deactivation of the old
        // active row commit together, so two providers can never be active at
        // once even if the request dies mid-flight.
        DB::transaction(function () use ($setting, $providerName, $request) {
            $setting->save();

            ChatbotSetting::query()
                ->where('provider', '!=', $providerName)
                ->where('is_enabled', true)
                ->update(['is_enabled' => false, 'updated_by' => $request->user()?->id]);
        });

        $this->forgetLauncherCache();

        return $this->saveResponse($request, true, 'Provider '.ChatbotSetting::providerLabel($providerName).' berhasil disimpan dan diaktifkan.', 200, $setting);
    }

    private function saveResponse(Request $request, bool $ok, string $message, int $status, ?ChatbotSetting $setting = null): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => $ok,
                'message' => $message,
                'provider' => $setting?->provider,
                'model' => $setting?->model,
            ], $status);
        }

        if (! $ok) {
            return back()->withErrors(['api_key' => $message]);
        }

        return back()->with('success', $message);
    }

    private function forgetLauncherCache(): void
    {
        Cache::forget(self::LAUNCHER_CACHE_KEY);
    }
}
