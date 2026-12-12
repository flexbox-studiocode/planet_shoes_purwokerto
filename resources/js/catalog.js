// Product data stays empty until the server catalog is connected.
export const products = [];

export const rupiah = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });
export const cartStorageKey = 'planet-shoes:cart:variants';
export const findProduct = (id, catalog = products) => catalog.find(product => product.id === id);
export const cartKey = (id, size) => `${id}:${size}`;

export function sanitizeCart(value, catalog = products) {
  if (!Array.isArray(value)) return [];
  const merged = new Map();
  for (const item of value) {
    if (!item || typeof item !== 'object') continue;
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
