import test from 'node:test';
import assert from 'node:assert/strict';
import { products, sanitizeCart as clean, cartTotals as totals, filterProducts as filter, cartKey } from '../../resources/js/catalog.js';
import { catalogFixture } from '../Fixtures/catalog.mjs';
const sanitizeCart = value => clean(value, catalogFixture);
const cartTotals = value => totals(value, catalogFixture);
const filterProducts = value => filter(value, catalogFixture);

test('disconnected catalog exposes no demo products and drops old demo cart items', () => {
  assert.deepEqual(products, []);
  assert.deepEqual(clean([{ id: 'zen', size: '40', quantity: 2 }]), []);
  assert.deepEqual(filter({}), []);
});

test('cart rejects unavailable products, unknown products and invalid sizes', () => {
  assert.deepEqual(sanitizeCart([
    { id: 'kogyuku', size: '42', quantity: 1 },
    { id: 'unknown', size: '42', quantity: 1 },
    { id: 'morelia', size: '<script>', quantity: 1 },
    { id: 'morelia', size: '42', quantity: 1.5 },
    null, {}, 'invalid',
  ]), []);
});
test('cart merges the same variant while keeping sizes separate and capping quantity', () => {
  const cart = sanitizeCart([
    { id: 'morelia', size: '42', quantity: 70 },
    { id: 'morelia', size: '42', quantity: 70 },
    { id: 'morelia', size: '43', quantity: 2 },
  ]);
  assert.deepEqual(cart, [{ id: 'morelia', size: '42', quantity: 99 }, { id: 'morelia', size: '43', quantity: 2 }]);
  assert.notEqual(cartKey('morelia', '42'), cartKey('morelia', '43'));
});
test('cart totals are computed from catalog prices rather than stored prices', () => {
  assert.deepEqual(cartTotals([{ id: 'zen', size: '40', quantity: 2, price: 1 }]), {
    quantity: 2, retail: 737600, subtotal: 577600, discount: 160000,
  });
});
test('search matches all query words independent of case', () => {
  assert.deepEqual(filterProducts({ query: 'KANKY running' }).map(p => p.id), ['zen']);
  assert.deepEqual(filterProducts({ query: 'not-in-the-catalog' }), []);
});
test('category, size, brand, price range and sort combine correctly', () => {
  assert.deepEqual(filterProducts({ category: 'Running', brand: 'Kanky', size: '40', minimum: 200000, maximum: 300000 }).map(p => p.id), ['zen']);
  assert.deepEqual(filterProducts({ size: 'One size' }).map(p => p.id), ['spark']);
  assert.deepEqual(filterProducts({ category: 'Running', maximum: 100000 }), []);
  const low = filterProducts({ sort: 'low' });
  assert.ok(low.every((p,i) => !i || low[i-1].price <= p.price));
});
