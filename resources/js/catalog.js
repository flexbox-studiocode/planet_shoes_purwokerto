// Product data stays empty until the server catalog is connected.
export const products = [];

export const rupiah = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });
export const cartStorageKey = 'planet-shoes:cart:variants';
export const findProduct = (id, catalog = products) => catalog.find(product => product.id === id);
export const cartKey = (id, size) => `${id}:${size}`;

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

export function normalizeProduct(raw) {
  if (!raw || typeof raw !== 'object') return null;
  const variants = Array.isArray(raw.variants) ? raw.variants.filter(v => v && v.is_active !== false) : [];
  const price = toPriceNumber(raw.price ?? raw.starting_price ?? variants[0]?.price);
  const oldPrice = toPriceNumber(raw.oldPrice ?? raw.starting_compare_at_price ?? variants[0]?.compare_at_price);
  const discountPercent = Number.isFinite(raw.discount_percent) ? raw.discount_percent : null;
  const discount = typeof raw.discount === 'string'
    ? raw.discount
    : discountPercent && discountPercent > 0
      ? `−${discountPercent}%`
      : '';
  const sizesFromVariants = variants.map(v => v.size).filter(Boolean);
  const sizes = Array.isArray(raw.sizes) && raw.sizes.length > 0
    ? [...raw.sizes]
    : [...new Set(sizesFromVariants)];
  const swatchesFromVariants = variants.map(v => v.color).filter(c => typeof c === 'string' && /^#[0-9a-f]{3,8}$/i.test(c.trim()));
  const swatches = Array.isArray(raw.swatches) && raw.swatches.length > 0
    ? [...raw.swatches]
    : [...new Set(swatchesFromVariants)];
  const brand = typeof raw.brand === 'string' ? raw.brand : (raw.brand?.name || '');
  const category = typeof raw.category === 'string' ? raw.category : (raw.category?.name || '');
  const id = String(raw.id ?? raw.slug ?? '');
  if (!id) return null;

  return {
    id,
    key: String(raw.key ?? id),
    slug: String(raw.slug ?? id),
    name: String(raw.name ?? ''),
    brand,
    category,
    image: typeof raw.image === 'string' ? raw.image : '',
    imageUrl: resolveProductImageUrl(raw),
    price,
    oldPrice: oldPrice > price ? oldPrice : price,
    discount,
    badgeVariant: raw.badgeVariant === 'tag' ? 'tag' : 'ribbon',
    quickView: Boolean(raw.quickView),
    swatches,
    sizes,
    soldOut: Boolean(raw.soldOut ?? raw.is_sold_out),
    description: typeof raw.description === 'string' ? raw.description : '',
    keywords: typeof raw.keywords === 'string' ? raw.keywords : '',
    isPreview: Boolean(raw.isPreview),
    source: typeof raw.source === 'string' ? raw.source : (raw.isPreview ? 'preview' : 'catalog'),
  };
}

export function resolveCatalogData({ realProducts = null, realError = null, previewProvider = null, context = 'home', filtered = false } = {}) {
  if (realError) {
    return { items: [], source: 'error', isPreview: false, error: realError };
  }
  const normalizedReal = Array.isArray(realProducts)
    ? realProducts.map(normalizeProduct).filter(item => item && !item.isPreview)
    : [];
  if (normalizedReal.length > 0) {
    return { items: normalizedReal, source: 'real', isPreview: false, error: null };
  }
  if (typeof previewProvider === 'function') {
    const previewList = previewProvider({ context, filtered });
    const normalizedPreview = Array.isArray(previewList)
      ? previewList.map(item => normalizeProduct({ ...item, isPreview: true })).filter(Boolean)
      : [];
    if (normalizedPreview.length > 0) {
      return { items: normalizedPreview, source: 'preview', isPreview: true, error: null };
    }
  }
  return { items: [], source: 'empty', isPreview: false, error: null };
}

export function sanitizeCart(value, catalog = products) {
  if (!Array.isArray(value)) return [];
  const merged = new Map();
  for (const item of value) {
    if (!item || typeof item !== 'object') continue;
    const product = findProduct(item.id, catalog);
    if (!product || product.isPreview || product.soldOut || !product.sizes.includes(item.size) || !Number.isSafeInteger(item.quantity) || item.quantity < 1) continue;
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

export function filterProducts({ category = '', brand = '', query = '', minimum = 0, maximum = Infinity, size = '', sort = 'featured' } = {}, catalog = products) {
  const words = query.toLocaleLowerCase('id').trim().split(/\s+/).filter(Boolean);
  const result = catalog.filter(product => {
    const keywords = `${product.name} ${product.brand} ${product.category} ${product.keywords || ''}`.toLocaleLowerCase('id');
    return (!category || product.category === category)
      && (!brand || product.brand === brand)
      && words.every(word => keywords.includes(word))
      && product.price >= minimum && product.price <= maximum
      && (!size || product.sizes.includes(size));
  });
  if (sort === 'low') result.sort((a, b) => a.price - b.price);
  if (sort === 'high') result.sort((a, b) => b.price - a.price);
  return result;
}
