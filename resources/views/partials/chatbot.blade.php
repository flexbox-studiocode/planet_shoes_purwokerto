{{-- Floating AI chatbot mini pop-up. User dapat langsung chat atau klik "Buka layar penuh" ke /asisten-ai. --}}
@php
  $launcher = $chatbotLauncher ?? [
    'enabled' => true,
    'ai_active' => false,
    'name' => 'Planet AI',
    'label' => 'Tanya Planet AI',
    'greeting' => 'Butuh rekomendasi sepatu? Tanya Planet AI!',
    'welcome_message' => 'Halo! Saya Planet AI, asisten belanja Planet Shoes. Tanyakan rekomendasi sepatu, ukuran, stok, cabang, promo, atau status pesanan Anda.',
    'quick_prompts' => array_slice(\App\Models\ChatbotSetting::defaultQuickPrompts(), 0, 3),
    'url' => route('ai.chat'),
  ];
  $aiActive = !empty($launcher['ai_active']);
@endphp
@if(!request()->routeIs('ai.chat') && ($launcher['enabled'] ?? false))
  <div class="chatbot-widget" data-chatbot-widget
       data-status-url="{{ route('chatbot.status') }}"
       data-message-url="{{ route('chatbot.message') }}"
       data-ai-name="{{ $launcher['name'] }}">
    <section class="chatbot-panel" id="chatbot-panel" role="dialog" aria-label="{{ $launcher['name'] }}" aria-modal="false" hidden>
      <header class="chatbot-panel-head">
        <div class="chatbot-panel-identity">
          <span class="chatbot-panel-emblem" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <rect x="3" y="8" width="18" height="12" rx="4"/>
              <path d="M12 8V4"/>
              <circle cx="12" cy="3" r="1"/>
              <path d="M9 14h.01"/>
              <path d="M15 14h.01"/>
            </svg>
          </span>
          <div>
            <strong>{{ $launcher['name'] }}</strong>
            <span data-chatbot-status-text>{{ $aiActive ? 'Online 24 jam · Data resmi toko' : 'Sedang nonaktif' }}</span>
          </div>
        </div>
        <div class="chatbot-panel-controls">
          <a href="{{ $launcher['url'] }}" class="chatbot-panel-icon-btn" title="Buka layar penuh" aria-label="Buka layar penuh di halaman Chatbot AI">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M15 3h6v6"/>
              <path d="M9 21H3v-6"/>
              <path d="m21 3-7 7"/>
              <path d="m3 21 7-7"/>
            </svg>
          </a>
          <button type="button" class="chatbot-panel-icon-btn" data-chatbot-close aria-label="Tutup chat">&times;</button>
        </div>
      </header>

      <div class="chatbot-panel-messages" data-chatbot-messages aria-live="polite">
        <div class="chatbot-bubble chatbot-bubble-bot">{{ $launcher['welcome_message'] }}</div>
      </div>

      @if(!empty($launcher['quick_prompts']))
        <div class="chatbot-panel-prompts" aria-label="Pertanyaan cepat">
          @foreach($launcher['quick_prompts'] as $prompt)
            <button type="button" class="chatbot-quick-chip" data-chatbot-quick="{{ $prompt }}" @disabled(!$aiActive)>{{ $prompt }}</button>
          @endforeach
        </div>
      @endif

      <div class="chatbot-panel-offline" data-chatbot-offline @if($aiActive) hidden @endif>
        <span>Asisten AI sedang nonaktif. Hubungi kami lewat <a href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">WhatsApp</a> atau <a href="{{ $launcher['url'] }}">lihat info lengkap</a>.</span>
      </div>

      <form class="chatbot-panel-form" data-chatbot-form>
        <label for="chatbot-popup-input" class="sr-only">Tulis pertanyaan untuk {{ $launcher['name'] }}</label>
        <input id="chatbot-popup-input" name="message" type="text" maxlength="2000" autocomplete="off"
               placeholder="{{ $aiActive ? 'Tanya produk, stok, promo…' : 'Layanan AI sedang nonaktif' }}"
               required @disabled(!$aiActive) data-chatbot-input>
        <button type="submit" class="chatbot-panel-send" aria-label="Kirim pesan" @disabled(!$aiActive) data-chatbot-send>
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M22 2L11 13"/>
            <path d="M22 2l-7 20-4-9-9-4z"/>
          </svg>
        </button>
      </form>
    </section>

    <div class="chatbot-launcher-row">
      @if(!empty($launcher['greeting']))
        <div class="chatbot-launcher-bubble" data-chatbot-bubble>
          <button type="button" class="chatbot-launcher-trigger" data-chatbot-open>{{ $launcher['greeting'] }}</button>
          <button type="button" class="chatbot-launcher-dismiss" data-chatbot-dismiss aria-label="Tutup sapaan chatbot">&times;</button>
        </div>
      @endif
      <button type="button" class="chatbot-fab" data-chatbot-toggle aria-label="{{ $launcher['label'] }}" aria-expanded="false" aria-controls="chatbot-panel" title="{{ $launcher['label'] }}">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <rect x="3" y="8" width="18" height="12" rx="4"/>
          <path d="M12 8V4"/>
          <circle cx="12" cy="3" r="1"/>
          <path d="M9 14h.01"/>
          <path d="M15 14h.01"/>
          <path d="M2 14h1"/>
          <path d="M21 14h1"/>
        </svg>
        <span class="chatbot-fab-dot {{ $aiActive ? 'is-online' : '' }}" data-chatbot-dot aria-hidden="true"></span>
        <span class="sr-only">{{ $launcher['label'] }}</span>
      </button>
    </div>
  </div>
@endif
