import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
const read = rel => readFile(path.join(root, rel), 'utf8');

test('product detail SSR and hydrated JS include review cards strip and all 4 Figma tabs', async () => {
  const [ssr, js, css, productBlade] = await Promise.all([
    read('resources/views/partials/product-initial.blade.php'),
    read('resources/js/components/product/ProductDetail.js'),
    read('resources/css/pages.css'),
    read('resources/views/product.blade.php'),
  ]);

  assert.match(productBlade, /window\.__PLANET_SHOES_PRODUCT_REVIEWS__/);

  for (const snippet of [
    'detail-review-strip',
    'id="tab-description"',
    'id="tab-details"',
    'id="tab-shipping"',
    'id="tab-reviews"',
    'id="panel-description"',
    'id="panel-details"',
    'id="panel-shipping"',
    'id="panel-reviews"',
    'Ulasan',
  ]) {
    assert.ok(ssr.includes(snippet), `SSR missing: ${snippet}`);
    assert.ok(js.includes(snippet.replace('id="', "'").replace('"', "'")) || js.includes(snippet.replace('id="', '').replace('"', '')), `JS missing: ${snippet}`);
  }

  assert.match(css, /\.review-strip-grid\{display:grid;grid-template-columns:repeat\(3,minmax\(0,1fr\)\)/);
  assert.match(css, /\.review-card\{/);
  assert.match(css, /\.review-stars svg\.is-filled\{fill:#f59e0b\}/);
});

test('product review components do not contain fake hardcoded customer names or reviews', async () => {
  const [ssr, js, storefront] = await Promise.all([
    read('resources/views/partials/product-initial.blade.php'),
    read('resources/js/components/product/ProductDetail.js'),
    read('resources/js/storefront.js'),
  ]);

  for (const fakeName of ['Rizky Pratama', 'Dinda Maharani', 'Fajar Ramadhan']) {
    assert.ok(!ssr.includes(fakeName), `Hardcoded fake reviewer found in SSR: ${fakeName}`);
    assert.ok(!js.includes(fakeName), `Hardcoded fake reviewer found in JS: ${fakeName}`);
    assert.ok(!storefront.includes(fakeName), `Hardcoded fake reviewer found in storefront.js: ${fakeName}`);
  }
});
