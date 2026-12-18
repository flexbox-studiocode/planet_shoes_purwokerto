import test from 'node:test';
import assert from 'node:assert/strict';
import { access, readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { handlePreviewRequest } from '../../scripts/preview.mjs';
import { buildSitemapXml, resolvePageSeo } from '../../scripts/seo.mjs';
import {
  products,
  cartStorageKey,
  LEGACY_PREVIEW_STORAGE_KEYS,
  cleanupLegacyPreviewStorage,
  normalizeProduct,
  resolveCatalogData,
  filterProducts,
  sanitizeCart,
  cartTotals,
} from '../../resources/js/catalog.js';
import { BRANCH_STORAGE_KEY } from '../../resources/js/branch.js';

const root = fileURLToPath(new URL('../../', import.meta.url));

async function request(url, method = 'GET', seoOptions = {}) {
  const result = { status: 200, headers: {}, body: '' };
  await handlePreviewRequest({ url, method }, {
    setHeader(name, value) { result.headers[name.toLowerCase()] = value; },
    writeHead(status, headers = {}) {
      result.status = status;
      for (const [name, value] of Object.entries(headers)) this.setHeader(name, value);
    },
    end(body) { result.body = body === undefined ? '' : body.toString(); },
  }, seoOptions);
  return result;
}

function createMemoryStorage(initial = {}) {
  const store = new Map(Object.entries(initial));
  return {
    getItem(key) { return store.has(key) ? store.get(key) : null; },
    setItem(key, value) { store.set(key, String(value)); },
    removeItem(key) { store.delete(key); },
    has(key) { return store.has(key); },
    size() { return store.size; },
  };
}

test('Scenario A: empty catalog serves approved empty state and rejects obsolete preview URLs with 404', async () => {
  assert.deepEqual(products, []);
  const emptyRes = resolveCatalogData({ realProducts: [] });
  assert.equal(emptyRes.source, 'empty');
  assert.deepEqual(emptyRes.items, []);

  for (const route of ['/', '/katalog', '/keranjang']) {
    const res = await request(route);
    assert.equal(res.status, 200, route);
    assert.doesNotMatch(res.body, /data-product-catalog-preview/);
  }
  const home = await request('/');
  assert.match(home.body, /Katalog sedang disiapkan/);

  for (const obsoleteUrl of [
    '/produk/preview-morelia-neo-iv-beta',
    '/produk/preview-kanky-zen',
    '/produk/preview-kanky-story-kogyuku',
    '/produk/preview-spark-fb-ball',
    '/checkout',
    '/preview/product-catalog/assets/morelia-neo-iv-beta.png',
    '/resources/js/preview/product-catalog/catalog.preview.provider.js',
    '/resources/js/preview/product-catalog/catalog.preview.state.js',
  ]) {
    const res = await request(obsoleteUrl, 'GET');
    assert.equal(res.status, 404, `${obsoleteUrl} must return 404 after preview removal`);
    assert.equal(res.headers['x-robots-tag'], 'noindex, nofollow', obsoleteUrl);
  }
});

test('Scenario B: genuine backend payloads normalize cleanly and error state never falls back to demo data', async () => {
  const laravelFixture = [
    {
      id: 101,
      slug: 'veloce-pro-fg',
      code: 'VEL-001',
      name: 'Veloce Pro FG',
      brand: { id: 1, name: 'Specs' },
      category: { id: 2, name: 'Sepak Bola' },
      primary_image: 'products/veloce-pro.webp',
      starting_price: '849000',
      starting_compare_at_price: '999000',
      discount_percent: 15,
      is_sold_out: false,
      description: 'Sepatu bola kulit sintetis ringan untuk lapangan alami.',
      variants: [
        { size: '41', color: '#171717', color_name: 'Hitam / Kuning', stock: 5, is_active: true },
        { size: '42', color: '#171717', color_name: 'Hitam / Kuning', stock: 0, is_active: true },
      ],
    },
    {
      id: 102,
      slug: 'aero-stride-knit',
      code: 'AER-002',
      name: 'Aero Stride Knit',
      brand: { id: 2, name: 'Ortuseight' },
      category: { id: 3, name: 'Running' },
      imageUrl: 'https://cdn.example.id/products/aero-stride.webp',
      starting_price: '550000',
      is_sold_out: true,
      variants: [
        { size: '40', color: '#ffffff', color_name: 'Putih', stock: 0, is_active: true },
      ],
    },
  ];

  const resolved = resolveCatalogData({ realProducts: laravelFixture });
  assert.equal(resolved.source, 'real');
  assert.equal(resolved.items.length, 2);

  const first = resolved.items[0];
  assert.equal(first.id, '101');
  assert.equal(first.slug, 'veloce-pro-fg');
  assert.equal(first.sku, 'VEL-001');
  assert.equal(first.brand, 'Specs');
  assert.equal(first.category, 'Sepak Bola');
  assert.equal(first.imageUrl, '/storage/products/veloce-pro.webp');
  assert.equal(first.price, 849000);
  assert.equal(first.oldPrice, 999000);
  assert.equal(first.discount, '−15%');
  assert.deepEqual(first.sizes, ['41', '42']);
  assert.deepEqual(first.sizeStock, { '41': 5, '42': 0 });
  assert.equal(first.colorOptions[0].name, 'Hitam / Kuning');

  assert.equal(resolved.items[1].soldOut, true);
  assert.equal(resolved.items[1].imageUrl, 'https://cdn.example.id/products/aero-stride.webp');
  assert.deepEqual(filterProducts({ brand: 'Specs' }, resolved.items).map(p => p.slug), ['veloce-pro-fg']);

  const errored = resolveCatalogData({ realProducts: laravelFixture, realError: new Error('503 Service Unavailable') });
  assert.equal(errored.source, 'error');
  assert.deepEqual(errored.items, []);

  assert.deepEqual(
    sanitizeCart([
      { id: '101', size: '41', quantity: 2 },
      { id: '102', size: '40', quantity: 1 },
      { id: 'preview-morelia-neo-iv-beta', size: '42', quantity: 1 },
    ], resolved.items),
    [{ id: '101', size: '41', quantity: 2 }],
  );
  assert.deepEqual(cartTotals([{ id: '101', size: '41', quantity: 2 }], resolved.items), {
    quantity: 2,
    retail: 1998000,
    subtotal: 1698000,
    discount: 300000,
  });
});

test('Scenario C: returning preview visitor cleanup removes legacy preview storage without clearing genuine preferences or cart', () => {
  const genuineCart = [{ id: '101', size: '41', quantity: 1 }];
  const mixedCart = [{ id: 'preview-morelia-neo-iv-beta', size: '42', quantity: 2 }, ...genuineCart];

  const local = createMemoryStorage({
    planet_shoes_preview_cart_v1: JSON.stringify([{ productId: 'preview-kanky-zen', size: '40', quantity: 1 }]),
    [cartStorageKey]: JSON.stringify(mixedCart),
    [BRANCH_STORAGE_KEY]: 'purwokerto',
    'planet-shoes:language': 'en',
    'planet-shoes:auth-token': 'session-xyz',
  });
  const session = createMemoryStorage({
    planet_shoes_preview_buy_now_v1: JSON.stringify({ productId: 'preview-kanky-zen' }),
    planet_shoes_preview_checkout_v1: JSON.stringify({ step: 'waiting' }),
    'planet-shoes:notice-dismissed': '1',
  });

  cleanupLegacyPreviewStorage({ local, session });

  for (const key of LEGACY_PREVIEW_STORAGE_KEYS.local) {
    assert.equal(local.has(key), false, `${key} must be deleted`);
  }
  for (const key of LEGACY_PREVIEW_STORAGE_KEYS.session) {
    assert.equal(session.has(key), false, `${key} must be deleted`);
  }
  assert.deepEqual(JSON.parse(local.getItem(cartStorageKey)), genuineCart);
  assert.equal(local.getItem(BRANCH_STORAGE_KEY), 'purwokerto');
  assert.equal(local.getItem('planet-shoes:language'), 'en');
  assert.equal(local.getItem('planet-shoes:auth-token'), 'session-xyz');
  assert.equal(session.getItem('planet-shoes:notice-dismissed'), '1');

  assert.doesNotThrow(() => cleanupLegacyPreviewStorage({
    local: { getItem() { throw new Error('blocked'); }, removeItem() { throw new Error('blocked'); }, setItem() {} },
    session: { removeItem() { throw new Error('blocked'); } },
  }));
});

test('Scenario D & E: temporary preview directories are gone, permanent components remain reusable, and SEO stays clean', async () => {
  for (const removedDir of ['public/preview', 'resources/js/preview', 'resources/views/preview']) {
    await assert.rejects(() => access(path.join(root, removedDir)), `${removedDir} must remain deleted`);
  }

  const permanentFiles = [
    'vite.config.js',
    'package.json',
    'vercel.json',
    'scripts/preview.mjs',
    'scripts/prerender.mjs',
    'resources/js/catalog.js',
    'resources/js/storefront.js',
    'resources/js/components/product/ProductCard.js',
    'resources/js/components/product/ProductGrid.js',
    'resources/js/components/product/ProductDetail.js',
    'resources/js/components/product/ProductImageGallery.js',
    'resources/js/components/product/ProductVariantSelector.js',
    'resources/js/components/product/ProductQuantitySelector.js',
    'resources/js/components/cart/CartItem.js',
    'resources/js/components/cart/CartSummary.js',
    'resources/js/components/checkout/OrderSummary.js',
    'resources/js/components/checkout/CheckoutFlow.js',
    'resources/css/home.css',
    'resources/css/pages.css',
  ];

  const forbiddenPattern = /PRODUCT_CATALOG_PREVIEW_ENABLED|__PRODUCT_CATALOG_PREVIEW_ENABLED__|data-product-catalog-preview|catalog\.preview|Morelia Neo|KANKY Zen|Kogyuku|Spark FB Ball|Samba OG|morelia-neo-iv-beta|PS-DEMO-|PS-QRIS-DEMO|PS-GOPAY-DEMO|SIMULASI BERHASIL|00000 0000 0000 0000|isPreview|is-preview-card|is-preview-detail|detail-preview-badge|cart-preview-reset|photo-preview-meta/i;

  for (const rel of permanentFiles) {
    const src = await readFile(path.join(root, rel), 'utf8');
    assert.ok(src.length > 0, rel);
    assert.doesNotMatch(src, forbiddenPattern, `${rel} must not contain obsolete preview references`);
  }

  const prodSeo = resolvePageSeo('catalog', new URLSearchParams(), { appEnv: 'production', canonicalUrl: 'https://planetshoes.example.id' });
  const sitemap = buildSitemapXml({ appEnv: 'production', canonicalUrl: 'https://planetshoes.example.id' });
  assert.doesNotMatch(prodSeo.headHtml, /Morelia|KANKY Zen|Kogyuku|Spark FB Ball|preview-/i);
  assert.doesNotMatch(sitemap.xml, /Morelia|KANKY Zen|Kogyuku|Spark FB Ball|preview-|\/checkout/i);
});
