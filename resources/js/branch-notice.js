const FLOATING_SURFACES = [
  '.site-header', '.nav-panel', '.chatbot-widget', '.chatbot-panel', '.ps-notif-toast',
  '#cookie-banner', '#toast', '.mobile-filter-footer',
].join(', ');

export function showBranchNotice(message) {
  document.dispatchEvent(new Event('storefront:branch-notice'));
  const status = document.createElement('div');
  status.className = 'branch-notice';
  status.setAttribute('role', 'status');
  const visual = document.createElement('p');
  visual.className = 'branch-notice-text';
  visual.setAttribute('aria-hidden', 'true');
  const announcement = document.createElement('span');
  announcement.className = 'sr-only';
  status.append(visual, announcement);
  document.body.append(status);
  visual.textContent = message;

  const viewport = window.visualViewport;
  const events = new AbortController();
  const { signal } = events;
  let frame;
  let dwell;
  const lifetime = setTimeout(close, 15000);

  function close() {
    clearTimeout(dwell);
    clearTimeout(lifetime);
    cancelAnimationFrame(frame);
    resize.disconnect();
    changes.disconnect();
    events.abort();
    status.remove();
  }

  function place() {
    frame = null;
    const bounds = status.getBoundingClientRect();
    const padding = getComputedStyle(status);
    const gap = parseFloat(padding.paddingTop);
    const left = bounds.left + parseFloat(padding.paddingLeft);
    const right = bounds.right - parseFloat(padding.paddingRight);
    const top = bounds.top + gap;
    const bottom = bounds.bottom - parseFloat(padding.paddingBottom);
    visual.style.removeProperty('max-width');
    const preferredWidth = visual.getBoundingClientRect().width;
    const obstacles = [...document.querySelectorAll(FLOATING_SURFACES)]
      .filter(el => el.getClientRects().length && getComputedStyle(el).visibility === 'visible')
      .map(el => el.getBoundingClientRect());
    const header = document.querySelector('.site-header')?.getBoundingClientRect();
    const start = Math.max(top, (header?.bottom || 0) + gap);
    if (!document.querySelector('dialog[open], .header-search:not([hidden])')) {
      // Try the natural width, then the narrower lanes beside floating panels.
      const minimumWidth = Math.min(preferredWidth, 9 * parseFloat(getComputedStyle(visual).lineHeight));
      const widths = new Set([preferredWidth]);
      for (const rect of obstacles) {
        widths.add(Math.floor(rect.left - gap - left));
        widths.add(Math.floor(right - rect.right - gap));
      }
      for (const available of [...widths].sort((a, b) => b - a)) {
        if (available < minimumWidth || available > preferredWidth) continue;
        visual.style.maxWidth = `${available}px`;
        const { width, height } = visual.getBoundingClientRect();
        const columns = [(left + right - width) / 2, left, right - width];
        const rows = [start, bottom - height];
        for (const rect of obstacles) {
          columns.push(rect.left - width - gap, rect.right + gap);
          rows.push(rect.bottom + gap, rect.top - height - gap);
        }
        rows.sort((a, b) => a - b);
        for (const y of rows) {
          if (y < start || y + height > bottom) continue;
          for (const x of columns) {
            if (x < left - 0.5 || x + width > right + 0.5) continue;
            const overlaps = obstacles.some(rect => x < rect.right + gap && x + width > rect.left - gap
              && y < rect.bottom + gap && y + height > rect.top - gap);
            if (overlaps) continue;
            visual.style.left = `${x - bounds.left}px`;
            visual.style.top = `${y - bounds.top}px`;
            status.dataset.placed = '';
            dwell ??= setTimeout(close, 5000);
            return;
          }
        }
      }
    }
    delete status.dataset.placed;
    clearTimeout(dwell);
    dwell = undefined;
  }

  function schedule() {
    frame ??= requestAnimationFrame(place);
  }

  function syncViewport() {
    const width = viewport?.width ?? document.documentElement.clientWidth;
    const height = viewport?.height ?? document.documentElement.clientHeight;
    status.style.inset = `${viewport?.offsetTop ?? 0}px auto auto ${viewport?.offsetLeft ?? 0}px`;
    status.style.width = `${width}px`;
    status.style.height = `${height}px`;
    schedule();
  }

  const resize = new ResizeObserver(schedule);
  document.querySelectorAll(FLOATING_SURFACES).forEach(el => resize.observe(el));
  const changes = new MutationObserver(schedule);
  for (const el of document.querySelectorAll(`${FLOATING_SURFACES}, dialog, .header-search`)) {
    changes.observe(el, { attributes: true, attributeFilter: ['hidden', 'open', 'class'] });
  }
  window.addEventListener('scroll', schedule, { signal, passive: true });
  window.addEventListener('resize', syncViewport, { signal });
  window.addEventListener('pagehide', close, { signal, once: true });
  viewport?.addEventListener('resize', syncViewport, { signal });
  viewport?.addEventListener('scroll', syncViewport, { signal });
  document.addEventListener('storefront:branch-notice', close, { signal, once: true });
  syncViewport();
  requestAnimationFrame(() => { announcement.textContent = message; });
}
