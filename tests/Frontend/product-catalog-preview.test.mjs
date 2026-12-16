import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile, readdir, stat } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { handlePreviewRequest } from '../../scripts/preview.mjs';
import { resolvePageSeo, buildSitemapXml } from '../../scripts/seo.mjs';
import { normalizeProduct, resolveCatalogData, sanitizeCart, filterProducts } from '../../resources/js/catalog.js';
import { getPreviewCatalogProducts } from '../../resources/js/preview/product-catalog/catalog.preview.provider.js';
import { FIGMA_PREVIEW_CATALOG_ITEMS, FIGMA_HOMEPAGE_PREVIEW_SHOWCASE } from '../../resources/js/preview/product-catalog/catalog.preview.data.js';

const root = fileURLToPath(new URL('../../', import.meta.url));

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

test('Scenario A: enabled preview serves isolated Figma PNGs, provider module, and 8-card homepage showcase', async () => {
  const home = await request('/', 'GET', { productCatalogPreview: true });
  assert.equal(home.status, 200);
  assert.match(home.text, /<html lang="id" data-product-catalog-preview="true">/);

  for (const imgName of ['morelia-neo-iv-beta.png', 'kanky-zen.png', 'kanky-story-kogyuku.png', 'spark-fb-ball.png']) {
    const imgRes = await request('/preview/product-catalog/assets/' + imgName, 'GET', { productCatalogPreview: true });
    assert.equal(imgRes.status, 200, imgName);
    assert.equal(imgRes.headers['content-type'], 'image/png', imgName);
    assert.equal(imgRes.body.subarray(0, 8).toString('hex'), '89504e470d0a1a0a', imgName);
  }

  for (const mod of ['catalog.preview.config.js', 'catalog.preview.data.js', 'catalog.preview.provider.js']) {
    const modRes = await request('/resources/js/preview/product-catalog/' + mod, 'GET', { productCatalogPreview: true });
    assert.equal(modRes.status, 200, mod);
    assert.equal(modRes.headers['content-type'], 'text/javascript; charset=utf-8');
  }

  const homeResolved = resolveCatalogData({
    realProducts: [],
    previewProvider: opts => getPreviewCatalogProducts(opts, { enabled: true }),
    context: 'home',
    filtered: false,
  });
  assert.equal(homeResolved.source, 'preview');
  assert.equal(homeResolved.isPreview, true);
  assert.equal(homeResolved.items.length, 8);
  assert.ok(homeResolved.items.every(item => item.isPreview === true));

  const catalogResolved = resolveCatalogData({
    realProducts: [],
    previewProvider: opts => getPreviewCatalogProducts(opts, { enabled: true }),
    context: 'catalog',
    filtered: true,
  });
  assert.equal(catalogResolved.items.length, 4);
  assert.equal(filterProducts({ category: 'Running' }, catalogResolved.items).length, 1);
  assert.equal(filterProducts({ sort: 'low' }, catalogResolved.items)[0].id, 'preview-spark-fb-ball');
});

test('Scenario B: disabled preview returns empty catalog, omits preview flag, and blocks preview routes with 404', async () => {
  const prevEnv = process.env.PRODUCT_CATALOG_PREVIEW_ENABLED;
  delete process.env.PRODUCT_CATALOG_PREVIEW_ENABLED;
  try {
    const home = await request('/', 'GET');
    assert.equal(home.status, 200);
    assert.doesNotMatch(home.text, /data-product-catalog-preview/);

    const blockedImg = await request('/preview/product-catalog/assets/morelia-neo-iv-beta.png', 'GET');
    assert.equal(blockedImg.status, 404);

    const blockedMod = await request('/resources/js/preview/product-catalog/catalog.preview.provider.js', 'GET');
    assert.equal(blockedMod.status, 404);

    const resolved = resolveCatalogData({
      realProducts: [],
      previewProvider: opts => getPreviewCatalogProducts(opts, { enabled: false }),
      context: 'home',
    });
    assert.equal(resolved.source, 'empty');
    assert.equal(resolved.isPreview, false);
    assert.deepEqual(resolved.items, []);
  } finally {
    if (prevEnv !== undefined) process.env.PRODUCT_CATALOG_PREVIEW_ENABLED = prevEnv;
  }
});

test('Scenario C: real product data takes strict priority and normalizes Laravel Product payloads without preview bleed', () => {
  const laravelProduct = {
    slug: 'adidas-samba-og',
    name: 'Adidas Samba OG',
    brand: { name: 'Adidas' },
    category: { name: 'Lifestyle' },
    primary_image: 'products/samba-og.webp',
    starting_price: '1800000.00',
    starting_compare_at_price: '2200000.00',
    discount_percent: 18,
    is_sold_out: false,
    variants: [
      { size: '40', color: '#111111', price: '1800000.00', compare_at_price: '2200000.00', is_active: true },
      { size: '41', color: '#ffffff', price: '1800000.00', compare_at_price: '2200000.00', is_active: true },
    ],
  };

  const resolved = resolveCatalogData({
    realProducts: [laravelProduct],
    previewProvider: opts => getPreviewCatalogProducts(opts, { enabled: true }),
    context: 'home',
  });
  assert.equal(resolved.source, 'real');
  assert.equal(resolved.isPreview, false);
  assert.equal(resolved.items.length, 1);
  assert.equal(resolved.items[0].id, 'adidas-samba-og');
  assert.equal(resolved.items[0].brand, 'Adidas');
  assert.equal(resolved.items[0].category, 'Lifestyle');
  assert.equal(resolved.items[0].imageUrl, '/storage/products/samba-og.webp');
  assert.equal(resolved.items[0].price, 1800000);
  assert.equal(resolved.items[0].oldPrice, 2200000);
  assert.equal(resolved.items[0].discount, '−18%');
  assert.deepEqual(resolved.items[0].sizes, ['40', '41']);
  assert.deepEqual(resolved.items[0].swatches, ['#111111', '#ffffff']);
});

test('Scenario D: real API error never falls back to demonstration preview products', () => {
  const resolved = resolveCatalogData({
    realProducts: [],
    realError: new Error('503 Service Unavailable'),
    previewProvider: opts => getPreviewCatalogProducts(opts, { enabled: true }),
    context: 'home',
  });
  assert.equal(resolved.source, 'error');
  assert.equal(resolved.isPreview, false);
  assert.deepEqual(resolved.items, []);
  assert.ok(resolved.error instanceof Error);
});

test('Preview safety & isolation: permanent components/CSS/SEO contain zero Figma product data and cart rejects preview items', async () => {
  assert.equal(FIGMA_PREVIEW_CATALOG_ITEMS.length, 4);
  assert.equal(FIGMA_HOMEPAGE_PREVIEW_SHOWCASE.length, 8);
  assert.deepEqual(
    sanitizeCart([{ id: 'preview-morelia-neo-iv-beta', size: '40', quantity: 1 }], FIGMA_PREVIEW_CATALOG_ITEMS),
    [],
  );
  assert.equal(normalizeProduct(null), null);

  for (const permanentFile of [
    'resources/js/catalog.js',
    'resources/js/components/product/ProductCard.js',
    'resources/js/components/product/ProductGrid.js',
    'resources/js/storefront.js',
    'resources/css/storefront.css',
    'resources/css/home.css',
    'resources/css/pages.css',
  ]) {
    const content = await readFile(path.join(root, permanentFile), 'utf8');
    assert.doesNotMatch(content, /Morelia Neo|KANKY Zen|Kogyuku|Spark FB Ball|data-product=morelia|morelia-neo-iv-beta/i, permanentFile);
  }

  const prodSeo = resolvePageSeo('home', new URLSearchParams(), { appEnv: 'production', canonicalUrl: 'https://planetshoes.example.id' });
  const sitemap = buildSitemapXml({ appEnv: 'production', canonicalUrl: 'https://planetshoes.example.id' });
  assert.doesNotMatch(prodSeo.headHtml, /Morelia|KANKY Zen|Kogyuku|Spark FB Ball|preview-morelia|figma-preview/i);
  assert.doesNotMatch(sitemap.xml, /Morelia|KANKY Zen|Kogyuku|Spark FB Ball|preview-morelia|figma-preview/i);

  const viteCfg = await readFile(path.join(root, 'vite.config.js'), 'utf8');
  assert.match(viteCfg, /__PRODUCT_CATALOG_PREVIEW_ENABLED__/);
});

test('Scenario F: permanent ProductCard & ProductGrid modules are served by preview regardless of preview toggle', async () => {
  for (const mod of ['components/product/ProductCard.js', 'components/product/ProductGrid.js']) {
    const res = await request('/resources/js/' + mod, 'GET');
    assert.equal(res.status, 200, mod);
    assert.equal(res.headers['content-type'], 'text/javascript; charset=utf-8');
  }
  const previewAssets = await readdir(path.join(root, 'public/preview/product-catalog/assets'));
  assert.equal(previewAssets.length, 4);
  for (const file of previewAssets) {
    const info = await stat(path.join(root, 'public/preview/product-catalog/assets', file));
    assert.ok(info.size > 0, file);
  }
});
