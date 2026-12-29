/**
 * In-app Customer Notification Center (bell dropdown, read state, and one-shot auto toast).
 */
export function initCustomerNotifications() {
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

  // 1. Auto-toast: mark seen once rendered, dismiss on close or after timeout.
  const toast = document.querySelector('[data-notif-toast]');
  if (toast) {
    const seenUrl = toast.getAttribute('data-toast-seen-url');
    const closeBtn = toast.querySelector('[data-notif-toast-close]');
    let dismissed = false;

    const dismiss = () => {
      if (dismissed) return;
      dismissed = true;
      toast.hidden = true;
    };

    if (seenUrl) {
      fetch(seenUrl, {
        method: 'POST',
        headers: {
          'Accept': 'application/json',
          'X-CSRF-TOKEN': csrf(),
          'X-Requested-With': 'XMLHttpRequest',
        },
        keepalive: true,
      }).catch(() => {});
    }

    closeBtn?.addEventListener('click', dismiss);
    setTimeout(dismiss, 7500);
  }

  // 2. Notification Bell Dropdown
  const trigger = document.getElementById('open-notifications');
  const panel = document.getElementById('header-notifications-menu');
  const badge = document.getElementById('notif-unread-badge');
  if (!trigger || !panel) return;

  const updateBadge = (count) => {
    const next = Math.max(0, Number(count) || 0);
    if (!badge) return;
    badge.textContent = next > 99 ? '99+' : String(next);
    badge.hidden = next === 0;
  };

  const closePanel = () => {
    if (panel.hidden) return;
    panel.hidden = true;
    trigger.setAttribute('aria-expanded', 'false');
  };

  const openPanel = () => {
    const activeToast = document.querySelector('[data-notif-toast]');
    if (activeToast) activeToast.hidden = true;
    document.dispatchEvent(new CustomEvent('navigation:close-panels'));
    document.dispatchEvent(new CustomEvent('navigation:panel-opened', { detail: { source: 'notifications' } }));
    panel.hidden = false;
    trigger.setAttribute('aria-expanded', 'true');
  };

  trigger.addEventListener('click', (event) => {
    event.stopPropagation();
    if (panel.hidden) openPanel();
    else closePanel();
  });

  document.addEventListener('navigation:panel-opened', (event) => {
    if (event.detail?.source !== 'notifications') {
      closePanel();
    }
  });

  document.addEventListener('click', (event) => {
    if (!panel.hidden && !event.target.closest('[data-notif-dropdown]')) {
      closePanel();
    }
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !panel.hidden) {
      closePanel();
      trigger.focus();
    }
  });

  // Mark individual notification as read when clicked
  panel.addEventListener('click', (event) => {
    const link = event.target.closest('[data-notif-read-url]');
    if (!link) return;
    const readUrl = link.getAttribute('data-notif-read-url');
    const item = link.closest('.notif-item');
    if (readUrl && item?.classList.contains('is-unread')) {
      item.classList.remove('is-unread');
      item.querySelector('.notif-unread-dot')?.remove();
      const current = Number(badge?.textContent || 0);
      if (Number.isFinite(current) && current > 0) updateBadge(current - 1);

      fetch(readUrl, {
        method: 'POST',
        headers: {
          'Accept': 'application/json',
          'X-CSRF-TOKEN': csrf(),
          'X-Requested-With': 'XMLHttpRequest',
        },
        keepalive: true,
      }).catch(() => {});
    }
  });

  // Mark all notifications as read
  const readAllBtn = panel.querySelector('[data-notif-read-all]');
  readAllBtn?.addEventListener('click', async () => {
    const url = readAllBtn.getAttribute('data-notif-read-all');
    if (!url) return;
    try {
      const res = await fetch(url, {
        method: 'POST',
        headers: {
          'Accept': 'application/json',
          'X-CSRF-TOKEN': csrf(),
          'X-Requested-With': 'XMLHttpRequest',
        },
      });
      if (res.ok) {
        panel.querySelectorAll('.notif-item.is-unread').forEach((el) => {
          el.classList.remove('is-unread');
          el.querySelector('.notif-unread-dot')?.remove();
        });
        updateBadge(0);
        readAllBtn.hidden = true;
      }
    } catch {}
  });
}
