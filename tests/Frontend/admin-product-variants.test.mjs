import test from 'node:test';
import assert from 'node:assert/strict';
import { parseVariantPrice } from '../../resources/js/admin-products.js';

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
