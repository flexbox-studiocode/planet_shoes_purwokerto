import test from 'node:test';
import assert from 'node:assert/strict';
import { parseVariantPrice, parseSizes, sameCombination } from '../../resources/js/admin-products.js';
import { cropBounds } from '../../resources/js/admin-photo-crop.js';
import { normalizeHex } from '../../resources/js/admin-product-colors.js';
import { draftFields } from '../../resources/js/admin-product-drafts.js';

test('size groups accept shoe and apparel sizes and reject duplicate color-size combinations', () => {
  assert.deepEqual(parseSizes('40, 41;42\n40'), ['40', '41', '42']);
  assert.deepEqual(parseSizes('S, M, l, L, One Size'), ['S', 'M', 'L', 'One Size']);
  assert.equal(sameCombination({ color: ' Hitam ', size: 'M' }, { color: 'hitam', size: 'm' }), true);
  assert.equal(sameCombination({ color: 'Hitam', size: '40' }, { color: 'Putih', size: '40' }), false);
  assert.equal(sameCombination({ color: '', size: '40' }, { color: null, size: '40' }), true);
});

test('product drafts keep editable fields and exclude tokens and gallery transport fields', () => {
  const data = new FormData();
  data.set('_token', 'csrf');
  data.set('_method', 'put');
  data.set('name', 'Sepatu Baru');
  data.set('variants[1][color]', '#3457AF');
  data.set('variant_updates[12][original_quantity]', '3');
  data.set('is_featured', '0');
  data.append('is_featured', '1');
  data.set('primary_photo', 'new:0');
  data.set('photo_colors[new:0]', '#3457AF');
  data.set('remove_images[]', '2');
  data.set('images[]', new Blob(['photo']), 'photo.webp');
  assert.deepEqual(draftFields(data), {
    name: 'Sepatu Baru',
    'variants[1][color]': '#3457AF',
    'variant_updates[12][original_quantity]': '3',
    is_featured: '1',
  });
});

test('custom colors accept shorthand and standard HEX codes only', () => {
  assert.equal(normalizeHex(' #3af '), '#33AAFF');
  assert.equal(normalizeHex('a0b1c2'), '#A0B1C2');
  for (const value of ['', 'not a color', '#fff0', '#12345678', '###abc']) {
    assert.equal(normalizeHex(value), '');
  }
});

test('photo crop respects portrait, landscape, zoom and original proportions', () => {
  assert.deepEqual(cropBounds(1600, 800, 1, 1, 0.5, 0.5), { left: 400, top: 0, width: 800, height: 800 });
  assert.deepEqual(cropBounds(800, 1600, 0.8, 2, 1, 1), { left: 400, top: 1100, width: 400, height: 500 });
  assert.deepEqual(cropBounds(1600, 800, 2, 1, 0.5, 0.5), { left: 0, top: 0, width: 1600, height: 800 });
});

test('pasted prices preserve rupiah amounts and reject ambiguous or malformed input', () => {
  for (const value of ['350000.00', 'Rp 350.000,00', '350.000', '350000']) {
    assert.equal(parseVariantPrice(value), '350000');
  }
  assert.equal(parseVariantPrice('0'), '0');
  assert.equal(parseVariantPrice(''), '');
  for (const value of ['1e6', '-10', '350,000', '350.50', '1.000.000.000']) {
    assert.equal(parseVariantPrice(value), null);
  }
});
