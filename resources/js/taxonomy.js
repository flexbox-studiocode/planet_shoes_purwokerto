// Navigation options supplied in Daftar_Brand_&_kategori.xlsx.
// The workbook lists brands and categories separately; these are filters,
// not claims that every brand has products in every category.
export const brandNames = [
  'ACME', 'Adidas', 'Air Pro', 'Ardiles', 'Asics', 'ASIS', 'Avo', 'Ayres',
  'Desle', 'Diego', 'Eagle', 'FAT', 'Fixch', 'FOX', 'Gavrill', 'GG', 'Gumi',
  'Hundred', 'Jonas', 'KANKY', 'Karge', 'Li-Ning', 'Lycan', 'Mikasa', 'Mills',
  'Mizuno', 'MOLTEN', 'Nike', 'Nineten', 'Ortuseight', 'PGS', 'Piero', 'Pinto',
  'PS', 'PS Apparel', 'Puma', 'Recoir', 'Reush', 'SAIFEINU', 'Specs', 'Speed',
  'Tecra', 'TKB', 'Unerd', 'VEGETO', 'Volt Alva', 'Vpan', 'WHITAKER', 'Yonex',
];

export const categoryGroups = [
  { name: 'Sepatu', categories: [
    { label: 'Sepatu Voli', value: 'Voli', source: 'SEPATU VOLY' },
    { label: 'Sepatu Trail Run', value: 'Trail Run', source: 'SEPATU TRAIL RUN' },
    { label: 'Sepatu Tennis', value: 'Tennis', source: 'SEPATU TENNIS' },
    { label: 'Sepatu Spike', value: 'Spike', source: 'SEPATU SPIKE' },
    { label: 'Sepatu Running', value: 'Running', source: 'SEPATU RUNNING' },
    { label: 'Sepatu Padel', value: 'Padel', source: 'SEPATU PADEL' },
    { label: 'Sepatu Minisoccer', value: 'Mini Soccer', source: 'SEPATU MINISOCCER' },
    { label: 'Sepatu Hyrox', value: 'Hyrox', source: 'SEPATU HYROX' },
    { label: 'Sepatu Lifestyle', value: 'Lifestyle', source: 'SEPATU LIFESTYLE' },
    { label: 'Sepatu Futsal', value: 'Futsal', source: 'SEPATU FUTSAL' },
    { label: 'Sepatu Bola', value: 'Sepak Bola', source: 'SEPATU BOLA' },
    { label: 'Sepatu Basket', value: 'Basket', source: 'SEPATU BASKET' },
    { label: 'Sepatu Badminton', value: 'Badminton', source: 'SEPATU BADMINTON' },
  ] },
  { name: 'Apparel', categories: [
    { label: 'T-shirt', value: 'T-Shirt', source: 'T-SHIRT' },
    { label: 'Jersey', value: 'Jersey', source: 'JERSEY' },
    { label: 'Jaket', value: 'Jaket', source: 'JAKET' },
    { label: 'Celana', value: 'Celana', source: 'CELANA' },
    { label: 'Kaos Kaki', value: 'Kaos Kaki', source: 'KAOS KAKI' },
  ] },
  { name: 'Perlengkapan', categories: [
    { label: 'Tas', value: 'Tas', source: 'TAS' },
    { label: 'Sarung Tangan', value: 'Sarung Tangan', source: 'SARUNG TANGAN' },
    { label: 'Sandal', value: 'Sandal', source: 'SANDAL' },
    { label: 'Bola', value: 'Bola', source: 'BOLA' },
    { label: 'Aksesoris', value: 'Aksesoris', source: 'AKSESORIS' },
  ] },
];

export const navigationCategories = categoryGroups.flatMap(group => group.categories);

// A customer-facing grouping; catalog filter values remain the canonical ones.
export function shoppingCategoryGroups() {
  const footwearOrder = ['Running', 'Futsal', 'Sepak Bola', 'Lifestyle', 'Mini Soccer', 'Voli', 'Badminton', 'Basket', 'Trail Run', 'Tennis', 'Padel', 'Spike', 'Hyrox', 'Sandal'];
  const labels = { 'Sepak Bola': 'Sepak bola', 'Mini Soccer': 'Mini soccer', 'Trail Run': 'Trail running', Tennis: 'Tenis', Spike: 'Atletik (spike)', 'T-Shirt': 'Kaos (T-shirt)', 'Kaos Kaki': 'Kaos kaki', 'Sarung Tangan': 'Sarung tangan' };
  const present = item => ({ ...item, label: labels[item.value] || item.value });
  return [
    { name: 'Sepatu & sandal', description: 'Untuk olahraga dan aktivitas harian.', icon: 'shoe', categories: footwearOrder.map(value => navigationCategories.find(item => item.value === value)).filter(Boolean).map(present) },
    { name: 'Pakaian', description: 'Atasan, bawahan, dan kaos kaki.', icon: 'shirt', categories: categoryGroups[1].categories.map(present) },
    { name: 'Perlengkapan', description: 'Pelengkap kebutuhan olahragamu.', icon: 'bag', categories: categoryGroups[2].categories.filter(item => item.value !== 'Sandal').map(present) },
  ];
}

export function categoryContext(value = '', branchName = 'Planet Shoes Purwokerto') {
  const category = navigationCategories.find(item => item.value === value);
  const descriptions = {
    Lifestyle: 'Sepatu hitam untuk pemakaian sehari-hari.',
    Running: 'Sepatu untuk latihan lari dan aktivitas harian.',
    Aksesoris: 'Perlengkapan untuk melengkapi aktivitasmu.',
    'Sepak Bola': 'Koleksi sepatu sepak bola berbagai brand untuk lapangan rumput alami maupun sintetis.',
    Futsal: 'Pilihan sepatu futsal dengan kontrol bola dan traksi lapangan indoor yang optimal.',
    'Mini Soccer': 'Koleksi sepatu mini soccer yang nyaman untuk lapangan rumput sintetis.',
    Basket: 'Pilihan sepatu basket dengan bantalan dan dukungan pergelangan kaki stabil.',
    Voli: 'Sepatu voli dengan daya cengkeram tinggi untuk lapangan indoor.',
    Badminton: 'Sepatu badminton ringan dengan outsole non-marking untuk kelincahan di lapangan.',
    'Trail Run': 'Sepatu trail running dengan grip tangguh untuk jalur alam dan medan menanjak.',
    Tennis: 'Sepatu tennis yang stabil untuk pergerakan lateral cepat di lapangan.',
    Spike: 'Sepatu spike lintasan untuk latihan dan kompetisi atletik.',
    Padel: 'Sepatu padel dengan respons cepat dan kontrol cengkeram optimal.',
    Hyrox: 'Sepatu hybrid training untuk kombinasi lari dan latihan fungsional.',
  };
  return {
    title: category?.value || 'Semua produk',
    category: category?.value || '',
    description: descriptions[category?.value] || `Temukan sepatu dan perlengkapan olahraga untuk aktivitasmu di ${branchName}.`,
  };
}

export function filterBrands(query = '') {
  const term = query.trim().toLocaleLowerCase('id');
  return brandNames.filter(name => name.toLocaleLowerCase('id').includes(term));
}

export function catalogContext({ category = '', brand = '', branchName = 'Planet Shoes Purwokerto' } = {}) {
  const context = categoryContext(category, branchName);
  const name = brandNames.includes(brand) ? brand : '';
  return {
    ...context,
    title: name ? name + (context.category ? ' · ' + context.category : '') : context.title,
    breadcrumb: name ? name + (context.category ? ' · ' + context.category : '') : context.category,
    description: name && !context.category ? 'Jelajahi koleksi berdasarkan brand.' : context.description,
  };
}

export function catalogLink({ brand = '', category = '' } = {}) {
  if (brand && !brandNames.includes(brand)) throw new RangeError('Unknown navigation brand');
  if (category && !navigationCategories.some(item => item.value === category)) throw new RangeError('Unknown navigation category');
  const params = new URLSearchParams();
  if (brand) params.set('brand', brand);
  if (category) params.set('category', category);
  return '/katalog' + (params.size ? '?' + params : '');
}
