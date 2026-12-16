// TEMPORARY — Isolated client-presentation shopping state. Never shares keys with real cart/orders.
import { FIGMA_PREVIEW_CATALOG_ITEMS } from './catalog.preview.data.js';

export const PREVIEW_CART_STORAGE_KEY = 'planet_shoes_preview_cart_v1';
export const PREVIEW_BUY_NOW_STORAGE_KEY = 'planet_shoes_preview_buy_now_v1';
export const PREVIEW_CHECKOUT_STORAGE_KEY = 'planet_shoes_preview_checkout_v1';

function getDefaultLocal() {
  try {
    return typeof window !== 'undefined' ? window.localStorage : typeof localStorage !== 'undefined' ? localStorage : null;
  } catch {
    return null;
  }
}

function getDefaultSession() {
  try {
    return typeof window !== 'undefined' ? window.sessionStorage : typeof sessionStorage !== 'undefined' ? sessionStorage : null;
  } catch {
    return null;
  }
}

export function findPreviewProduct(idOrSlug) {
  return FIGMA_PREVIEW_CATALOG_ITEMS.find(item => item.id === idOrSlug || item.slug === idOrSlug) || null;
}

export function previewCartKey(productId, size, color = '') {
  return `${productId}:${size}:${color || ''}`;
}

export function getPreviewAvailableStock(product, size) {
  if (!product || product.soldOut) return 0;
  if (!product.sizes?.includes(size)) return 0;
  if (product.sizeStock && Object.hasOwn(product.sizeStock, size)) {
    return Math.max(0, Math.floor(Number(product.sizeStock[size]) || 0));
  }
  return 99;
}

export function sanitizePreviewCart(raw) {
  if (!Array.isArray(raw)) return [];
  const merged = new Map();
  for (const entry of raw) {
    if (!entry || typeof entry !== 'object') continue;
    const product = findPreviewProduct(entry.id || entry.productId);
    if (!product || product.soldOut) continue;
    const size = typeof entry.size === 'string' ? entry.size : '';
    const maxStock = getPreviewAvailableStock(product, size);
    if (maxStock <= 0) continue;
    const qty = Number(entry.quantity);
    if (!Number.isSafeInteger(qty) || qty < 1) continue;
    const color = typeof entry.color === 'string' && entry.color.trim()
      ? entry.color.trim()
      : (product.colorOptions?.[0]?.name || '');
    const key = previewCartKey(product.id, size, color);
    const existing = merged.get(key);
    const nextQty = Math.min(maxStock, (existing?.quantity || 0) + qty);
    merged.set(key, {
      id: product.id,
      slug: product.slug,
      size,
      color,
      quantity: nextQty,
      key,
    });
  }
  return [...merged.values()];
}

export function readPreviewCart(storage = getDefaultLocal()) {
  if (!storage) return [];
  try {
    const raw = JSON.parse(storage.getItem(PREVIEW_CART_STORAGE_KEY) || '[]');
    return sanitizePreviewCart(raw);
  } catch {
    return [];
  }
}

export function writePreviewCart(items, storage = getDefaultLocal()) {
  const clean = sanitizePreviewCart(items);
  if (storage) {
    try {
      storage.setItem(PREVIEW_CART_STORAGE_KEY, JSON.stringify(clean));
    } catch { /* Storage may be restricted */ }
  }
  return clean;
}

export function addToPreviewCart({ productId, size, color = '', quantity = 1 }, storage = getDefaultLocal()) {
  const product = findPreviewProduct(productId);
  if (!product || product.soldOut) return { ok: false, reason: 'sold-out', items: readPreviewCart(storage) };
  const maxStock = getPreviewAvailableStock(product, size);
  if (maxStock <= 0) return { ok: false, reason: 'unavailable-size', items: readPreviewCart(storage) };
  const resolvedColor = color || product.colorOptions?.[0]?.name || '';
  const current = readPreviewCart(storage);
  const key = previewCartKey(product.id, size, resolvedColor);
  const existing = current.find(item => item.key === key);
  const qtyToAdd = Math.max(1, Math.floor(Number(quantity) || 1));
  if (existing) {
    existing.quantity = Math.min(maxStock, existing.quantity + qtyToAdd);
  } else {
    current.push({
      id: product.id,
      slug: product.slug,
      size,
      color: resolvedColor,
      quantity: Math.min(maxStock, qtyToAdd),
      key,
    });
  }
  const saved = writePreviewCart(current, storage);
  return { ok: true, items: saved };
}

export function updatePreviewCartQuantity(key, delta, storage = getDefaultLocal()) {
  const current = readPreviewCart(storage);
  const idx = current.findIndex(item => item.key === key);
  if (idx < 0) return current;
  const item = current[idx];
  const product = findPreviewProduct(item.id);
  const maxStock = getPreviewAvailableStock(product, item.size);
  const nextQty = item.quantity + delta;
  if (nextQty <= 0) {
    current.splice(idx, 1);
  } else {
    item.quantity = Math.min(maxStock || 99, nextQty);
  }
  return writePreviewCart(current, storage);
}

export function removePreviewCartItem(key, storage = getDefaultLocal()) {
  const current = readPreviewCart(storage).filter(item => item.key !== key);
  return writePreviewCart(current, storage);
}

export function clearPreviewCart(storage = getDefaultLocal()) {
  if (storage) {
    try { storage.removeItem(PREVIEW_CART_STORAGE_KEY); } catch { /* Ignore storage error */ }
  }
  return [];
}

export function hydratePreviewLines(rawItems) {
  return sanitizePreviewCart(rawItems).map(item => {
    const product = findPreviewProduct(item.id);
    return {
      ...item,
      name: product.name,
      brand: product.brand,
      category: product.category,
      imageUrl: product.imageUrl,
      price: product.price,
      oldPrice: product.oldPrice,
      maxQuantity: getPreviewAvailableStock(product, item.size) || 99,
      isPreview: true,
    };
  });
}

export function computePreviewTotals(lines) {
  return lines.reduce((sum, line) => {
    sum.quantity += line.quantity;
    sum.retail += line.oldPrice * line.quantity;
    sum.subtotal += line.price * line.quantity;
    sum.discount = sum.retail - sum.subtotal;
    return sum;
  }, { quantity: 0, retail: 0, subtotal: 0, discount: 0 });
}

export function getPreviewCartSummary(storage = getDefaultLocal()) {
  const items = hydratePreviewLines(readPreviewCart(storage));
  return { items, totals: computePreviewTotals(items) };
}

export function setPreviewBuyNow({ productId, size, color = '', quantity = 1 }, session = getDefaultSession()) {
  const product = findPreviewProduct(productId);
  if (!product || product.soldOut) return null;
  const maxStock = getPreviewAvailableStock(product, size);
  if (maxStock <= 0) return null;
  const clean = {
    id: product.id,
    slug: product.slug,
    size,
    color: color || product.colorOptions?.[0]?.name || '',
    quantity: Math.min(maxStock, Math.max(1, Math.floor(Number(quantity) || 1))),
    key: previewCartKey(product.id, size, color || product.colorOptions?.[0]?.name || ''),
  };
  if (session) {
    try { session.setItem(PREVIEW_BUY_NOW_STORAGE_KEY, JSON.stringify(clean)); } catch { /* Ignore */ }
  }
  return clean;
}

export function readPreviewBuyNow(session = getDefaultSession()) {
  if (!session) return [];
  try {
    const raw = JSON.parse(session.getItem(PREVIEW_BUY_NOW_STORAGE_KEY) || 'null');
    if (!raw || typeof raw !== 'object') return [];
    return hydratePreviewLines([raw]);
  } catch {
    return [];
  }
}

export function clearPreviewBuyNow(session = getDefaultSession()) {
  if (session) {
    try { session.removeItem(PREVIEW_BUY_NOW_STORAGE_KEY); } catch { /* Ignore */ }
  }
}

export function readPreviewCheckout(session = getDefaultSession()) {
  if (!session) return {};
  try {
    const parsed = JSON.parse(session.getItem(PREVIEW_CHECKOUT_STORAGE_KEY) || '{}');
    return parsed && typeof parsed === 'object' ? parsed : {};
  } catch {
    return {};
  }
}

export function savePreviewCheckout(state, session = getDefaultSession()) {
  if (!session) return;
  try {
    session.setItem(PREVIEW_CHECKOUT_STORAGE_KEY, JSON.stringify(state || {}));
  } catch { /* Ignore */ }
}

export function clearPreviewCheckout(session = getDefaultSession()) {
  if (session) {
    try { session.removeItem(PREVIEW_CHECKOUT_STORAGE_KEY); } catch { /* Ignore */ }
  }
}

export function createPreviewOrderCode() {
  return 'PS-DEMO-' + String(Date.now()).slice(-6);
}

export function resetAllPreviewShoppingState({ local = getDefaultLocal(), session = getDefaultSession() } = {}) {
  clearPreviewCart(local);
  clearPreviewBuyNow(session);
  clearPreviewCheckout(session);
}
