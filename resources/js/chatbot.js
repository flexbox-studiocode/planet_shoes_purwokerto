// Floating AI chatbot launcher. Clicking redirects directly to /asisten-ai.
export function initChatbot() {
  const widget = document.querySelector('[data-chatbot-widget]');
  if (!widget) return;

  const bubble = widget.querySelector('[data-chatbot-bubble]');
  const dismissBtn = widget.querySelector('[data-chatbot-dismiss]');
  const dot = widget.querySelector('[data-chatbot-dot]');
  const storageKey = 'planet_ai_greeting_dismissed';

  try {
    if (bubble && sessionStorage.getItem(storageKey) === '1') {
      bubble.hidden = true;
    }
  } catch {
    // Ignore restricted storage contexts.
  }

  dismissBtn?.addEventListener('click', (event) => {
    event.preventDefault();
    event.stopPropagation();
    if (bubble) bubble.hidden = true;
    try {
      sessionStorage.setItem(storageKey, '1');
    } catch {
      // Ignore restricted storage contexts.
    }
  });

  // Sync live online status dot & popup visibility with admin settings.
  const statusUrl = widget.dataset.statusUrl || '/chatbot/status';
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
      if (dot) dot.classList.toggle('is-online', Boolean(data.enabled));
    })
    .catch(() => {});
}
