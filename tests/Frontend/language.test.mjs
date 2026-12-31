import test from 'node:test';
import assert from 'node:assert/strict';
import { translate } from '../../resources/js/language.js';
import { navigationCategories, categoryContext } from '../../resources/js/taxonomy.js';

test('English covers navigation, categories, account forms and empty states', () => {
  for (const [id, en] of [
    ['Beranda', 'Home'], ['Tentang Kami', 'About Us'], ['Sepatu Running', 'Running Shoes'],
    ['Konfirmasi kata sandi', 'Confirm password'], ['Katalog sedang disiapkan', 'Our catalog is on its way'],
    ['Kenali Planet Shoes.', 'Discover Planet Shoes.'], ['Event Planet Shoes', 'Planet Shoes Events'],
    ['Cari produk, brand, atau kategori', 'Search products, brands or categories'],
    ['Pertanyaan umum', 'Frequently asked questions'], ['Hubungi toko', 'Contact store'],
    ['Keranjang masih kosong', 'Your bag is empty'], ['Mulai belanja', 'Start shopping'],
  ]) {
    assert.equal(translate(id, 'en'), en);
    assert.equal(translate(id, 'id'), id);
  }
});

test('all catalog category descriptions have English translations', () => {
  for (const category of navigationCategories) {
    const description = categoryContext(category.value).description;
    assert.notEqual(translate(description, 'en'), description, category.value);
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

test('category links, collection counts and singular products use complete English copy', () => {
  assert.equal(translate('Semua produk →', 'en'), 'All products →');
  assert.equal(translate('49 brand · 23 kategori', 'en'), '49 brands · 23 categories');
  assert.equal(translate('49 brand • 23 kategori', 'en'), '49 brands • 23 categories');
  assert.equal(translate('Buka keranjang, 1 produk', 'en'), 'Open bag, 1 product');
  assert.equal(translate('1 produk', 'en'), '1 product');
  assert.equal(translate('1 item dalam keranjangmu.', 'en'), '1 item in your bag.');
  assert.equal(translate('Semua produk →', 'id'), 'Semua produk →');
});

test('storefront customer pages and dynamic order, catalog, product and profile messages have English copy', () => {
  for (const [id, en] of [
    ['Jam buka', 'Opening hours'], ['Pengaduan', 'Complaints'], ['Paling relevan', 'Most relevant'],
    ['Ukur panjang kaki sebelum memilih ukuran sepatu.', 'Measure your foot length before choosing a shoe size.'],
    ['Sudah punya akun?', 'Already have an account?'], ['Email tujuan', 'Recipient email'],
    ['Periksa kembali pesananmu', 'Review your order'], ['Pilih provinsi', 'Select a province'],
    ['Alamat tersimpan', 'Saved addresses'], ['Pengaturan akun', 'Account settings'], ['Detail pesanan', 'Order details'],
    ['Konfirmasi kata sandi baru belum cocok.', 'The new passwords do not match.'], ['Halaman tidak ditemukan', 'Page not found'],
    ['Menampilkan 2 pesanan', 'Showing 2 orders'], ['1 hasil untuk “sepatu merah”', '1 result for “sepatu merah”'],
    ['Diskon produk', 'Product discount'], ['Diskon produk (37%)', 'Product discount (37%)'],
    ['Ukuran dipilih: 42 · Stok tersedia: 1 pasang.', 'Selected size: 42 · 1 pair available.'],
    ['Hitam · EU 39', 'Black · EU 39'], ['Adidas / Sepatu Voli', 'Adidas / Volleyball Shoes'],
    ['ID akun #1 · Bergabung 22 Desember 2026', 'Account ID #1 · Joined 22 December 2026'],
    ['Pesanan: Dikirim', 'Order: Shipped'], ['Ubah alamat: Rumah Saya', 'Edit address: Rumah Saya'],
    ['Terima kasih, Reiner. Berikut ringkasan pesananmu.', 'Thank you, Reiner. Here is your order summary.'],
  ]) {
    assert.equal(translate(id, 'en'), en, id);
    assert.equal(translate(id, 'id'), id, id);
  }
});
