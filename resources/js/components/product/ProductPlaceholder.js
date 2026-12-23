const SNEAKER_ICON_PATHS = '<path d="M6 31.5c0-3.2 1.8-6.4 4.2-8.2l3.8-2.8c1.1-.8 2.6-.7 3.5.3l2.2 2.4c1.9 2 4.6 3.1 7.4 3.1h3.5c4.7 0 9.4 1.6 11.4 4.3.7 1 1 2.2 1 3.4H6v-2.5Z" fill="#f7f7f2" stroke="#171717" stroke-width="2" stroke-linejoin="round"/><path d="M6 34h37v2.4a2.6 2.6 0 0 1-2.6 2.6H8.6A2.6 2.6 0 0 1 6 36.4V34Z" fill="#ffea00" stroke="#171717" stroke-width="2" stroke-linejoin="round"/><path d="M21 22.8l3.5-2.6M24.8 25.2l3.3-2.5M29 26.8l2.5-2" stroke="#171717" stroke-width="1.8" stroke-linecap="round"/>';

/**
 * Render an on-brand studio placeholder element when a product photo is missing or fails to load.
 */
export function createProductPlaceholder(kind = 'card', label = 'Foto produk segera hadir') {
  const compact = kind === 'thumbnail';
  const wrap = document.createElement('div');
  wrap.className = 'product-placeholder'
    + (compact ? ' is-compact' : '')
    + (kind === 'detail' || kind === 'zoom' ? ' is-detail' : '');
  wrap.setAttribute('aria-hidden', 'true');

  const badge = document.createElement('span');
  badge.className = 'product-placeholder-badge';
  const size = compact ? 22 : (kind === 'detail' || kind === 'zoom' ? 42 : 34);
  badge.innerHTML = `<svg viewBox="0 0 48 48" width="${size}" height="${size}" fill="none" xmlns="http://www.w3.org/2000/svg">${SNEAKER_ICON_PATHS}</svg>`;
  wrap.append(badge);

  if (!compact) {
    const brand = document.createElement('span');
    brand.className = 'product-placeholder-brand';
    brand.textContent = 'PLANET SHOES';
    const caption = document.createElement('span');
    caption.className = 'product-placeholder-label';
    caption.textContent = label;
    wrap.append(brand, caption);
  }

  return wrap;
}
