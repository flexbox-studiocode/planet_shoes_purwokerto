// TEMPORARY — Isolated Figma client-presentation dataset. Never import from backend services or production SEO.
export const PREVIEW_ASSET_BASE = '/preview/product-catalog/assets/';

const MORELIA = {
  id: 'preview-morelia-neo-iv-beta',
  figmaNodeId: '21:242',
  name: 'Morelia Neo IV Beta,',
  brand: 'MIZUNO',
  category: 'Sepak Bola',
  imageUrl: PREVIEW_ASSET_BASE + 'morelia-neo-iv-beta.png',
  price: 1610000,
  oldPrice: 2300000,
  discount: '−30%',
  badgeVariant: 'ribbon',
  quickView: false,
  swatches: ['#39FF14', '#FFC0CB', '#7EC0EE', '#000000', '#9B111E'],
  sizes: ['38', '39', '40', '41', '42', '43', '44'],
  soldOut: false,
  description: 'Contoh produk presentasi dari desain Figma (Mizuno Morelia Neo IV Beta). Data harga dan stok bersifat sementara sebelum katalog Admin terhubung.',
  isPreview: true,
  source: 'figma-preview',
};

const KANKY_ZEN = {
  id: 'preview-kanky-zen',
  figmaNodeId: '21:266',
  name: 'KANKY Zen',
  brand: 'KANKY',
  category: 'Running',
  imageUrl: PREVIEW_ASSET_BASE + 'kanky-zen.png',
  price: 288800,
  oldPrice: 368800,
  discount: '-10%',
  badgeVariant: 'ribbon',
  quickView: false,
  swatches: ['#D3D3D3', '#000080', '#FAEBD7', '#000000', '#E6E6FA'],
  sizes: ['38', '39', '40', '41', '42', '43', '44'],
  soldOut: false,
  description: 'Contoh produk presentasi dari desain Figma (KANKY Zen). Data harga dan stok bersifat sementara sebelum katalog Admin terhubung.',
  isPreview: true,
  source: 'figma-preview',
};

const KANKY_KOGYUKU = {
  id: 'preview-kanky-story-kogyuku',
  figmaNodeId: '21:291',
  name: 'KANKY Story Kogyuku ALL Balck',
  brand: 'KANKY',
  category: 'Lifestyle',
  imageUrl: PREVIEW_ASSET_BASE + 'kanky-story-kogyuku.png',
  price: 238800,
  oldPrice: 345800,
  discount: '',
  badgeVariant: 'ribbon',
  quickView: false,
  swatches: ['#D3D3D3', '#000080', '#FAEBD7'],
  sizes: ['38', '39', '40', '41', '42', '43', '44'],
  soldOut: true,
  description: 'Contoh produk presentasi dari desain Figma untuk menampilkan status Stok Habis. Data bersifat sementara sebelum katalog Admin terhubung.',
  isPreview: true,
  source: 'figma-preview',
};

const SPARK_BALL = {
  id: 'preview-spark-fb-ball',
  figmaNodeId: '21:311',
  name: 'Spark FB Ball',
  brand: 'ORTUSEIGHT',
  category: 'Aksesoris',
  imageUrl: PREVIEW_ASSET_BASE + 'spark-fb-ball.png',
  price: 159200,
  oldPrice: 199000,
  discount: '−20%',
  badgeVariant: 'tag',
  quickView: true,
  swatches: ['#D3D3D3', '#000080', '#FAEBD7'],
  sizes: ['One size'],
  soldOut: false,
  description: 'Contoh produk presentasi dari desain Figma (Ortuseight Spark FB Ball). Data harga dan stok bersifat sementara sebelum katalog Admin terhubung.',
  isPreview: true,
  source: 'figma-preview',
};

export const FIGMA_PREVIEW_CATALOG_ITEMS = Object.freeze([
  MORELIA,
  KANKY_ZEN,
  KANKY_KOGYUKU,
  SPARK_BALL,
]);

export const FIGMA_HOMEPAGE_PREVIEW_SHOWCASE = Object.freeze([
  { ...MORELIA, key: 'slot-1', figmaNodeId: '21:242' },
  { ...KANKY_ZEN, key: 'slot-2', figmaNodeId: '21:266', discount: '-10' },
  { ...KANKY_KOGYUKU, key: 'slot-3', figmaNodeId: '21:291' },
  { ...SPARK_BALL, key: 'slot-4', figmaNodeId: '21:311' },
  { ...MORELIA, key: 'slot-5', figmaNodeId: '21:366' },
  { ...KANKY_ZEN, key: 'slot-6', figmaNodeId: '21:414', discount: '-10%' },
  { ...MORELIA, key: 'slot-7', figmaNodeId: '21:390' },
  { ...KANKY_ZEN, key: 'slot-8', figmaNodeId: '21:438', discount: '-10%' },
]);
