{{-- Floating grounded AI chatbot widget. Dimuat di semua halaman storefront. --}}
<div class="chatbot-widget" data-chatbot-widget hidden
     data-status-url="{{ route('chatbot.status') }}"
     data-message-url="{{ route('chatbot.message') }}">
  <button type="button" class="chatbot-fab" data-chatbot-toggle aria-label="Tanya asisten Planet Shoes" aria-expanded="false" aria-controls="chatbot-panel">
    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
    <span class="sr-only">Asisten Planet Shoes</span>
  </button>

  <section class="chatbot-panel" id="chatbot-panel" role="dialog" aria-label="Asisten Planet Shoes" aria-modal="false" hidden>
    <header class="chatbot-header">
      <div><strong>Asisten Planet Shoes</strong><span>Produk, stok, pesanan</span></div>
      <button type="button" class="chatbot-close" data-chatbot-toggle aria-label="Tutup chat">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>
      </button>
    </header>

    <div class="chatbot-messages" data-chatbot-messages aria-live="polite">
      <div class="chatbot-bubble chatbot-bubble-bot">Halo! Saya asisten Planet Shoes. Tanyakan produk, ukuran, stok, atau status pesanan Anda.</div>
    </div>

    <form class="chatbot-form" data-chatbot-form>
      <label for="chatbot-input" class="sr-only">Tulis pertanyaan</label>
      <input id="chatbot-input" name="message" type="text" maxlength="2000" autocomplete="off"
             placeholder="Tulis pertanyaan…" required data-chatbot-input>
      <button type="submit" class="chatbot-send" aria-label="Kirim" data-chatbot-send>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4z"/></svg>
      </button>
    </form>
  </section>
</div>
