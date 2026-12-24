// Dedicated /asisten-ai chat workspace.
// Renders all assistant/user messages safely via DOM APIs (no untrusted innerHTML).

const INTERNAL_PATH_RE = /(\/(?:produk|katalog|cabang|panduan-ukuran|kebijakan-[a-z-]+|pengaduan|kontak)(?:[/?#][^\s.,;:!?)]*)?)/g;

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

function initAiChatPage() {
  const form = document.querySelector('[data-ai-form]');
  const messagesEl = document.querySelector('[data-ai-messages]');
  if (!form || !messagesEl) return;

  const input = form.querySelector('[data-ai-input]');
  const sendBtn = form.querySelector('[data-ai-send]');
  const counter = form.querySelector('[data-ai-counter]');
  const resetForm = document.querySelector('[data-ai-reset-form]');
  const promptButtons = document.querySelectorAll('[data-ai-prompt]');
  const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  const aiName = form.dataset.aiName || 'Planet AI';
  const userName = form.dataset.userName || 'Anda';

  // Linkify any server-rendered assistant messages safely.
  messagesEl.querySelectorAll('.ai-chat-msg.is-bot [data-ai-bubble-text]').forEach(el => {
    const raw = el.textContent || '';
    el.textContent = '';
    appendFormattedText(el, raw);
  });

  const scrollBottom = () => {
    messagesEl.scrollTop = messagesEl.scrollHeight;
  };
  scrollBottom();

  const updateCounter = () => {
    if (!input || !counter) return;
    counter.textContent = `${input.value.length}/2000`;
    input.style.height = 'auto';
    input.style.height = `${Math.min(input.scrollHeight, 140)}px`;
  };

  const appendMessage = (text, who, { isError = false, products = [] } = {}) => {
    const article = document.createElement('article');
    article.className = `ai-chat-msg ${who === 'user' ? 'is-user' : 'is-bot'}${isError ? ' is-error' : ''}`;

    const author = document.createElement('span');
    author.className = 'ai-chat-msg-author';
    author.textContent = who === 'user' ? userName : aiName;

    const bubble = document.createElement('div');
    bubble.className = 'ai-chat-msg-bubble';
    if (who === 'bot' && !isError) {
      appendFormattedText(bubble, text);
    } else {
      bubble.textContent = text;
    }

    article.append(author, bubble);

    if (who === 'bot' && Array.isArray(products) && products.length > 0) {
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
        meta.textContent = [product.brand, product.price].filter(Boolean).join(' · ');
        body.append(meta);

        const stock = document.createElement('span');
        stock.className = `chatbot-product-stock${product.in_stock ? ' is-in' : ' is-out'}`;
        stock.textContent = product.stock_label || (product.in_stock ? 'Tersedia' : 'Stok habis');
        body.append(stock);

        card.append(body);
        list.append(card);
      });
      article.append(list);
    }

    messagesEl.append(article);
    scrollBottom();
    return article;
  };

  const appendTyping = () => {
    const article = document.createElement('article');
    article.className = 'ai-chat-msg is-bot';
    article.setAttribute('aria-label', `${aiName} sedang mengetik`);

    const author = document.createElement('span');
    author.className = 'ai-chat-msg-author';
    author.textContent = aiName;

    const bubble = document.createElement('div');
    bubble.className = 'ai-chat-msg-bubble ai-chat-typing';
    for (let i = 0; i < 3; i += 1) {
      bubble.append(document.createElement('span'));
    }

    article.append(author, bubble);
    messagesEl.append(article);
    scrollBottom();
    return article;
  };

  const setBusy = (busy) => {
    if (sendBtn) sendBtn.disabled = busy;
    if (input) input.disabled = busy;
    promptButtons.forEach(btn => { btn.disabled = busy; });
  };

  const sendMessage = async (rawMessage) => {
    const message = (rawMessage || '').trim();
    if (!message || sendBtn?.disabled) return;

    appendMessage(message, 'user');
    if (input) {
      input.value = '';
      updateCounter();
    }
    setBusy(true);
    const typingEl = appendTyping();

    try {
      const response = await fetch(form.action, {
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
      typingEl.remove();

      if (!response.ok) {
        const errorText = data.errors?.message?.[0] || data.message || 'Maaf, terjadi kendala saat memproses pertanyaan Anda.';
        appendMessage(errorText, 'bot', { isError: true });
      } else {
        appendMessage(data.text || 'Maaf, belum ada balasan dari asisten AI.', 'bot', { products: data.products || [] });
      }
    } catch {
      typingEl.remove();
      appendMessage('Koneksi terputus. Pastikan internet stabil lalu coba lagi.', 'bot', { isError: true });
    } finally {
      setBusy(false);
      input?.focus({ preventScroll: true });
    }
  };

  form.addEventListener('submit', (event) => {
    event.preventDefault();
    sendMessage(input?.value || '');
  });

  input?.addEventListener('input', updateCounter);
  input?.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault();
      sendMessage(input.value || '');
    }
  });

  promptButtons.forEach(btn => {
    btn.addEventListener('click', () => {
      if (btn.disabled) return;
      sendMessage(btn.dataset.aiPrompt || btn.textContent || '');
    });
  });

  resetForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    try {
      const response = await fetch(resetForm.action, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrf,
          'X-Requested-With': 'XMLHttpRequest',
        },
      });
      if (response.ok) {
        window.location.reload();
        return;
      }
    } catch {
      // Fallback to native form submit.
    }
    resetForm.submit();
  });

  updateCounter();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initAiChatPage);
} else {
  initAiChatPage();
}
