import assert from 'node:assert/strict';
import { test } from 'node:test';
import { normalizeProduct } from '../../resources/js/catalog.js';

test('server variant identities, named colors and inventory survive storefront normalization', () => {
  const product = normalizeProduct({
    id: 1,
    name: 'Product fixture',
    variants: [
      { id: 51, size: '42', color: 'Hitam', price: '123000.00', compare_at_price: '150000.00', inventory: { quantity_on_hand: 4 } },
      { id: 52, size: '43', color: 'Putih', price: '137000.00', inventory: { quantity_on_hand: 0 } },
    ],
  });
  assert.deepEqual(product.variants.map(variant => variant.id), [51, 52]);
  assert.deepEqual(product.sizeStock, { 42: 4, 43: 0 });
  assert.deepEqual(product.colorOptions.map(color => color.name), ['Hitam', 'Putih']);
  assert.equal(product.price, 123000);
  assert.equal(product.oldPrice, 150000);
  assert.equal(product.soldOut, false);
});

test('empty real inventory renders an unavailable product without demo stock', () => {
  const product = normalizeProduct({
    id: 2,
    name: 'Unavailable fixture',
    variants: [{ id: 53, size: '42', price: '123000.00', inventory: { quantity_on_hand: 0 } }],
  });
  assert.equal(product.soldOut, true);
  assert.equal(product.sizeStock['42'], 0);
});
