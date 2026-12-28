import test from 'node:test';
import assert from 'node:assert/strict';
import { buildVariantMatrix, parseVariantPrice } from '../../resources/js/admin-products.js';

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

test('variant matrix deduplicates choices and preserves entered prices, stock and SKU', () => {
  const saved = [{ color:'Hitam', size:'40', price:'350000', quantity:'7', sku:'RUN-BLK-40' }];
  const rows = buildVariantMatrix('hitam, Putih, hitam', '40, 41, 40', saved);
  assert.equal(rows.length, 4);
  assert.equal(rows[0].price, '350000');
  assert.equal(rows[0].quantity, '7');
  assert.equal(rows[0].sku, 'RUN-BLK-40');
  assert.equal(rows[3].price, '');
});

test('one-dimensional variants and invalid matrices are handled explicitly', () => {
  assert.deepEqual(buildVariantMatrix('', 'One Size').map(({ color, size }) => ({ color, size })), [{ color:'', size:'One Size' }]);
  assert.throws(() => buildVariantMatrix('Hitam', ''), /Isi ukuran/);
  assert.throws(() => buildVariantMatrix('a'.repeat(33), '40'), /32 karakter/);
  assert.throws(() => buildVariantMatrix('Hitam,Putih', Array.from({ length:51 }, (_, i) => String(i)).join(',')), /100 kombinasi/);
});
