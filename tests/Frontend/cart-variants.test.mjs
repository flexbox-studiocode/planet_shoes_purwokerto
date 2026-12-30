import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { normalizeProduct, resolveCatalogData } from '../../resources/js/catalog.js';

const root = fileURLToPath(new URL('../../', import.meta.url));

test('normalizeProduct keeps variant ids so the cart can post variant_id', () => {
  const [normalized] = resolveCatalogData({
    realProducts: [{
      id: 7,
      slug: 'sepatu-uji',
      name: 'Sepatu Uji',
      starting_price: '500000',
      variants: [
        { id: 11, sku: 'UJI-42', size: '42', color: 'Hitam', price: '500000', is_active: true, inventory: { quantity_on_hand: 4 } },
        { id: 12, sku: 'UJI-43', size: '43', color: 'Hitam', price: '500000', is_active: false, inventory: { quantity_on_hand: 9 } },
      ],
    }],
  }).items;

  assert.ok(Array.isArray(normalized.variants), 'variants must survive normalization');
  assert.equal(normalized.variants.length, 1, 'inactive variants are filtered out');
  const [variant] = normalized.variants;
  assert.equal(variant.id, 11);
  assert.equal(variant.sku, 'UJI-42');
  assert.equal(String(variant.size), '42');
  assert.equal(variant.is_active, true);
  assert.equal(variant.stock, 4);
});

test('normalizeProduct exposes no variants when the payload has none', () => {
  const normalized = normalizeProduct({ id: 1, name: 'Tanpa varian', sizes: ['42'] });
  assert.deepEqual(normalized.variants, []);
});

test('storefront add-to-cart and buy-now resolve a database variant id', async () => {
  const storefront = await readFile(path.join(root, 'resources/js/storefront.js'), 'utf8');
  assert.match(storefront, /function resolveVariant\(item, size, color\)/);
  assert.match(storefront, /variants\.filter\(v => v && v\.is_active !== false && v\.id != null\)/);
  assert.match(storefront, /async function postCartItem\(variantId, quantity\)/);
  assert.match(storefront, /'Accept': 'application\/json'/);
  assert.match(storefront, /body: JSON\.stringify\(\{ variant_id: variantId, quantity \}\)/);
  // Both flows must use the resolved variant id, never the product id.
  assert.match(storefront, /onAddToCart[\s\S]{0,400}postCartItem\(variant\.id, quantity\)/);
  assert.match(storefront, /onBuyNow[\s\S]{0,700}postBuyNowItem\(variant\.id, quantity\)/);
});
