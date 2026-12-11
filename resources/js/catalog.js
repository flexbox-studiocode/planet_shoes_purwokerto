export const products = [
  { id: 'morelia', name: 'Morelia Neo IV Beta', brand: 'Mizuno', category: 'Sepak Bola', image: '7152d6f46c9aeab5.png', price: 1610000, oldPrice: 2300000, discount: '-30%', swatches: ['#171717', '#f1f1f1', '#30a854', '#e62e2e', '#1a32da'], sizes: ['38', '39', '40', '41', '42', '43', '44'], description: 'Pilihan sepatu sepak bola dari koleksi contoh Planet Shoes. Hubungi toko untuk memastikan material, ukuran, dan ketersediaan produk.' },
  { id: 'zen', name: 'KANKY Zen', brand: 'Kanky', category: 'Running', image: '713b9095e664ca42.png', price: 288800, oldPrice: 368800, discount: '-22%', swatches: ['#171717', '#f1f1f1', '#263cb6'], sizes: ['38', '39', '40', '41', '42', '43', '44'], description: 'Jelajahi pilihan running dari koleksi contoh Planet Shoes. Ukuran dan ketersediaan akan mengikuti data toko setelah katalog terhubung.' },
  { id: 'kogyuku', name: 'KANKY Story Kogyuku All Black', brand: 'Kanky', category: 'Lifestyle', image: '14d14f2678ff9b79.png', price: 238800, oldPrice: 345800, soldOut: true, swatches: ['#171717', '#f1f1f1', '#263cb6'], sizes: ['38', '39', '40', '41', '42', '43', '44'], description: 'Sepatu lifestyle dari koleksi contoh. Produk ini menampilkan kondisi stok habis untuk memperlihatkan alur katalog.' },
  { id: 'spark', name: 'Spark FB Ball', brand: 'Ortuseight', category: 'Aksesoris', image: '21b863431677db48.png', price: 159200, oldPrice: 199000, discount: '-20%', swatches: ['#171717', '#f1f1f1', '#263cb6'], sizes: ['One size'], description: 'Perlengkapan olahraga dari koleksi contoh. Spesifikasi lengkap akan tersedia bersama data katalog toko.' },
];

export const rupiah = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });
export const cartStorageKey = 'planet-shoes:cart:variants';
export const findProduct = id => products.find(product => product.id === id);
export const cartKey = (id, size) => `${id}:${size}`;

export function sanitizeCart(value) {
  if (!Array.isArray(value)) return [];
  const merged = new Map();
  for (const item of value) {
    if (!item || typeof item !== 'object') continue;
    const product = findProduct(item.id);
    if (!product || product.soldOut || !product.sizes.includes(item.size) || !Number.isSafeInteger(item.quantity) || item.quantity < 1) continue;
    const key = cartKey(item.id, item.size);
    const quantity = Math.min(99, (merged.get(key)?.quantity || 0) + item.quantity);
    merged.set(key, { id: item.id, size: item.size, quantity });
  }
  return [...merged.values()];
}

export function cartTotals(cart) {
  const valid = sanitizeCart(cart);
  return valid.reduce((sum, item) => {
    const product = findProduct(item.id);
    sum.quantity += item.quantity;
    sum.retail += product.oldPrice * item.quantity;
    sum.subtotal += product.price * item.quantity;
    sum.discount = sum.retail - sum.subtotal;
    return sum;
  }, { quantity: 0, retail: 0, subtotal: 0, discount: 0 });
}

export function filterProducts({ category = '', brand = '', query = '', minimum = 0, maximum = Infinity, size = '', sort = 'featured' } = {}) {
  const words = query.toLocaleLowerCase('id').trim().split(/\s+/).filter(Boolean);
  const result = products.filter(product => {
    const keywords = `${product.name} ${product.brand} ${product.category} ${product.id === 'spark' ? 'bola' : 'sepatu'}`.toLocaleLowerCase('id');
    return (!category || product.category === category || (category === 'Bola' && product.id === 'spark'))
      && (!brand || product.brand === brand)
      && words.every(word => keywords.includes(word))
      && product.price >= minimum && product.price <= maximum
      && (!size || product.sizes.includes(size));
  });
  if (sort === 'low') result.sort((a, b) => a.price - b.price);
  if (sort === 'high') result.sort((a, b) => b.price - a.price);
  return result;
}
