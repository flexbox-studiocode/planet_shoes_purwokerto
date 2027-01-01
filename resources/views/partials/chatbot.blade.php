{{-- Floating AI chatbot mini pop-up. User dapat langsung chat atau klik "Buka layar penuh" ke /asisten-ai. --}}
@php
  $launcher = $chatbotLauncher ?? [
    'enabled' => true,
    'ai_active' => false,
    'name' => 'Planet AI',
    'label' => 'Butuh bantuan?',
    'greeting' => 'Butuh bantuan? Tanya Planet AI!',
    'welcome_message' => "Halo! Selamat datang di Planet Shoes.\n\nAda yang bisa saya bantu? Saya siap membantu mencari produk, mengecek ukuran dan stok, serta memberikan informasi layanan Planet Shoes.",
    'quick_prompts' => array_slice(\App\Models\ChatbotSetting::defaultQuickPrompts(), 0, 3),
    'url' => route('ai.chat'),
  ];
  $aiActive = !empty($launcher['ai_active']);
@endphp
@if(!request()->routeIs('ai.chat') && ($launcher['enabled'] ?? false))
  <div class="chatbot-widget" data-chatbot-widget
       data-status-url="{{ route('chatbot.status') }}"
       data-history-url="{{ route('chatbot.history') }}"
       data-message-url="{{ route('chatbot.message') }}"
       data-ai-name="{{ $launcher['name'] }}">
    <section class="chatbot-panel {{ $aiActive ? '' : 'is-offline' }}" id="chatbot-panel" role="dialog" aria-label="{{ $launcher['name'] }}" aria-modal="false" hidden>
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
            <span data-chatbot-status-text>{{ $aiActive ? 'Tersedia · Data resmi toko' : 'Sedang offline' }}</span>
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
          <button type="button" class="chatbot-panel-icon-btn chatbot-panel-close-red" data-chatbot-close aria-label="Tutup chat">
            <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M3.5 3.5l9 9M12.5 3.5l-9 9"/></svg>
          </button>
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
        <div class="chatbot-offline-card">
          <strong>Asisten AI sedang pemeliharaan</strong>
          <p>Tim toko tetap siap membantu cek stok dan ukuran lewat WhatsApp resmi.</p>
          <a class="chatbot-offline-wa" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 2a8 8 0 1 1-4.1 14.9l-.3-.2-3 .8.8-2.9-.2-.3A8 8 0 0 1 12 4Zm-3 4.4c-.2 0-.5.1-.7.3-.3.3-.8.9-.8 1.9 0 1 .7 2 .8 2.2.1.2 1.4 2.2 3.4 3 1.7.7 2.1.6 2.5.5.4 0 1.3-.5 1.5-1.1.2-.5.2-1 .1-1.1 0-.1-.2-.1-.4-.2l-1.5-.7c-.2-.1-.4-.1-.5.1l-.6.8c-.1.2-.3.2-.5.1a6.5 6.5 0 0 1-1.9-1.2 7 7 0 0 1-1.3-1.6c-.1-.2 0-.3.1-.4l.4-.5c.1-.2.1-.3.2-.4.1-.1 0-.3 0-.4l-.7-1.6c-.2-.4-.4-.4-.5-.4h-.1Z"/></svg>
            Chat via WhatsApp
          </a>
        </div>
        <div class="chatbot-offline-links">
          <a href="/katalog">Lihat Katalog</a>
          <a href="/panduan-ukuran">Panduan Ukuran</a>
        </div>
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
      <button type="button" class="chatbot-fab" data-chatbot-toggle data-label-open="Butuh bantuan?" data-label-close="Tutup chat" aria-label="Butuh bantuan?" aria-expanded="false" aria-controls="chatbot-panel" title="Butuh bantuan?">
        <span class="chatbot-fab-icon chatbot-fab-icon-bot" aria-hidden="true">
          <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="3" y="8" width="18" height="12" rx="4"/>
            <path d="M12 8V4"/>
            <circle cx="12" cy="3" r="1"/>
            <path d="M9 14h.01"/>
            <path d="M15 14h.01"/>
            <path d="M2 14h1"/>
            <path d="M21 14h1"/>
          </svg>
        </span>
        <span class="chatbot-fab-icon chatbot-fab-icon-close" aria-hidden="true">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
            <path d="M6 6l12 12M18 6L6 18"/>
          </svg>
        </span>
        <span class="chatbot-fab-dot {{ $aiActive ? 'is-online' : '' }}" data-chatbot-dot aria-hidden="true"></span>
        <span class="sr-only" data-chatbot-toggle-sr>Butuh bantuan?</span>
      </button>
    </div>
  </div>
@endif
