<!doctype html>
<html lang="id">
<head>
  @include('partials.head')
  @vite('resources/js/ai-chat.js')
</head>
<body data-page="ai-chat" class="customer-section-one">
@include('partials.header')
<main id="main" class="wrap inner-page ai-chat-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb">
    <a href="/">Beranda</a><span>/</span><span aria-current="page">{{ $aiConfig['display_name'] }}</span>
  </nav>

  <div class="ai-chat-shell">
    <section class="ai-chat-card" aria-labelledby="ai-chat-title">
      <header class="ai-chat-header">
        <div class="ai-chat-identity">
          <span class="ai-chat-emblem" aria-hidden="true">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <rect x="3" y="8" width="18" height="12" rx="4"/>
              <path d="M12 8V4"/>
              <circle cx="12" cy="3" r="1"/>
              <path d="M9 14h.01"/>
              <path d="M15 14h.01"/>
              <path d="M2 14h1"/>
              <path d="M21 14h1"/>
            </svg>
          </span>
          <div>
            <h1 id="ai-chat-title">{{ $aiConfig['display_name'] }}</h1>
            <p class="ai-chat-subtitle">Asisten belanja resmi Planet Shoes Purwokerto &amp; Purbalingga</p>
          </div>
        </div>
        <div class="ai-chat-header-actions">
          <span class="ai-chat-status {{ $isReady ? 'is-online' : 'is-offline' }}">
            <span class="ai-chat-status-dot" aria-hidden="true"></span>
            @if($isReady)
              Online @if($aiConfig['active_provider']) · {{ \App\Models\ChatbotSetting::providerLabel($aiConfig['active_provider']) }} @endif
            @else
              Sedang Nonaktif
            @endif
          </span>
          <form method="post" action="{{ route('chatbot.reset') }}" data-ai-reset-form>
            @csrf
            <button type="submit" class="button ai-chat-reset-btn">Percakapan baru</button>
          </form>
        </div>
      </header>

      <div class="ai-chat-messages" id="ai-chat-messages" role="log" aria-live="polite" aria-relevant="additions" data-ai-messages>
        <article class="ai-chat-msg is-bot">
          <span class="ai-chat-msg-author">{{ $aiConfig['display_name'] }}</span>
          <div class="ai-chat-msg-bubble">
            <p>{{ $aiConfig['welcome_message'] }}</p>
            @if($customer)
              <p class="ai-chat-msg-note">Anda masuk sebagai <strong>{{ $customer->name }}</strong>. Anda juga dapat menanyakan status pesanan Anda.</p>
            @endif
          </div>
        </article>

        @foreach($chatMessages as $msg)
          <article class="ai-chat-msg {{ $msg->role === 'user' ? 'is-user' : 'is-bot' }}">
            <span class="ai-chat-msg-author">{{ $msg->role === 'user' ? ($customer?->name ?: 'Anda') : $aiConfig['display_name'] }}</span>
            <div class="ai-chat-msg-bubble" data-ai-bubble-text>{{ $msg->content }}</div>
          </article>
        @endforeach
      </div>

      @if(!empty($aiConfig['quick_prompts']))
        <div class="ai-chat-prompts" aria-label="Saran pertanyaan cepat">
          @foreach($aiConfig['quick_prompts'] as $prompt)
            <button type="button" class="ai-chat-prompt-chip" data-ai-prompt="{{ $prompt }}" @disabled(!$isReady)>{{ $prompt }}</button>
          @endforeach
        </div>
      @endif

      @if(!$isReady)
        <div class="ai-chat-offline" role="status">
          <div>
            <strong>Asisten AI sedang dalam pemeliharaan</strong>
            <p>Admin belum mengaktifkan provider AI saat ini. Sementara itu, Anda tetap dapat menjelajahi katalog, panduan ukuran, atau menghubungi tim kami via WhatsApp.</p>
          </div>
          <div class="ai-chat-offline-actions">
            <a class="button dark" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Chat WhatsApp</a>
            <a class="button" href="/katalog">Lihat Katalog</a>
            <a class="button" href="/panduan-ukuran">Panduan Ukuran</a>
          </div>
        </div>
      @endif

      <form class="ai-chat-composer" id="ai-chat-form" method="post" action="{{ route('chatbot.message') }}" data-ai-form data-ai-name="{{ $aiConfig['display_name'] }}" data-user-name="{{ $customer?->name ?: 'Anda' }}">
        @csrf
        <label class="sr-only" for="ai-chat-input">Tulis pertanyaan untuk {{ $aiConfig['display_name'] }}</label>
        <div class="ai-chat-input-wrap">
          <textarea id="ai-chat-input" name="message" rows="1" maxlength="2000" placeholder="{{ $isReady ? 'Tanyakan produk, ukuran, stok, cabang, atau pesanan…' : 'Layanan AI sedang nonaktif' }}" required @disabled(!$isReady) data-ai-input></textarea>
          <span class="ai-chat-counter" data-ai-counter>0/2000</span>
        </div>
        <button type="submit" class="button ai-chat-send-btn" @disabled(!$isReady) data-ai-send>
          <span>Kirim</span>
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4z"/></svg>
        </button>
      </form>
      <p class="ai-chat-disclaimer">Jawaban berdasarkan data katalog, kebijakan, dan informasi resmi Planet Shoes. Tekan Enter untuk mengirim, Shift+Enter untuk baris baru.</p>
    </section>

    <aside class="ai-chat-aside" aria-label="Bantuan cepat Planet Shoes">
      <div class="ai-chat-aside-card">
        <h2>Akses Cepat</h2>
        <ul class="ai-chat-aside-links">
          <li><a href="/katalog">Jelajahi Semua Produk</a></li>
          <li><a href="/panduan-ukuran">Panduan Ukuran Sepatu</a></li>
          <li><a href="/cabang">Lokasi Cabang Purwokerto &amp; Purbalingga</a></li>
          <li><a href="/kebijakan-pengiriman">Kebijakan Pengiriman</a></li>
          <li><a href="/kebijakan-retur">Kebijakan Retur &amp; Refund</a></li>
          <li><a href="/pengaduan">Bantuan &amp; Pengaduan</a></li>
        </ul>
      </div>
      <div class="ai-chat-aside-card ai-chat-aside-dark">
        <h2>Butuh bantuan staf?</h2>
        <p>Tim Planet Shoes siap membantu lewat WhatsApp resmi untuk cek stok fisik cabang dan konsultasi ukuran.</p>
        <a class="button" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Hubungi WhatsApp</a>
      </div>
    </aside>
  </div>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
