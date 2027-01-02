// Product data stays empty until the server catalog is connected.
export const products = [];

export const rupiah = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });
export const cartStorageKey = 'planet-shoes:cart:variants';
export const findProduct = (id, catalog = products) => catalog.find(product => product.id === id);
export const cartKey = (id, size) => `${id}:${size}`;

export const LEGACY_PREVIEW_STORAGE_KEYS = {
  local: ['planet_shoes_preview_cart_v1'],
  session: ['planet_shoes_preview_buy_now_v1', 'planet_shoes_preview_checkout_v1'],
};

/**
 * Remove only obsolete temporary preview storage keys and legacy `preview-*` cart items
 * without touching genuine cart records, branch preference, language, or auth state.
 */
export function cleanupLegacyPreviewStorage({ local, session } = {}) {
  const localStore = local === undefined
    ? (typeof localStorage !== 'undefined' ? localStorage : null)
    : local;
  const sessionStore = session === undefined
    ? (typeof sessionStorage !== 'undefined' ? sessionStorage : null)
    : session;

  if (localStore) {
    for (const key of LEGACY_PREVIEW_STORAGE_KEYS.local) {
      try { localStore.removeItem(key); } catch { /* Storage may be restricted. */ }
    }
    try {
      const rawCart = localStore.getItem(cartStorageKey);
      if (rawCart) {
        const parsed = JSON.parse(rawCart);
        if (Array.isArray(parsed) && parsed.some(item => String(item?.id || '').startsWith('preview-'))) {
          const cleaned = parsed.filter(item => !String(item?.id || '').startsWith('preview-'));
          if (cleaned.length > 0) localStore.setItem(cartStorageKey, JSON.stringify(cleaned));
          else localStore.removeItem(cartStorageKey);
        }
      }
    } catch { /* Leave malformed or restricted storage untouched. */ }
  }

  if (sessionStore) {
    for (const key of LEGACY_PREVIEW_STORAGE_KEYS.session) {
      try { sessionStore.removeItem(key); } catch { /* Storage may be restricted. */ }
    }
  }
}

function toPriceNumber(value) {
  if (typeof value === 'number' && Number.isFinite(value)) return value;
  if (typeof value === 'string' && value.trim() !== '') {
    const parsed = Number(value);
    if (Number.isFinite(parsed)) return parsed;
  }
  return 0;
}

function resolveProductImageUrl(raw) {
  if (typeof raw.imageUrl === 'string' && raw.imageUrl.trim() !== '') return raw.imageUrl;
  const primary = typeof raw.primary_image === 'string' && raw.primary_image.trim() !== ''
    ? raw.primary_image.trim()
    : '';
  if (primary) {
    if (/^(?:https?:)?\/\//.test(primary) || primary.startsWith('/')) return primary;
    return '/storage/' + primary.replace(/^\/+/, '');
  }
  return '';
}

function resolveColorOptions(raw, variants, swatches) {
  if (Array.isArray(raw.colorOptions) && raw.colorOptions.length > 0) {
    return raw.colorOptions
      .filter(opt => opt && typeof opt === 'object' && typeof opt.name === 'string' && opt.name.trim() !== '')
      .map(opt => ({
        name: opt.name.trim(),
        hex: typeof opt.hex === 'string' && /^#[0-9a-f]{3,8}$/i.test(opt.hex.trim()) ? opt.hex.trim() : '',
        swatches: Array.isArray(opt.swatches) ? opt.swatches.filter(hex => /^#[0-9a-f]{3}(?:[0-9a-f]{3})?$/i.test(hex)) : [],
      }));
  }
  const fromVariants = [];
  const seen = new Set();
  for (const variant of variants) {
    const candidate = variant.color_hex || variant.color;
    const hex = typeof candidate === 'string' && /^#[0-9a-f]{3,8}$/i.test(candidate.trim()) ? candidate.trim() : '';
    const name = typeof variant.color_name === 'string' && variant.color_name.trim() !== '' ? variant.color_name.trim() : String(variant.color || '').trim();
    if (!name || seen.has(name.toLowerCase())) continue;
    seen.add(name.toLowerCase());
    fromVariants.push({ name, hex, swatches: Array.isArray(variant.color_swatches) ? variant.color_swatches.filter(hex => /^#[0-9a-f]{3}(?:[0-9a-f]{3})?$/i.test(hex)) : [] });
  }
  if (fromVariants.length > 0) return fromVariants;
  if (typeof raw.colorName === 'string' && raw.colorName.trim() !== '') {
    return [{ name: raw.colorName.trim(), hex: swatches[0] || '#171717' }];
  }
  return swatches.map((hex, index) => ({ name: `Varian ${index + 1}`, hex }));
}

function resolveSizeStock(raw, variants, sizes, soldOut) {
  if (soldOut) {
    return Object.fromEntries(sizes.map(size => [size, 0]));
  }
  if (raw.sizeStock && typeof raw.sizeStock === 'object' && !Array.isArray(raw.sizeStock)) {
    const mapped = {};
    for (const size of sizes) {
      const val = raw.sizeStock[size];
      mapped[size] = Number.isFinite(Number(val)) ? Math.max(0, Math.floor(Number(val))) : 0;
    }
    return mapped;
  }
  if (variants.some(v => Number.isFinite(Number(v.stock ?? v.quantity ?? v.inventory?.quantity_on_hand)))) {
    const mapped = {};
    for (const variant of variants) {
      if (!variant.size) continue;
      const qty = Math.max(0, Math.floor(Number(variant.stock ?? variant.quantity ?? variant.inventory?.quantity_on_hand ?? 0)));
      mapped[variant.size] = (mapped[variant.size] || 0) + qty;
    }
    for (const size of sizes) {
      if (!Object.hasOwn(mapped, size)) mapped[size] = 0;
    }
    return mapped;
  }
  return null;
}

export function normalizeProduct(raw) {
  if (!raw || typeof raw !== 'object') return null;
  const variants = Array.isArray(raw.variants)
    ? raw.variants.filter(v => v && v.is_active !== false)
      .sort((a, b) => (Number(a.sort_order) || 0) - (Number(b.sort_order) || 0))
    : [];
  const firstVariant = variants.reduce((lowest, variant) => !lowest || Number(variant.price) < Number(lowest.price) ? variant : lowest, null);
  const price = toPriceNumber(raw.price ?? raw.starting_price ?? firstVariant?.price);
  const oldPrice = toPriceNumber(raw.oldPrice ?? raw.starting_compare_at_price ?? firstVariant?.compare_at_price);
  const discountPercent = Number.isFinite(raw.discount_percent) ? raw.discount_percent : (oldPrice > price && oldPrice > 0 ? Math.floor((oldPrice - price) / oldPrice * 100) : null);
  const discount = typeof raw.discount === 'string'
    ? raw.discount
    : discountPercent && discountPercent > 0
      ? `−${discountPercent}%`
      : '';
  const sizesFromVariants = variants.map(v => v.size).filter(Boolean);
  const sizes = Array.isArray(raw.sizes) && raw.sizes.length > 0
    ? [...raw.sizes]
    : [...new Set(sizesFromVariants)];
  const swatchesFromVariants = variants.map(v => v.color_hex || v.color).filter(c => typeof c === 'string' && /^#[0-9a-f]{3,8}$/i.test(c.trim()));
  const swatches = Array.isArray(raw.swatches) && raw.swatches.length > 0
    ? [...raw.swatches]
    : [...new Set(swatchesFromVariants)];
  const brand = typeof raw.brand === 'string' ? raw.brand : (raw.brand?.name || '');
  const category = typeof raw.category === 'string' ? raw.category : (raw.category?.name || '');
  const id = String(raw.id ?? raw.slug ?? '');
  if (!id) return null;
  const hasInventory = variants.length > 0 && variants.every(v => Object.hasOwn(v, 'inventory'));
  const soldOut = Boolean(raw.soldOut ?? raw.is_sold_out ?? (hasInventory && variants.every(v => Number(v.inventory?.quantity_on_hand ?? 0) < 1)));
  const colorOptions = resolveColorOptions(raw, variants, swatches);
  const sizeStock = resolveSizeStock(raw, variants, sizes, soldOut);

  return {
    id,
    key: String(raw.key ?? id),
    slug: String(raw.slug ?? id),
    sku: String(raw.sku ?? raw.code ?? firstVariant?.sku ?? ''),
    name: String(raw.name ?? ''),
    brand,
    category,
    brandSlug: raw.brand?.slug || raw.brandSlug || '',
    categorySlug: raw.category?.slug || raw.categorySlug || '',
    image: typeof raw.image === 'string' ? raw.image : '',
    imageUrl: resolveProductImageUrl(raw),
    storefrontUrl: typeof raw.storefront_url === 'string' && raw.storefront_url.startsWith('/produk/') ? raw.storefront_url : '',
    storefrontImage: raw.storefront_image || null,
    storefrontImages: Array.isArray(raw.storefront_images) && raw.storefront_images.length > 0
      ? raw.storefront_images
        .filter(item => item && (item.src || item.original || item.thumbnail))
        .map(item => ({
          id: item.id ?? null,
          color: String(item.color || '').trim(),
          src: String(item.src || item.original || ''),
          thumbnail: String(item.thumbnail || item.src || item.original || ''),
          original: String(item.original || item.src || ''),
          srcset: String(item.srcset || ''),
          width: Number.isFinite(Number(item.width)) ? Number(item.width) : null,
          height: Number.isFinite(Number(item.height)) ? Number(item.height) : null,
          alt: String(item.alt || raw.name || ''),
          isPrimary: Boolean(item.is_primary ?? item.isPrimary),
        }))
      : (raw.storefront_image?.src || raw.storefront_image?.original
        ? [{
          id: null,
          src: String(raw.storefront_image.src || raw.storefront_image.original || ''),
          thumbnail: String(raw.storefront_image.thumbnail || raw.storefront_image.src || raw.storefront_image.original || ''),
          original: String(raw.storefront_image.original || raw.storefront_image.src || ''),
          srcset: String(raw.storefront_image.srcset || ''),
          width: Number.isFinite(Number(raw.storefront_image.width)) ? Number(raw.storefront_image.width) : null,
          height: Number.isFinite(Number(raw.storefront_image.height)) ? Number(raw.storefront_image.height) : null,
          alt: String(raw.storefront_image.alt || raw.name || ''),
          isPrimary: true,
        }]
        : []),
    price,
    oldPrice: oldPrice > price ? oldPrice : price,
    discount,
    badgeVariant: raw.badgeVariant === 'tag' ? 'tag' : 'ribbon',
    quickView: Boolean(raw.quickView ?? (raw.storefront_image?.src || resolveProductImageUrl(raw))),
    swatches,
    colorOptions,
    sizes,
    sizeStock,
    variants: variants.map(variant => ({ ...variant, stock: variant.inventory?.quantity_on_hand ?? variant.stock ?? variant.quantity ?? 0 })),
    createdAt: String(raw.created_at ?? raw.createdAt ?? ''),
    soldUnits: Number(raw.sold_units ?? raw.soldUnits ?? 0),
    rating: Number(raw.rating_average ?? raw.rating) >= 1 && Number(raw.rating_average ?? raw.rating) <= 5
      ? Number(raw.rating_average ?? raw.rating) : null,
    soldOut,
    description: typeof raw.description === 'string' ? raw.description : '',
    descriptionBlocks: Array.isArray(raw.description_blocks) ? raw.description_blocks : [],
    details: typeof raw.details === 'string' ? raw.details : '',
    shippingNote: typeof raw.shippingNote === 'string' ? raw.shippingNote : '',
    keywords: typeof raw.keywords === 'string' ? raw.keywords : '',
    source: typeof raw.source === 'string' && raw.source !== 'preview' ? raw.source : 'catalog',
  };
}

export function resolveCatalogData({ realProducts = null, realError = null } = {}) {
  if (realError) {
    return { items: [], source: 'error', error: realError };
  }
  const normalizedReal = Array.isArray(realProducts)
    ? realProducts.map(normalizeProduct).filter(Boolean)
    : [];
  if (normalizedReal.length > 0) {
    return { items: normalizedReal, source: 'real', error: null };
  }
  return { items: [], source: 'empty', error: null };
}

export function sanitizeCart(value, catalog = products) {
  if (!Array.isArray(value)) return [];
  const merged = new Map();
  for (const item of value) {
    if (!item || typeof item !== 'object') continue;
    if (String(item.id || '').startsWith('preview-')) continue;
    const product = findProduct(item.id, catalog);
    if (!product || product.soldOut || !product.sizes.includes(item.size) || !Number.isSafeInteger(item.quantity) || item.quantity < 1) continue;
    const key = cartKey(item.id, item.size);
    const quantity = Math.min(99, (merged.get(key)?.quantity || 0) + item.quantity);
    merged.set(key, { id: item.id, size: item.size, quantity });
  }
  return [...merged.values()];
}

export function cartTotals(cart, catalog = products) {
  const valid = sanitizeCart(cart, catalog);
  return valid.reduce((sum, item) => {
    const product = findProduct(item.id, catalog);
    sum.quantity += item.quantity;
    sum.retail += product.oldPrice * item.quantity;
    sum.subtotal += product.price * item.quantity;
    sum.discount = sum.retail - sum.subtotal;
    return sum;
  }, { quantity: 0, retail: 0, subtotal: 0, discount: 0 });
}

export function matchesCategoryFilter(productCategory, filterCategory) {
  if (!filterCategory) return true;
  const prod = String(productCategory || '').trim().toLowerCase();
  const filt = String(filterCategory || '').trim().toLowerCase();
  if (!prod) return false;
  if (prod === filt) return true;
  if (filt === 'lifestyle') return prod.includes('lifestyle');
  if (filt === 'running') return prod.includes('running') || prod.includes('trail');
  if (filt === 'aksesoris') return prod.includes('aksesoris') || prod.includes('kaos kaki') || prod.includes('tas') || prod.includes('sarung') || prod.includes('deker') || prod.includes('insole') || prod.includes('tali') || prod.includes('perawatan') || prod === 'bola' || prod.startsWith('bola ');
  if (filt === 'sepak bola') return prod.includes('sepatu bola') || prod.includes('sepak bola');
  if (filt === 'futsal') return prod.includes('futsal');
  if (filt === 'mini soccer') return prod.includes('minisoccer') || prod.includes('mini soccer');
  if (filt === 'voli') return prod.includes('voli') || prod.includes('voly');
  if (filt === 'basket') return prod.includes('basket');
  return false;
}

export function filterProducts({ category = '', brand = '', query = '', minimum = 0, maximum = Infinity, size = '', color = '', sort = 'featured' } = {}, catalog = products) {
  const words = query.toLocaleLowerCase('id').trim().split(/\s+/).filter(Boolean);
  const result = catalog.filter(product => {
    const colorNames = (product.colorOptions || []).map(option => option.name);
    const keywords = `${product.name} ${product.brand} ${product.category} ${product.keywords || ''} ${colorNames.join(' ')}`.toLocaleLowerCase('id');
    return matchesCategoryFilter(product.category, category)
      && (!brand || product.brand === brand)
      && words.every(word => keywords.includes(word))
      && product.price >= minimum && product.price <= maximum
      && (!size || product.sizes.includes(size))
      && (!color || colorNames.includes(color))
      && (!(size && color && product.variants?.length) || product.variants.some(variant =>
        String(variant.size) === String(size) && String(variant.color_name || variant.color || '') === color));
  });
  if (sort === 'low') result.sort((a, b) => a.price - b.price);
  if (sort === 'high') result.sort((a, b) => b.price - a.price);
  if (sort === 'newest') result.sort((a, b) => String(b.createdAt || '').localeCompare(String(a.createdAt || '')));
  if (sort === 'popular') result.sort((a, b) => (b.soldUnits || 0) - (a.soldUnits || 0));
  if (sort === 'discount') {
    const discount = product => product.oldPrice > product.price ? (product.oldPrice - product.price) / product.oldPrice : 0;
    result.sort((a, b) => discount(b) - discount(a));
  }
  return result;
}
