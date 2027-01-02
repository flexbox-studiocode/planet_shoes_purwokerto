import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';

const { chromium, firefox, webkit } = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');
const base = process.env.STOREFRONT_QA_URL;
const output = process.env.STOREFRONT_QA_OUTPUT;
const product = process.env.STOREFRONT_QA_PRODUCT;
assert(base && output && product, 'Set STOREFRONT_QA_URL, STOREFRONT_QA_OUTPUT and STOREFRONT_QA_PRODUCT.');
assert(['127.0.0.1', 'localhost'].includes(new URL(base).hostname), 'Use a local isolated QA instance.');
await mkdir(output, { recursive: true });
const fixture = state => '/pesanan/' + createHash('sha256').update('section-one-qa-' + state).digest('hex');
const results = [];
const engines = { chromium, firefox, webkit };
const widths = (process.env.STOREFRONT_QA_WIDTHS || '320,360,390,430,768,1024,1200,1280,1440,1920').split(',').map(Number);

async function go(page, route) {
  const response = await page.goto(base + route, { waitUntil: 'domcontentloaded' });
  assert.equal(response.status(), 200, route);
  const branch = page.locator('#branch-dialog');
  if (await branch.isVisible()) await branch.locator('[data-branch-select="purwokerto"]').first().click();
  await page.evaluate(() => document.fonts.ready);
  await page.locator('main').waitFor();
  await page.waitForLoadState('networkidle');
}

async function capture(page, label, engine, width) {
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready);
  await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  const metrics = await page.evaluate(() => ({
    viewport: innerWidth,
    documentWidth: document.documentElement.scrollWidth,
    title: document.querySelector('main h1')?.textContent?.trim(),
    brokenImages: [...document.images].filter(image => image.getAttribute('src') && image.complete && !image.naturalWidth).map(image => image.getAttribute('src')),
  }));
  results.push({ label, engine, width, ...metrics });
  await writeFile(path.join(output, 'results.json'), JSON.stringify(results, null, 2));
  assert(metrics.documentWidth <= width + 1, JSON.stringify({ label, engine, width, metrics }));
  assert.deepEqual(metrics.brokenImages, [], label + ' has broken loaded images');
  if ((width === 1200 || label === 'home-1280') && engine === 'chromium') {
    if (label.includes('home')) {
      const height = await page.evaluate(() => document.documentElement.scrollHeight);
      for (let offset = 0; offset < height; offset += 850) {
        await page.mouse.wheel(0, 850);
        await page.waitForTimeout(80);
      }
      await page.waitForLoadState('networkidle');
    }
    await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
    await page.screenshot({ path: path.join(output, label + '.jpg'), fullPage: true, type: 'jpeg', quality: 80, animations: 'disabled' });
  }
}

async function auditWidths(page, label, engine) {
  for (const width of widths) {
    await page.setViewportSize({ width, height: 900 });
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await capture(page, label + '-' + width, engine, width);
    if (label === 'home') {
      const original = width <= 760 || width >= 1280;
      assert.equal(await page.locator('#brand').isVisible(), original);
      assert.equal(await page.locator('.section-one-benefits').isVisible(), !original);
    }
  }
  await page.setViewportSize({ width: 1200, height: 900 });
}

for (const [engine, launcher] of Object.entries(engines)) {
  if (process.env.STOREFRONT_QA_ENGINE && process.env.STOREFRONT_QA_ENGINE !== engine) continue;
  const executablePath = process.env[engine.toUpperCase() + '_EXE'];
  const browser = await launcher.launch({ headless: true, ...(executablePath ? { executablePath } : {}) });
  const context = await browser.newContext({ viewport: { width: 1200, height: 900 }, reducedMotion: 'reduce' });
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  const homeResponse = await page.goto(base + '/', { waitUntil: 'domcontentloaded' });
  assert.equal(homeResponse.status(), 200);
  const firstVisit = page.locator('#branch-dialog[open]');
  await firstVisit.waitFor({ timeout: 15000 });
  await firstVisit.locator('[data-branch-select="purwokerto"]').first().click();
  await firstVisit.waitFor({ state: 'hidden' });
  await page.waitForLoadState('networkidle');
  await page.locator('#product-grid .product-card').first().waitFor();
  await capture(page, '01-home', engine, 1200);
  await page.locator('[data-hero-next]').click();
  assert(await page.locator('[data-hero-slide][aria-label="2 dari 7"]').isVisible());
  await page.locator('[data-hero-prev]').click();
  if (process.env.STOREFRONT_QA_HOME_ONLY === '1') {
    await auditWidths(page, 'home', engine);
    assert.deepEqual(errors, [], engine + ' page errors');
    await context.close();
    await browser.close();
    continue;
  }
  await page.getByRole('link', { name: 'Hubungi Kami', exact: true }).first().click();
  await page.waitForURL('**/kontak');
  await capture(page, '03-contact', engine, 1200);
  await page.getByRole('link', { name: 'Buat pengaduan' }).click();
  await page.waitForURL('**/pengaduan');
  await page.locator('[name=name]').fill('Pelanggan QA');
  await page.locator('[name=email]').fill('qa@example.test');
  await page.locator('[name=message]').fill('Pengujian formulir lokal');
  await page.locator('#complaint-draft input[type=checkbox]').check();
  await page.getByRole('button', { name: 'Siapkan pesan WhatsApp' }).click();
  assert(await page.locator('#complaint-result').isVisible());
  assert((await page.locator('#complaint-whatsapp').getAttribute('href')).startsWith('https://wa.me/628981103354?text='));
  // The prepared message is inspected locally and never opened or sent.
  await capture(page, '15-complaint', engine, 1200);
  await go(page, '/tentang');
  await capture(page, '02-profile', engine, 1200);
  await go(page, '/produk/' + product);
  await page.locator('#detail-form').waitFor();
  const size = page.locator('.size-buttons label').filter({ has: page.locator('input:not([disabled])') });
  await size.first().click();
  assert.match(await page.locator('.detail-caption').textContent(), /Stok tersedia/);
  await page.getByRole('button', { name: 'Panduan ukuran', exact: true }).first().focus();
  await page.keyboard.press('Enter');
  await page.locator('#size-dialog[open]').waitFor();
  await page.keyboard.press('Escape');
  await page.locator('#size-dialog[open]').waitFor({ state: 'hidden' });
  await capture(page, '04-product', engine, 1200);
  await page.getByRole('button', { name: 'Tambah ke keranjang' }).click();
  await page.waitForURL('**/keranjang');
  await page.locator('.cart-item').first().waitFor();
  assert.equal(await page.locator('.cart-item').count(), 1);
  assert.equal(await page.locator('#cart-count').textContent(), '1');
  await capture(page, '05-cart', engine, 1200);
  await auditWidths(page, 'cart-filled', engine);
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.getByRole('button', { name: /^Tambah / }).first().click(),
  ]);
  await page.locator('.cart-item .quantity span').first().waitFor();
  assert.equal(await page.locator('.cart-item .quantity span').first().textContent(), '2');
  assert.equal(await page.locator('#cart-count').textContent(), '2');
  await page.reload();
  assert.equal(await page.locator('.cart-item .quantity span').first().textContent(), '2');
  await page.getByRole('link', { name: 'Masuk untuk checkout' }).click();
  await page.waitForURL('**/checkout/masuk');
  await capture(page, '06-checkout-login', engine, 1200);
  await page.getByRole('link', { name: 'Lanjut sebagai tamu' }).click();
  await page.waitForURL('**/checkout');
  await page.locator('[name=recipient_name]').fill('Penerima QA');
  await page.locator('[name=recipient_phone]').fill('0800000000');
  await page.locator('[name=address]').fill('Alamat uji');
  await page.locator('[name=province]').fill('Jawa Tengah');
  await page.locator('[name=city]').fill('Banyumas');
  await page.locator('[name=district]').fill('Purwokerto');
  await page.locator('[name=village]').fill('Purwokerto');
  await page.locator('[name=postal_code]').fill('53100');
  await page.getByRole('button', { name: 'Hitung ongkir' }).click();
  await page.locator('#shipping-rates input').first().waitFor();
  assert.match(await page.locator('#shipping-rates').textContent(), /MOCK DEVELOPMENT/);
  await page.locator('#shipping-rates input').first().check();
  assert(await page.getByRole('button', { name: 'Lanjut ke pembayaran' }).isEnabled());
  await capture(page, '07-checkout', engine, 1200);
  await auditWidths(page, 'checkout', engine);
  // Only the isolated test server with the mock shipping provider reaches this step.
  await page.getByRole('button', { name: 'Lanjut ke pembayaran' }).click();
  await page.waitForURL('**/pesanan/**');
  await page.getByRole('heading', { name: 'Pilih pembayaran' }).waitFor();
  await capture(page, '08-payment-method', engine, 1200);
  await auditWidths(page, 'payment-method', engine);
  assert(await page.locator('input[value=mock]').isVisible());
  await page.locator('input[value=mock]').check();
  await page.locator('.checkout-confirm-check input').check();
  await page.getByRole('button', { name: 'Bayar pesanan' }).click();
  await page.getByRole('heading', { name: 'Menunggu pembayaran' }).waitFor();
  await capture(page, '09-pending', engine, 1200);
  for (const [state, label, heading] of [
    ['paid', '10-paid', 'Pembayaran diterima'],
    ['failed', '11-failed', 'Pembayaran belum berhasil'],
    ['expired', '12-expired', 'Waktu pembayaran habis'],
  ]) {
    await go(page, fixture(state));
    await page.getByRole('heading', { name: heading }).waitFor();
    await capture(page, label, engine, 1200);
  }
  await go(page, fixture('paid') + '?lacak=1');
  await page.getByRole('heading', { name: 'Lacak pesanan' }).waitFor();
  assert.equal(await page.locator('#tracking-number').textContent(), 'QA-SECTION01-RESI');
  if (engine === 'chromium') {
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await page.getByRole('button', { name: 'Salin resi' }).click();
    assert.equal(await page.evaluate(() => navigator.clipboard.readText()), 'QA-SECTION01-RESI');
  }
  await capture(page, '14-tracking', engine, 1200);
  for (const [label, route] of [
      ['home', '/'], ['profile', '/tentang'], ['contact', '/kontak'], ['complaint', '/pengaduan'],
      ['product', '/produk/' + product], ['cart-empty', '/keranjang'], ['login', '/checkout/masuk'],
      ['pending', fixture('pending')], ['paid', fixture('paid')], ['failed', fixture('failed')],
      ['expired', fixture('expired')], ['tracking', fixture('paid') + '?lacak=1'],
  ]) {
    await go(page, route);
    await auditWidths(page, label, engine);
  }
  assert.deepEqual(errors, [], engine + ' page errors');
  await context.close();
  await browser.close();
  await writeFile(path.join(output, 'results.json'), JSON.stringify(results, null, 2));
}
console.log('Browser checks completed: ' + results.length);
