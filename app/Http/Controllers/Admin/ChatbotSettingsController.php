<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatbotConversation;
use App\Models\ChatbotKnowledgeEntry;
use App\Models\ChatbotMessage;
use App\Models\ChatbotSetting;
use App\Services\Chatbot\ChatbotEndpointValidator;
use App\Services\Chatbot\ChatbotService;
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

    public function testConnection(Request $request, ChatbotService $chatbot): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'in:'.implode(',', ChatbotSetting::PROVIDERS)],
        ]);

        $setting = ChatbotSetting::query()->where('provider', $data['provider'])->first();

        if (! $setting || blank($setting->encrypted_api_key)) {
            return back()->withErrors(['api_key' => 'Simpan kunci API terlebih dahulu.']);
        }

        $ok = $this->runVerification($setting, $chatbot);

        if (! $ok) {
            return back()->withErrors(['api_key' => 'Koneksi gagal. Periksa kunci API provider '.$data['provider'].'.']);
        }

        return back()->with('success', 'Koneksi '.$data['provider'].' berhasil.');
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

    private function forgetLauncherCache(): void
    {
        Cache::forget(self::LAUNCHER_CACHE_KEY);
    }
}
