import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { additionalBrandLogos, brandWordmarkStyles } from '../../resources/js/brand-logos.js';
import { brandNames } from '../../resources/js/taxonomy.js';
import { translate } from '../../resources/js/language.js';

const root = fileURLToPath(new URL('../../', import.meta.url));

test('every text-only brand has a curated athletic wordmark style without mutating verified logo sources', () => {
  const verified = new Set(['Specs', 'Ortuseight', 'Mills', 'Nike', 'Adidas', 'Puma', ...Object.keys(additionalBrandLogos)]);
  const missing = brandNames.filter(name => !verified.has(name));
  assert.deepEqual(Object.keys(brandWordmarkStyles).sort(), missing.sort());
  for (const name of missing) {
    const spec = brandWordmarkStyles[name];
    assert.ok(spec, `Missing wordmark style for ${name}`);
    assert.ok(['stamp', 'slash', 'monogram', 'track'].includes(spec.variant), `Unexpected variant for ${name}`);
  }
  assert.equal(
    translate('Koleksi sepatu, apparel, dan perlengkapan olahraga pilihan dari ACME yang tersedia di Planet Shoes Purwokerto & Purbalingga.', 'en'),
    'Curated footwear, apparel, and sports gear from ACME available at Planet Shoes Purwokerto & Purbalingga.',
  );
});

test('missing or broken product photos render an on-brand placeholder in Blade SSR and JS components', async () => {
  const [placeholderBlade, catalogInit, productInit, cartInit, orderDetail, storefrontJs, productCardJs, galleryJs, pagesCss] = await Promise.all([
    readFile(path.join(root, 'resources/views/partials/product-placeholder.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/partials/catalog-initial.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/partials/product-initial.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/partials/cart-initial.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/orders/detail.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/js/storefront.js'), 'utf8'),
    readFile(path.join(root, 'resources/js/components/product/ProductCard.js'), 'utf8'),
    readFile(path.join(root, 'resources/js/components/product/ProductImageGallery.js'), 'utf8'),
    readFile(path.join(root, 'resources/css/pages.css'), 'utf8'),
  ]);

  assert.match(placeholderBlade, /class="product-placeholder/);
  assert.match(catalogInit, /partials\.product-placeholder/);
  assert.match(productInit, /partials\.product-placeholder/);
  assert.match(cartInit, /partials\.product-placeholder/);
  assert.match(orderDetail, /partials\.product-placeholder/);
  assert.match(storefrontJs, /createProductPlaceholder/);
  assert.match(storefrontJs, /addEventListener\('error'/);
  assert.match(productCardJs, /createProductPlaceholder/);
  assert.match(galleryJs, /mainEl\.tagName === 'IMG'/);
  assert.match(galleryJs, /if \(hasPhoto\)/);
  assert.match(pagesCss, /\.product-placeholder\s*\{/);
  assert.match(pagesCss, /\.product-placeholder\.is-compact\s*\{/);
});

test('branded 404 error page stays self-contained, noindex, self-hosted fonts, and respects reduced motion', async () => {
  const err404 = await readFile(path.join(root, 'resources/views/errors/404.blade.php'), 'utf8');
  assert.match(err404, /<meta name="robots" content="noindex, nofollow">/);
  assert.match(err404, /@vite\('resources\/js\/error-language\.js'\)/);
  assert.match(err404, /id="language-toggle"/);
  assert.match(err404, /id="language-code"/);
  assert.match(err404, /class="err-header"/);
  assert.match(err404, /class="err-footer"/);
  assert.match(err404, /class="err-code-display"/);
  assert.match(err404, /href="\/katalog"/);
  assert.match(err404, /\/assets\/551d40425f15fd56\.webp/);
  assert.match(err404, /\/fonts\/montserrat\/400\.woff2/);
  assert.doesNotMatch(err404, /fonts\.googleapis\.com/);
  assert.doesNotMatch(err404, /transition\s*:\s*all\b/i);
  assert.match(err404, /prefers-reduced-motion/);
});
