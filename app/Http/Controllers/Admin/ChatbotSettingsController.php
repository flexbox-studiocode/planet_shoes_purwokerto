<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatbotSetting;
use App\Services\Chatbot\ChatbotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ChatbotSettingsController extends Controller
{
    public function index(ChatbotService $chatbot): View
    {
        $settings = ChatbotSetting::query()->get()->keyBy('provider');

        return view('admin.operations.chatbot', [
            'settings' => $settings,
            'providers' => array_keys($chatbot->providers()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'in:'.implode(',', ChatbotSetting::PROVIDERS)],
            'api_key' => ['nullable', 'string', 'max:500'],
            'is_enabled' => ['nullable', 'boolean'],
        ]);

        $setting = ChatbotSetting::query()->firstOrNew(['provider' => $data['provider']]);

        // Kunci baru hanya ditulis bila diisi; kunci kosong tidak menghapus.
        if (filled($data['api_key'] ?? null)) {
            $setting->encrypted_api_key = $data['api_key'];
        }

        $setting->is_enabled = (bool) ($data['is_enabled'] ?? false);
        $setting->save();

        return back()->with('success', 'Pengaturan chatbot disimpan.');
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

        $provider = $chatbot->providers()[$data['provider']] ?? null;

        if (! $provider || ! $provider->testConnection((string) $setting->encrypted_api_key)) {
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
        $setting?->update(['encrypted_api_key' => null, 'is_enabled' => false]);

        return back()->with('success', 'Kunci API '.$data['provider'].' dihapus.');
    }
}
