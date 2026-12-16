import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { handlePreviewRequest } from '../../scripts/preview.mjs';
import { buildSitemapXml } from '../../scripts/seo.mjs';
import { normalizeProduct, sanitizeCart, cartStorageKey } from '../../resources/js/catalog.js';
import { PREVIEW_PRODUCT_SLUGS, FIGMA_PREVIEW_CATALOG_ITEMS } from '../../resources/js/preview/product-catalog/catalog.preview.data.js';
import { findPreviewCatalogProduct } from '../../resources/js/preview/product-catalog/catalog.preview.provider.js';
import {
  PREVIEW_CART_STORAGE_KEY,
  PREVIEW_BUY_NOW_STORAGE_KEY,
  PREVIEW_CHECKOUT_STORAGE_KEY,
  addToPreviewCart,
  readPreviewCart,
  updatePreviewCartQuantity,
  removePreviewCartItem,
  getPreviewCartSummary,
  setPreviewBuyNow,
  readPreviewBuyNow,
  savePreviewCheckout,
  readPreviewCheckout,
  resetAllPreviewShoppingState,
  previewCartKey,
} from '../../resources/js/preview/product-catalog/catalog.preview.state.js';

const root = fileURLToPath(new URL('../../', import.meta.url));

function createMemoryStorage() {
  const store = new Map();
  return {
    getItem: key => (store.has(key) ? store.get(key) : null),
    setItem: (key, val) => { store.set(key, String(val)); },
    removeItem: key => { store.delete(key); },
    dump: () => Object.fromEntries(store),
  };
}

async function request(url, method = 'GET', options = {}) {
  const result = { status: 200, headers: {}, body: Buffer.alloc(0) };
  await handlePreviewRequest({ url, method }, {
    setHeader(name, value) { result.headers[name.toLowerCase()] = value; },
    writeHead(status, headers = {}) {
      result.status = status;
      for (const [name, value] of Object.entries(headers)) this.setHeader(name, value);
    },
    end(chunk) {
      if (chunk === undefined) return;
      result.body = Buffer.isBuffer(chunk) ? chunk : Buffer.from(String(chunk));
    },
  }, options);
  return { ...result, text: result.body.toString('utf8') };
}

test('E-commerce preview routes serve Product Detail and Checkout pages with noindex only when enabled', async () => {
  assert.equal(PREVIEW_PRODUCT_SLUGS.length, 4);

  for (const slug of PREVIEW_PRODUCT_SLUGS) {
    const disabledRes = await request('/produk/' + slug, 'GET');
    assert.equal(disabledRes.status, 404, `Disabled mode must 404 ${slug}`);

    const enabledRes = await request('/produk/' + slug, 'GET', { productCatalogPreview: true });
    assert.equal(enabledRes.status, 200, `Enabled mode must serve ${slug}`);
    assert.equal(enabledRes.headers['x-robots-tag'], 'noindex, nofollow');
    assert.match(enabledRes.text, /id="product-page"/);
    assert.match(enabledRes.text, /data-product-catalog-preview="true"/);
  }

  assert.equal((await request('/produk/does-not-exist', 'GET', { productCatalogPreview: true })).status, 404);

  const checkoutDisabled = await request('/checkout', 'GET');
  assert.equal(checkoutDisabled.status, 404);

  const checkoutEnabled = await request('/checkout', 'GET', { productCatalogPreview: true });
  assert.equal(checkoutEnabled.status, 200);
  assert.equal(checkoutEnabled.headers['x-robots-tag'], 'noindex, nofollow');
  assert.match(checkoutEnabled.text, /id="checkout-preview-page"/);
});

test('Permanent shopping components are served unconditionally while preview state module requires preview flag', async () => {
  const permanentModules = [
    'components/product/ProductCard.js',
    'components/product/ProductGrid.js',
    'components/product/ProductDetail.js',
    'components/product/ProductImageGallery.js',
    'components/product/ProductVariantSelector.js',
    'components/product/ProductQuantitySelector.js',
    'components/cart/CartItem.js',
    'components/cart/CartSummary.js',
    'components/checkout/CheckoutFlow.js',
    'components/checkout/OrderSummary.js',
  ];
  for (const mod of permanentModules) {
    const res = await request('/resources/js/' + mod, 'GET');
    assert.equal(res.status, 200, mod);
    assert.equal(res.headers['content-type'], 'text/javascript; charset=utf-8');
  }

  assert.equal((await request('/resources/js/preview/product-catalog/catalog.preview.state.js', 'GET')).status, 404);
  assert.equal((await request('/resources/js/preview/product-catalog/catalog.preview.state.js', 'GET', { productCatalogPreview: true })).status, 200);
});

test('ProductCard always uses direct links to product detail pages without preview modal button overrides', async () => {
  const src = await readFile(path.join(root, 'resources/js/components/product/ProductCard.js'), 'utf8');
  assert.doesNotMatch(src, /product-image-trigger/);
  assert.doesNotMatch(src, /product-title-trigger/);
  assert.doesNotMatch(src, /data-preview-action/);
  assert.match(src, /mediaLink\.href = url;/);
  assert.match(src, /titleLink\.href = url;/);
  assert.match(src, /buyLink\.href = url \+ '\?action=buy';/);
});

test('Isolated preview cart & buy-now enforce stock caps, reject sold-out items, and never touch real cart storage', () => {
  const local = createMemoryStorage();
  const session = createMemoryStorage();

  assert.notEqual(PREVIEW_CART_STORAGE_KEY, cartStorageKey);

  // Sold-out product blocked
  const soldRes = addToPreviewCart({ productId: 'preview-kanky-story-kogyuku', size: '40', quantity: 1 }, local);
  assert.equal(soldRes.ok, false);
  assert.equal(soldRes.reason, 'sold-out');

  // Out-of-stock size blocked (EU 44 on Morelia has 0 stock)
  const badSize = addToPreviewCart({ productId: 'preview-morelia-neo-iv-beta', size: '44', quantity: 1 }, local);
  assert.equal(badSize.ok, false);
  assert.equal(badSize.reason, 'unavailable-size');

  // Valid add + cap at demo stock (EU 42 has 4)
  const addMorelia = addToPreviewCart({ productId: 'preview-morelia-neo-iv-beta', size: '42', color: 'Putih / Emas', quantity: 2 }, local);
  assert.equal(addMorelia.ok, true);
  addToPreviewCart({ productId: 'preview-morelia-neo-iv-beta', size: '42', color: 'Putih / Emas', quantity: 10 }, local);
  assert.equal(readPreviewCart(local)[0].quantity, 4);

  // Add second item & compute totals
  addToPreviewCart({ productId: 'preview-spark-fb-ball', size: 'One size', color: 'Putih / Biru', quantity: 1 }, local);
  const summary = getPreviewCartSummary(local);
  assert.equal(summary.items.length, 2);
  assert.equal(summary.totals.quantity, 5);
  assert.equal(summary.totals.subtotal, 4 * 1610000 + 159200);

  // Update quantity & remove item
  const moreliaKey = previewCartKey('preview-morelia-neo-iv-beta', '42', 'Putih / Emas');
  updatePreviewCartQuantity(moreliaKey, -2, local);
  assert.equal(readPreviewCart(local)[0].quantity, 2);
  removePreviewCartItem(moreliaKey, local);
  assert.equal(readPreviewCart(local).length, 1);

  // Buy Now stays completely isolated from preview cart & real cart
  const buyNow = setPreviewBuyNow({ productId: 'preview-kanky-zen', size: '40', color: 'Navy', quantity: 2 }, session);
  assert.equal(buyNow.id, 'preview-kanky-zen');
  assert.equal(readPreviewBuyNow(session).length, 1);
  assert.equal(readPreviewCart(local).length, 1);
  assert.equal(local.getItem(cartStorageKey), null);

  // Checkout state persists in session & resets cleanly
  savePreviewCheckout({ step: 'payment', recipientName: 'Tes Klien' }, session);
  assert.equal(readPreviewCheckout(session).step, 'payment');
  resetAllPreviewShoppingState({ local, session });
  assert.equal(local.getItem(PREVIEW_CART_STORAGE_KEY), null);
  assert.equal(session.getItem(PREVIEW_BUY_NOW_STORAGE_KEY), null);
  assert.equal(session.getItem(PREVIEW_CHECKOUT_STORAGE_KEY), null);

  // Real sanitizeCart strictly rejects preview items
  assert.deepEqual(sanitizeCart([{ id: 'preview-morelia-neo-iv-beta', size: '42', quantity: 1 }], FIGMA_PREVIEW_CATALOG_ITEMS), []);
});

test('Permanent shopping components contain zero hardcoded Figma products and normalizeProduct maps real variant stock', async () => {
  const files = [
    'resources/js/components/product/ProductDetail.js',
    'resources/js/components/product/ProductImageGallery.js',
    'resources/js/components/product/ProductVariantSelector.js',
    'resources/js/components/product/ProductQuantitySelector.js',
    'resources/js/components/cart/CartItem.js',
    'resources/js/components/cart/CartSummary.js',
    'resources/js/components/checkout/CheckoutFlow.js',
    'resources/js/components/checkout/OrderSummary.js',
    'resources/js/storefront.js',
    'resources/js/catalog.js',
    'resources/css/pages.css',
    'resources/css/home.css',
  ];
  for (const rel of files) {
    const src = await readFile(path.join(root, rel), 'utf8');
    assert.doesNotMatch(src, /Morelia Neo|KANKY Zen|Kogyuku|Spark FB Ball|Samba OG|morelia-neo-iv-beta/i, rel);
  }

  const normalized = normalizeProduct({
    slug: 'specs-lightspeed',
    sku: 'SPC-LS-01',
    name: 'Specs Lightspeed',
    brand: { name: 'Specs' },
    category: { name: 'Futsal' },
    variants: [
      { size: '40', color: '#ffffff', color_name: 'White Gold', stock: 3, price: 650000, compare_at_price: 750000 },
      { size: '41', color: '#ffffff', color_name: 'White Gold', stock: 0, price: 650000, compare_at_price: 750000 },
    ],
  });
  assert.equal(normalized.sku, 'SPC-LS-01');
  assert.deepEqual(normalized.colorOptions, [{ name: 'White Gold', hex: '#ffffff' }]);
  assert.deepEqual(normalized.sizeStock, { '40': 3, '41': 0 });
  assert.equal(findPreviewCatalogProduct('preview-morelia-neo-iv-beta', { enabled: false }), null);
  assert.equal(findPreviewCatalogProduct('preview-morelia-neo-iv-beta', { enabled: true }).id, 'preview-morelia-neo-iv-beta');

  const sitemap = buildSitemapXml({ appEnv: 'production', canonicalUrl: 'https://planetshoes.example.id' });
  assert.doesNotMatch(sitemap.xml, /\/produk\/preview-|\/checkout/);
});
