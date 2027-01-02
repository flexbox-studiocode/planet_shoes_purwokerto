import test from 'node:test';
import assert from 'node:assert/strict';
import { products, sanitizeCart as clean, cartTotals as totals, filterProducts as filter, cartKey, matchesCategoryFilter } from '../../resources/js/catalog.js';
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

test('catalog sorts genuine sales, creation dates and discount ratios, and filters a matching variant', () => {
  const items = [
    { id: 'a', name: 'A', brand: 'QA', category: 'Shoe', price: 100, oldPrice: 200, createdAt: '2026-01-01', soldUnits: 3, sizes: ['42', '43'], colorOptions: [{ name: 'Black' }, { name: 'Red' }], variants: [{ size: '42', color: 'Black' }, { size: '43', color: 'Red' }] },
    { id: 'b', name: 'B', brand: 'QA', category: 'Shoe', price: 200, oldPrice: 250, createdAt: '2026-02-01', soldUnits: 10, sizes: ['42'], colorOptions: [{ name: 'Red' }], variants: [{ size: '42', color: 'Red' }] },
  ];
  assert.deepEqual(filter({ sort: 'popular' }, items).map(p => p.id), ['b', 'a']);
  assert.deepEqual(filter({ sort: 'newest' }, items).map(p => p.id), ['b', 'a']);
  assert.deepEqual(filter({ sort: 'discount' }, items).map(p => p.id), ['a', 'b']);
  assert.deepEqual(filter({ size: '42', color: 'Red' }, items).map(p => p.id), ['b']);
});

test('home category tab aliases match database category names without cross-category leakage', () => {
  assert.equal(matchesCategoryFilter('Sepatu Running', 'Running'), true);
  assert.equal(matchesCategoryFilter('Sepatu Trail Run', 'Running'), true);
  assert.equal(matchesCategoryFilter('Sepatu Lifestyle', 'Lifestyle'), true);
  assert.equal(matchesCategoryFilter('Sepatu Bola', 'Sepak Bola'), true);
  assert.equal(matchesCategoryFilter('Sepatu Futsal', 'Futsal'), true);
  assert.equal(matchesCategoryFilter('Sepatu Minisoccer', 'Mini Soccer'), true);
  assert.equal(matchesCategoryFilter('Sepatu Voli', 'Voli'), true);
  assert.equal(matchesCategoryFilter('SEPATU VOLY', 'Voli'), true);
  assert.equal(matchesCategoryFilter('Sepatu Basket', 'Basket'), true);
  assert.equal(matchesCategoryFilter('Kaos Kaki', 'Aksesoris'), true);
  assert.equal(matchesCategoryFilter('Bola Futsal', 'Aksesoris'), true);
  assert.equal(matchesCategoryFilter('Sepatu Bola', 'Aksesoris'), false);
  assert.equal(matchesCategoryFilter('Sepatu Running', 'Futsal'), false);
});
