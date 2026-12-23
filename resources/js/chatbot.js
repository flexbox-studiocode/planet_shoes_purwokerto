// Floating grounded AI chatbot widget. Status endpoint decides visibility.
export function initChatbot() {
  const widget = document.querySelector('[data-chatbot-widget]');
  if (!widget) return;

  const toggleButtons = widget.querySelectorAll('[data-chatbot-toggle]');
  const panel = widget.querySelector('#chatbot-panel');
  const messagesEl = widget.querySelector('[data-chatbot-messages]');
  const form = widget.querySelector('[data-chatbot-form]');
  const input = widget.querySelector('[data-chatbot-input]');
  const sendBtn = widget.querySelector('[data-chatbot-send]');
  const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  const endpoint = widget.dataset.messageUrl || '/chatbot/message';

  const setOpen = (open) => {
    if (panel) panel.hidden = !open;
    widget.classList.toggle('is-open', open);
    toggleButtons.forEach(b => b.setAttribute('aria-expanded', String(open)));
    if (open) input?.focus({ preventScroll: true });
  };

  toggleButtons.forEach(btn => btn.addEventListener('click', () => setOpen(panel.hidden)));

  const append = (text, who) => {
    if (!messagesEl) return;
    const el = document.createElement('div');
    el.className = `chatbot-bubble chatbot-bubble-${who}`;
    el.textContent = text;
    messagesEl.append(el);
    messagesEl.scrollTop = messagesEl.scrollHeight;
  };

  form?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const message = (input.value || '').trim();
    if (!message || sendBtn?.disabled) return;

    append(message, 'user');
    input.value = '';
    if (sendBtn) sendBtn.disabled = true;

    try {
      const response = await fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': csrf,
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({ message }),
      });
      const data = await response.json().catch(() => ({}));
      append(data.text || 'Maaf, terjadi kendala. Coba lagi.', 'bot');
    } catch {
      append('Maaf, koneksi terputus. Coba lagi.', 'bot');
    } finally {
      if (sendBtn) sendBtn.disabled = false;
      input?.focus({ preventScroll: true });
    }
  });

  // Show the widget only when the chatbot is enabled in admin settings.
  fetch(widget.dataset.statusUrl || '/chatbot/status', {
    credentials: 'same-origin',
    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  })
    .then(r => r.ok ? r.json() : null)
    .then(data => {
      if (data?.enabled) {
        widget.hidden = false;
      }
    })
    .catch(() => {});
}
