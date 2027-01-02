/**
 * Accessible, responsive client-side pagination bar for catalog & brand grids.
 */
export function renderPagination(container, {
  page = 1,
  totalPages = 1,
  totalItems = 0,
  perPage = 24,
  onPageChange = null,
} = {}) {
  if (!container) return;
  if (totalPages <= 1 || totalItems <= perPage) {
    container.replaceChildren();
    container.hidden = true;
    return;
  }

  const current = Math.max(1, Math.min(page, totalPages));
  const fragment = document.createDocumentFragment();

  const addButton = (label, targetPage, { disabled = false, active = false, ariaLabel = null } = {}) => {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'catalog-page-btn' + (active ? ' is-active' : '');
    btn.textContent = label;
    if (ariaLabel) btn.setAttribute('aria-label', ariaLabel);
    if (active) btn.setAttribute('aria-current', 'page');
    btn.disabled = disabled || active;
    if (!disabled && !active) {
      btn.addEventListener('click', () => onPageChange?.(targetPage));
    }
    fragment.append(btn);
  };

  const addEllipsis = () => {
    const span = document.createElement('span');
    span.className = 'catalog-page-ellipsis';
    span.setAttribute('aria-hidden', 'true');
    span.textContent = '…';
    fragment.append(span);
  };

  addButton('‹ Sebelumnya', current - 1, {
    disabled: current <= 1,
    ariaLabel: 'Halaman sebelumnya',
  });

  const pages = new Set([1, totalPages]);
  for (let p = Math.max(1, current - 1); p <= Math.min(totalPages, current + 1); p++) {
    pages.add(p);
  }
  const sorted = [...pages].sort((a, b) => a - b);

  let prev = 0;
  for (const p of sorted) {
    if (prev && p - prev > 1) addEllipsis();
    addButton(String(p), p, { active: p === current, ariaLabel: 'Halaman ' + p });
    prev = p;
  }

  addButton('Selanjutnya ›', current + 1, {
    disabled: current >= totalPages,
    ariaLabel: 'Halaman selanjutnya',
  });

  const summary = document.createElement('span');
  summary.className = 'catalog-page-summary';
  summary.textContent = `Halaman ${current} dari ${totalPages}`;
  fragment.append(summary);

  container.replaceChildren(fragment);
  container.hidden = false;
}
