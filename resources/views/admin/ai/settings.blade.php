@extends('admin.layout')
@section('title', 'Pengaturan AI')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Pengaturan AI — Chatbot AI</h1>
    <p class="admin-description">Kelola provider AI, kunci API terenkripsi, verifikasi koneksi, dan tampilan pop-up chatbot storefront Planet Shoes.</p>
  </div>
  <div class="admin-title-actions admin-ai-title-actions">
    <a class="button" href="{{ route('admin.ai.knowledge.index') }}">Knowledge Management</a>
    <a class="button" href="{{ route('admin.ai.conversations.index') }}">Data Pengguna AI</a>
    <a class="button primary" href="{{ route('ai.chat') }}" target="_blank" rel="noopener">Buka /asisten-ai</a>
  </div>
</div>

@if(!empty($isSettingsTab))
  @include('admin.partials.settings-tabs')
@endif

<div class="admin-ai-cards">
  @foreach ($providers as $provider)
    @php
      $setting = $settings[$provider] ?? null;
      $hasKey = (bool) $setting?->hasApiKey();
      $isEnabled = (bool) $setting?->is_enabled;
      $tone = $setting ? $setting->statusTone() : 'muted';
      $label = $setting ? $setting->statusLabel() : 'Belum dikonfigurasi';
      $modelValue = old('provider') === $provider ? old('model', $setting?->model ?: \App\Models\ChatbotSetting::defaultModel($provider)) : ($setting?->model ?: \App\Models\ChatbotSetting::defaultModel($provider));
      $endpointValue = old('provider') === $provider ? old('endpoint', $setting?->endpoint ?: \App\Models\ChatbotSetting::defaultEndpoint($provider)) : ($setting?->endpoint ?: \App\Models\ChatbotSetting::defaultEndpoint($provider));
      $openConfig = old('provider') === $provider && $errors->any();
      $providerLabel = \App\Models\ChatbotSetting::providerLabel($provider);
    @endphp
    <article class="admin-ai-card" data-ai-card="{{ $provider }}">
      <header class="admin-ai-card-head">
        <span class="admin-ai-icon" aria-hidden="true">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="8" width="18" height="12" rx="4"/><path d="M12 8V4"/><circle cx="12" cy="3" r="1"/><path d="M9 14h.01"/><path d="M15 14h.01"/><path d="M2 14h1"/><path d="M21 14h1"/></svg>
        </span>
        <div>
          <h2>{{ $providerLabel }}</h2>
          <p>{{ $setting?->description ?: \App\Models\ChatbotSetting::providerDescription($provider) }}</p>
        </div>
      </header>

      <div class="admin-ai-callout">
        @if($provider === 'gemini')
          Mengatur endpoint chat utama Planet AI dengan header autentikasi <code>x-goog-api-key</code>.
        @elseif($provider === 'openai_compatible')
          Mendukung OpenRouter, Groq, Together, atau proxy HTTPS yang kompatibel dengan format OpenAI.
        @else
          Dapat dipakai sebagai layanan utama atau cadangan failover otomatis bila provider aktif mengalami gangguan.
        @endif
      </div>

      <dl class="admin-ai-meta">
        <div>
          <dt>STATUS LAYANAN</dt>
          <dd>
            <span class="admin-ai-status-dot is-{{ $tone }}" aria-hidden="true"></span>
            <strong>{{ $label }}</strong>
          </dd>
        </div>
        <div>
          <dt>PROVIDER / MODEL</dt>
          <dd><strong>{{ $providerLabel }} · {{ $setting?->model ?: \App\Models\ChatbotSetting::defaultModel($provider) }}</strong></dd>
        </div>
        <div>
          <dt>API KEY</dt>
          <dd>
            <span class="admin-ai-key-indicator">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/></svg>
              {{ $hasKey ? 'Sudah dikonfigurasi' : 'Belum dikonfigurasi' }}
            </span>
          </dd>
        </div>
        <div>
          <dt>TERAKHIR DIPERBARUI</dt>
          <dd>{{ $setting?->updated_at ? $setting->updated_at->translatedFormat('d M Y, H.i') : '—' }}</dd>
        </div>
        <div class="is-full">
          <dt>ENDPOINT</dt>
          <dd class="admin-ai-endpoint">{{ $setting?->endpoint ?: \App\Models\ChatbotSetting::defaultEndpoint($provider) }}</dd>
        </div>
        <div class="is-full">
          <dt>PEMERIKSAAN TERAKHIR</dt>
          <dd>
            {{ $setting?->last_checked_at ? $setting->last_checked_at->translatedFormat('d M Y, H.i') : 'Belum pernah diperiksa' }}
            @if($setting?->last_check_error)
              <small class="admin-ai-error-text">{{ $setting->last_check_error }}</small>
            @endif
          </dd>
        </div>
      </dl>

      <div class="admin-ai-actions">
        <button type="button" class="button primary" data-ai-toggle-config="{{ $provider }}">
          Konfigurasi / Ganti API key
        </button>

        <form method="post" action="{{ route('admin.ai.settings.test') }}">
          @csrf
          <input type="hidden" name="provider" value="{{ $provider }}">
          <button type="submit" class="button" @disabled(!$hasKey)>Uji koneksi</button>
        </form>

        <form method="post" action="{{ route('admin.ai.settings.toggle') }}">
          @csrf
          <input type="hidden" name="provider" value="{{ $provider }}">
          <button type="submit" class="button" @disabled(!$isEnabled && !$hasKey)>{{ $isEnabled ? 'Nonaktifkan' : 'Aktifkan' }}</button>
        </form>

        @if($hasKey)
          <form method="post" action="{{ route('admin.ai.settings.delete') }}"
                data-admin-confirm
                data-confirm-title="Hapus API key {{ $providerLabel }}?"
                data-confirm-message="Layanan {{ $providerLabel }} akan langsung dinonaktifkan dan kunci terenkripsi akan dihapus dari server."
                data-confirm-label="Ya, Hapus">
            @csrf
            <input type="hidden" name="provider" value="{{ $provider }}">
            <button type="submit" class="button admin-ai-danger">Hapus API key</button>
          </form>
        @endif
      </div>

      <details class="admin-ai-config-panel" id="ai-config-{{ $provider }}" @if($openConfig) open @endif>
        <summary>Form konfigurasi {{ $providerLabel }}</summary>
        <form method="post" action="{{ route('admin.ai.settings.update') }}" class="admin-form admin-ai-inline-form">
          @csrf
          <input type="hidden" name="provider" value="{{ $provider }}">
          <div class="admin-grid">
            <label>
              Model
              <input type="text" name="model" value="{{ $modelValue }}" list="ai-model-suggestions-{{ $provider }}" placeholder="{{ \App\Models\ChatbotSetting::defaultModel($provider) }}">
              <datalist id="ai-model-suggestions-{{ $provider }}">
                @if($provider === 'gemini')
                  <option value="gemini-2.5-flash-lite"></option>
                  <option value="gemini-2.5-flash"></option>
                  <option value="gemini-2.0-flash"></option>
                @elseif($provider === 'openai')
                  <option value="gpt-4o-mini"></option>
                  <option value="gpt-4.1-mini"></option>
                @elseif($provider === 'claude')
                  <option value="claude-3-5-haiku-latest"></option>
                  <option value="claude-3-7-sonnet-latest"></option>
                @elseif($provider === 'deepseek')
                  <option value="deepseek-chat"></option>
                @else
                  <option value="gpt-4o-mini"></option>
                  <option value="llama-3.3-70b-versatile"></option>
                  <option value="google/gemini-2.0-flash-001"></option>
                @endif
              </datalist>
            </label>
            <label>
              Endpoint HTTPS
              <input type="url" name="endpoint" value="{{ $endpointValue }}" placeholder="{{ \App\Models\ChatbotSetting::defaultEndpoint($provider) }}">
            </label>

            <label>
              Temperature
              <input type="number" name="temperature" step="0.1" min="0" max="2" value="{{ old('temperature', $setting?->temperature ?? '') }}" placeholder="0.2">
            </label>
            <label>
              Max Tokens
              <input type="number" name="max_tokens" min="1" max="8192" value="{{ old('max_tokens', $setting?->max_tokens ?? '') }}" placeholder="600">
            </label>
            <label>
              Timeout (detik)
              <input type="number" name="timeout_seconds" min="5" max="120" value="{{ old('timeout_seconds', $setting?->timeout_seconds ?? '') }}" placeholder="30">
            </label>
            <label>
              Pesan fallback
              <textarea name="fallback_message" rows="2" placeholder="Saat ini informasi tersebut belum tersedia dalam sistem Planet Shoes. Silakan hubungi customer service.">{{ old('fallback_message', $setting?->fallback_message ?? '') }}</textarea>
            </label>
          </div>
          <label>
            API key baru (kosongkan jika tidak ingin mengganti)
            <input type="password" name="api_key" autocomplete="new-password" placeholder="{{ $hasKey ? '•••••••• (sudah tersimpan di server)' : 'Tempel API key di sini' }}">
          </label>
          <div class="admin-ai-checkboxes">
            <label class="check"><input type="checkbox" name="is_enabled" value="1" @checked($isEnabled)> Aktifkan provider ini</label>
            <label class="check"><input type="checkbox" name="verify_on_save" value="1"> Uji koneksi otomatis setelah menyimpan</label>
          </div>
          <div class="admin-form-actions">
            <button type="submit" class="button primary">Simpan {{ $providerLabel }}</button>
          </div>
        </form>
      </details>
    </article>
  @endforeach
</div>

<form method="post" action="{{ route('admin.ai.settings.simpan_aktifkan') }}" data-admin-confirm
      data-confirm-title="Simpan dan aktifkan provider AI?"
      data-confirm-message="Sistem akan menguji koneksi provider aktif sebelum mengaktifkan layanan. Jika koneksi gagal, provider tidak akan diaktifkan."
      data-confirm-label="Ya, Simpan dan Aktifkan">
  @csrf
  <button type="submit" class="button primary admin-ai-simpan-aktifkan">Simpan dan Aktifkan</button>
</form>

<aside class="admin-ai-preview" aria-label="Pratinjau widget chatbot">
  <h2>Pratinjau pop-up chatbot</h2>
  <p class="admin-description">Tampilan widget di pojok kanan bawah storefront dengan konfigurasi saat ini.</p>
  <div class="admin-ai-preview-widget">
    <div class="admin-ai-preview-head">
      <strong>{{ $widgetConfig['display_name'] }}</strong>
      <span>{{ $widgetConfig['is_active'] ? 'Online' : 'Sedang nonaktif' }}</span>
    </div>
    <p class="admin-ai-preview-welcome">{{ $widgetConfig['welcome_message'] }}</p>
    <ul class="admin-ai-preview-prompts">
      @foreach($widgetConfig['quick_prompts'] as $prompt)
        <li>{{ $prompt }}</li>
      @endforeach
    </ul>
    <div class="admin-ai-preview-label">{{ $widgetConfig['popup_label'] }}</div>
  </div>
</aside>

<div class="admin-ai-security-banner" role="note">
  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
  <span>API key dienkripsi dan disimpan di server. Nilai rahasia tidak dapat dilihat kembali melalui dashboard.</span>
</div>

<div class="admin-cards admin-ai-kpi-row">
  <article>
    <h2>Knowledge aktif</h2>
    <p>{{ $stats['activeKnowledge'] }}</p>
    <small><a href="{{ route('admin.ai.knowledge.index') }}">Kelola konteks toko</a></small>
  </article>
  <article>
    <h2>Total percakapan</h2>
    <p>{{ $stats['totalConversations'] }}</p>
    <small><a href="{{ route('admin.ai.conversations.index') }}">Lihat data pengguna AI</a></small>
  </article>
  <article>
    <h2>Pesan hari ini</h2>
    <p>{{ $stats['messagesToday'] }}</p>
    <small>Pesan masuk &amp; balasan</small>
  </article>
  <article>
    <h2>Pop-up storefront</h2>
    <p>{{ $widgetConfig['popup_enabled'] ? 'Aktif' : 'Nonaktif' }}</p>
    <small>Mengarah ke <code>/asisten-ai</code></small>
  </article>
</div>

<section class="admin-form" id="ai-widget-config">
  <div class="admin-panel-head">
    <h2>Pop-up Chatbot &amp; Persona Asisten</h2>
    <a class="button" href="{{ route('ai.chat') }}" target="_blank" rel="noopener">Pratinjau /asisten-ai</a>
  </div>
  <p class="admin-description">Tombol pop-up di pojok kanan bawah storefront membuka kotak chat mini secara langsung dan menyediakan tombol layar penuh ke halaman <code>/asisten-ai</code>.</p>

  <form method="post" action="{{ route('admin.ai.settings.widget') }}">
    @csrf
    <div class="admin-grid">
      <label>
        Nama asisten AI
        <input type="text" name="display_name" maxlength="100" required value="{{ old('display_name', $widgetConfig['display_name']) }}">
      </label>
      <label>
        Label tombol pop-up
        <input type="text" name="popup_label" maxlength="100" required value="{{ old('popup_label', $widgetConfig['popup_label']) }}">
      </label>
    </div>

    <label>
      Teks sapaan pop-up (opsional — tampil sebagai balon singkat di samping ikon)
      <input type="text" name="popup_greeting" maxlength="200" value="{{ old('popup_greeting', $widgetConfig['popup_greeting']) }}" placeholder="Butuh rekomendasi sepatu? Tanya Planet AI!">
    </label>

    <label>
      Pesan pembuka di halaman Chatbot AI
      <textarea name="welcome_message" maxlength="1000" required>{{ old('welcome_message', $widgetConfig['welcome_message']) }}</textarea>
    </label>

    <label>
      Instruksi tambahan admin (System Prompt)
      <textarea name="system_prompt" maxlength="2000" placeholder="Contoh: Utamakan menyarankan cek panduan ukuran sebelum checkout.">{{ old('system_prompt', $widgetConfig['system_prompt']) }}</textarea>
    </label>

    <label>
      Saran pertanyaan cepat (1 baris per pertanyaan, maks. 6)
      <textarea name="quick_prompts_text" maxlength="1200">{{ old('quick_prompts_text', implode("\n", $widgetConfig['quick_prompts'])) }}</textarea>
    </label>

    <label class="check">
      <input type="checkbox" name="popup_enabled" value="1" @checked(old('popup_enabled', $widgetConfig['popup_enabled']))>
      Tampilkan tombol pop-up chatbot di semua halaman storefront
    </label>

    <div class="admin-form-actions">
      <button type="submit" class="button primary">Simpan pop-up &amp; persona</button>
    </div>
  </form>
</section>
@endsection
