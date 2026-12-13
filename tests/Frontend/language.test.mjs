import test from 'node:test';
import assert from 'node:assert/strict';
import { translate } from '../../resources/js/language.js';

test('English covers navigation, categories, account forms and empty states', () => {
  for (const [id, en] of [
    ['Beranda', 'Home'], ['Tentang Kami', 'About Us'], ['Sepatu Running', 'Running Shoes'],
    ['Konfirmasi kata sandi', 'Confirm password'], ['Katalog sedang disiapkan', 'Our catalog is on its way'],
    ['Kenali Planet Shoes.', 'Discover Planet Shoes.'], ['Event Planet Shoes', 'Planet Shoes Events'],
    ['Cari produk, brand, atau kategori', 'Search products, brands or categories'],
  ]) {
    assert.equal(translate(id, 'en'), en);
    assert.equal(translate(id, 'id'), id);
  }
});

test('dynamic counts and carousel announcements are translated without changing brand names or search input', () => {
  assert.equal(translate('3 dari 49 merek', 'en'), '3 of 49 brands');
  assert.equal(translate('2 dari 2: Koleksi sepatu hitam', 'en'), '2 of 2: Black shoe collection');
  assert.equal(translate('Buka keranjang, 0 produk', 'en'), 'Open bag, 0 products');
  assert.equal(translate('Lihat semua Nike', 'en'), 'View all Nike');
  assert.equal(translate('Pencarian: sepatu merah & Nike', 'en'), 'Search: sepatu merah & Nike');
  assert.equal(translate('Nike', 'en'), 'Nike');
  assert.equal(translate('/katalog?category=Sepak%20Bola', 'en'), '/katalog?category=Sepak%20Bola');
});

test('translation preserves whitespace and uppercase headings', () => {
  assert.equal(translate('  Semua Produk \n', 'en'), '  All products \n');
  assert.equal(translate('SEMUA PRODUK', 'en'), 'ALL PRODUCTS');
  assert.equal(translate('BELANJA BERDASARKAN BRAND', 'en'), 'SHOP BY BRAND');
});
