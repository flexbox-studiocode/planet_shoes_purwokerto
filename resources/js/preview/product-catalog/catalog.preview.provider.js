// TEMPORARY — Isolated preview adapter. Safe to delete when real backend catalog is connected.
import { isProductCatalogPreviewEnabled } from './catalog.preview.config.js';
import { FIGMA_HOMEPAGE_PREVIEW_SHOWCASE, FIGMA_PREVIEW_CATALOG_ITEMS } from './catalog.preview.data.js';

export function getPreviewCatalogProducts({ context = 'home', filtered = false } = {}, { enabled = isProductCatalogPreviewEnabled() } = {}) {
  if (!enabled) return [];
  if (context === 'home' && !filtered) {
    return FIGMA_HOMEPAGE_PREVIEW_SHOWCASE.map(item => ({ ...item, isPreview: true }));
  }
  return FIGMA_PREVIEW_CATALOG_ITEMS.map(item => ({ ...item, isPreview: true }));
}

export function openPreviewQuickView(product, { dialog, previewEl, openDialog, formatPrice, trigger } = {}) {
  if (!product || !dialog || !previewEl || typeof openDialog !== 'function') return;

  const img = document.createElement('img');
  img.src = product.imageUrl;
  img.alt = product.name;
  img.decoding = 'async';
  img.classList.add('is-loaded');

  const meta = document.createElement('div');
  meta.className = 'photo-preview-meta';

  const brand = document.createElement('p');
  brand.className = 'photo-preview-brand';
  brand.textContent = [product.brand, product.category].filter(Boolean).join(' · ');

  const title = document.createElement('h3');
  title.className = 'photo-preview-title';
  title.textContent = product.name;

  const priceRow = document.createElement('p');
  priceRow.className = 'photo-preview-price';
  if (typeof formatPrice === 'function') {
    if (product.oldPrice > product.price) {
      const oldEl = document.createElement('del');
      oldEl.textContent = formatPrice(product.oldPrice);
      priceRow.append(oldEl);
    }
    const nowEl = document.createElement('strong');
    nowEl.textContent = formatPrice(product.price);
    priceRow.append(nowEl);
  }

  const desc = document.createElement('p');
  desc.className = 'photo-preview-desc';
  desc.textContent = product.description || '';

  const note = document.createElement('p');
  note.className = 'photo-preview-note';
  note.textContent = 'Pratinjau presentasi dari desain Figma. Produk ini bukan inventaris aktif dan tidak dapat dipesan.';

  meta.append(brand, title, priceRow, desc, note);
  previewEl.classList.add('is-product-preview');
  previewEl.replaceChildren(img, meta);

  const onClose = () => {
    previewEl.classList.remove('is-product-preview');
    dialog.removeEventListener('close', onClose);
  };
  dialog.addEventListener('close', onClose);
  openDialog(dialog, trigger || null);
}

export function handlePreviewProductAction(product, action, { toast } = {}) {
  if (!product || product.soldOut) return;
  const label = action === 'buy' ? 'Beli Sekarang' : 'Tambah Keranjang';
  toast?.(`Pratinjau presentasi (${label}): ${product.name} belum terhubung ke database.`);
}
