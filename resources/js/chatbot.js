// Floating AI chatbot mini pop-up with direct chat and expand-to-fullpage link (/asisten-ai).
// Renders all messages safely via DOM APIs (no untrusted innerHTML).

const INTERNAL_PATH_RE = /(\/(?:produk|katalog|cabang|panduan-ukuran|kebijakan-[a-z-]+|pengaduan|kontak|asisten-ai)(?:[/?#][^\s.,;:!?)]*)?)/g;

function appendFormattedText(container, text) {
  const safeText = String(text || '');
  let lastIndex = 0;

  for (const match of safeText.matchAll(INTERNAL_PATH_RE)) {
    const start = match.index ?? 0;
    if (start > lastIndex) {
      container.append(document.createTextNode(safeText.slice(lastIndex, start)));
    }
    const path = match[0];
    const link = document.createElement('a');
    link.href = path;
    link.className = 'ai-chat-inline-link';
    link.textContent = path;
    container.append(link);
    lastIndex = start + path.length;
  }

  if (lastIndex < safeText.length) {
    container.append(document.createTextNode(safeText.slice(lastIndex)));
  }
}

export function initChatbot() {
  const widget = document.querySelector('[data-chatbot-widget]');
  if (!widget) return;

  const panel = widget.querySelector('#chatbot-panel');
  const toggleBtn = widget.querySelector('[data-chatbot-toggle]');
  const openBtn = widget.querySelector('[data-chatbot-open]');
  const closeBtn = widget.querySelector('[data-chatbot-close]');
  const bubble = widget.querySelector('[data-chatbot-bubble]');
  const dismissBtn = widget.querySelector('[data-chatbot-dismiss]');
  const dot = widget.querySelector('[data-chatbot-dot]');
  const statusText = widget.querySelector('[data-chatbot-status-text]');
  const offlineNotice = widget.querySelector('[data-chatbot-offline]');
  const messagesEl = widget.querySelector('[data-chatbot-messages]');
  const form = widget.querySelector('[data-chatbot-form]');
  const input = widget.querySelector('[data-chatbot-input]');
  const sendBtn = widget.querySelector('[data-chatbot-send]');
  const quickBtns = widget.querySelectorAll('[data-chatbot-quick]');
  const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  const endpoint = widget.dataset.messageUrl || '/chatbot/message';
  const statusUrl = widget.dataset.statusUrl || '/chatbot/status';
  const storageKey = 'planet_ai_greeting_dismissed';

  let aiEnabled = Boolean(dot?.classList.contains('is-online'));
  let busy = false;

  const dismissBubble = () => {
    if (bubble) bubble.hidden = true;
    try {
      sessionStorage.setItem(storageKey, '1');
    } catch {
      // Ignore restricted storage contexts.
    }
  };

  try {
    if (bubble && sessionStorage.getItem(storageKey) === '1') {
      bubble.hidden = true;
    }
  } catch {
    // Ignore restricted storage contexts.
  }

  if (bubble && !bubble.hidden) {
    window.addEventListener('scroll', () => {
      if (bubble && !bubble.hidden) dismissBubble();
    }, { passive: true, once: true });
  }

  const syncAvailability = (enabled) => {
    aiEnabled = Boolean(enabled);
    if (dot) dot.classList.toggle('is-online', aiEnabled);
    if (statusText) statusText.textContent = aiEnabled ? 'Tersedia · Data resmi toko' : 'Sedang offline';
    if (offlineNotice) offlineNotice.hidden = aiEnabled;
    if (input) {
      input.disabled = !aiEnabled;
      input.placeholder = aiEnabled ? 'Tanya produk, stok, promo…' : 'Layanan AI sedang nonaktif';
    }
    if (sendBtn) sendBtn.disabled = !aiEnabled;
    quickBtns.forEach(btn => { btn.disabled = !aiEnabled; });
  };

  const setOpen = (open) => {
    if (!panel) return;
    panel.hidden = !open;
    widget.classList.toggle('is-open', open);
    toggleBtn?.setAttribute('aria-expanded', String(open));
    if (open) dismissBubble();
    if (open && aiEnabled) input?.focus({ preventScroll: true });
    if (open && messagesEl) messagesEl.scrollTop = messagesEl.scrollHeight;
  };

  toggleBtn?.addEventListener('click', () => setOpen(Boolean(panel?.hidden)));
  openBtn?.addEventListener('click', () => setOpen(true));
  closeBtn?.addEventListener('click', () => {
    setOpen(false);
    toggleBtn?.focus({ preventScroll: true });
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && panel && !panel.hidden) {
      setOpen(false);
      toggleBtn?.focus({ preventScroll: true });
    }
  });

  dismissBtn?.addEventListener('click', (event) => {
    event.preventDefault();
    event.stopPropagation();
    dismissBubble();
  });

  const appendMessage = (text, who, { isError = false, products = [] } = {}) => {
    if (!messagesEl) return null;
    const el = document.createElement('div');
    el.className = `chatbot-bubble chatbot-bubble-${who}${isError ? ' is-error' : ''}`;
    if (who === 'bot' && !isError) {
      appendFormattedText(el, text);
    } else {
      el.textContent = text;
    }
    messagesEl.append(el);

    if (who === 'bot' && Array.isArray(products) && products.length > 0) {
      messagesEl.append(buildProductCards(products));
    }

    messagesEl.scrollTop = messagesEl.scrollHeight;
    return el;
  };

  const buildProductCards = (products) => {
    const list = document.createElement('div');
    list.className = 'chatbot-product-cards';
    list.setAttribute('aria-label', 'Rekomendasi produk');

    products.forEach(product => {
      const card = document.createElement('a');
      card.className = 'chatbot-product-card';
      card.href = product.url || '#';

      if (product.image) {
        const img = document.createElement('img');
        img.className = 'chatbot-product-thumb';
        img.src = product.image;
        img.alt = '';
        img.loading = 'lazy';
        img.decoding = 'async';
        img.width = 48;
        img.height = 48;
        card.append(img);
      }

      const body = document.createElement('span');
      body.className = 'chatbot-product-body';

      const name = document.createElement('span');
      name.className = 'chatbot-product-name';
      name.textContent = product.name || 'Produk';
      body.append(name);

      const meta = document.createElement('span');
      meta.className = 'chatbot-product-meta';
      const parts = [product.brand, product.price].filter(Boolean);
      meta.textContent = parts.join(' · ');
      body.append(meta);

      const stock = document.createElement('span');
      stock.className = `chatbot-product-stock${product.in_stock ? ' is-in' : ' is-out'}`;
      stock.textContent = product.stock_label || (product.in_stock ? 'Tersedia' : 'Stok habis');
      body.append(stock);

      card.append(body);
      list.append(card);
    });

    return list;
  };

  const setBusy = (state) => {
    busy = state;
    if (sendBtn) sendBtn.disabled = state || !aiEnabled;
    if (input) input.disabled = state || !aiEnabled;
    quickBtns.forEach(btn => { btn.disabled = state || !aiEnabled; });
  };

  const sendMessage = async (rawMessage) => {
    const message = (rawMessage || '').trim();
    if (!message || !aiEnabled || busy) return;

    appendMessage(message, 'user');
    if (input) input.value = '';
    setBusy(true);

    const typing = document.createElement('div');
    typing.className = 'chatbot-bubble chatbot-bubble-bot chatbot-typing';
    typing.setAttribute('aria-label', 'Sedang mengetik');
    for (let i = 0; i < 3; i += 1) typing.append(document.createElement('span'));
    messagesEl?.append(typing);
    if (messagesEl) messagesEl.scrollTop = messagesEl.scrollHeight;

    try {
      const response = await fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrf,
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({ message }),
      });
      const data = await response.json().catch(() => ({}));
      typing.remove();

      if (!response.ok) {
        appendMessage(data.errors?.message?.[0] || data.message || 'Maaf, terjadi kendala. Coba lagi.', 'bot', { isError: true });
      } else {
        appendMessage(data.text || 'Maaf, belum ada balasan dari asisten AI.', 'bot', { products: data.products || [] });
      }
    } catch {
      typing.remove();
      appendMessage('Maaf, koneksi terputus. Coba lagi.', 'bot', { isError: true });
    } finally {
      setBusy(false);
      if (aiEnabled) input?.focus({ preventScroll: true });
    }
  };

  form?.addEventListener('submit', (event) => {
    event.preventDefault();
    sendMessage(input?.value || '');
  });

  input?.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault();
      sendMessage(input.value || '');
    }
  });

  quickBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      if (btn.disabled) return;
      sendMessage(btn.dataset.chatbotQuick || btn.textContent || '');
    });
  });

  // Sync live online status & popup visibility with admin settings.
  fetch(statusUrl, {
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  })
    .then(r => (r.ok ? r.json() : null))
    .then(data => {
      if (!data) return;
      if (data.popup_enabled === false) {
        widget.hidden = true;
        return;
      }
      syncAvailability(data.enabled);
    })
    .catch(() => {});
}
