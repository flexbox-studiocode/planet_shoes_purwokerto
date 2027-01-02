import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';

const { chromium, firefox, webkit } = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');
const base = process.env.STOREFRONT_QA_URL;
const output = process.env.STOREFRONT_QA_OUTPUT;
const product = process.env.STOREFRONT_QA_PRODUCT;
const email = process.env.STOREFRONT_QA_EMAIL;
const password = process.env.STOREFRONT_QA_PASSWORD;
assert(base && output && product && email && password, 'Set local fixture URL, output, product and customer credentials.');
assert(['127.0.0.1', 'localhost'].includes(new URL(base).hostname), 'Only use an isolated local Laravel instance.');
await mkdir(output, { recursive: true });

const engine = process.env.STOREFRONT_QA_ENGINE || 'chromium';
const executablePath = process.env[engine.toUpperCase() + '_EXE'];
const browser = await { chromium, firefox, webkit }[engine].launch({ headless: true, ...(executablePath ? { executablePath } : {}) });
const context = await browser.newContext({ viewport: { width: 390, height: 844 }, hasTouch: true, reducedMotion: 'reduce' });
const page = await context.newPage();
const widths = (process.env.STOREFRONT_QA_WIDTHS || '320,360,390,430,768,1024,1200,1280,1440,1920').split(',').map(Number);
const result = { engine, checks: [], actions: [], errors: [] };
const orderRoute = state => '/pesanan/' + createHash('sha256').update('section-one-qa-' + state).digest('hex');
const paidWithoutResi = '/pesanan/' + createHash('sha256').update('section-six-qa-paid-no-resi').digest('hex');
page.on('pageerror', error => result.errors.push(page.url() + ': ' + error.message));

async function record() {
  await writeFile(path.join(output, 'results.json'), JSON.stringify(result, null, 2));
}
async function go(route) {
  const response = await page.goto(base + route, { waitUntil: 'domcontentloaded' });
  assert.equal(response.status(), 200, route);
  await page.waitForLoadState('networkidle');
  const branch = page.locator('#branch-dialog[open]');
  if (await branch.isVisible()) await branch.locator('[data-branch-select="purwokerto"]').first().click();
  await page.locator('main').waitFor();
}
async function capture(label, width) {
  await page.setViewportSize({ width, height: 844 });
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready);
  await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  const metrics = await page.evaluate(() => ({
    width: innerWidth,
    documentWidth: document.documentElement.scrollWidth,
    bottomNavVisible: Boolean(document.querySelector('.section-six-bottom-nav')?.getClientRects().length),
    accountVisible: Boolean(document.querySelector('#open-account')?.getClientRects().length),
    visibleMobileIcons: [...document.querySelectorAll('.section-six-header-icon,.section-six-menu-icon,.section-six-nav-icon img')].filter(image => image.getClientRects().length && getComputedStyle(image).visibility === 'visible' && image.naturalWidth > 0).length,
    broken: [...document.images].filter(image => image.getAttribute('src') && image.complete && !image.naturalWidth).map(image => image.getAttribute('src')),
  }));
  result.checks.push({ label, ...metrics });
  await record();
  if (metrics.documentWidth > width + 1) {
    metrics.overflowElements = await page.evaluate(() => [...document.querySelectorAll('body *')].filter(el => {
      const bounds = el.getBoundingClientRect();
      return bounds.width && bounds.right > innerWidth + 1 && getComputedStyle(el).position !== 'fixed';
    }).slice(0, 20).map(el => ({ tag: el.tagName, name: el.className?.baseVal || el.className, right: Math.round(el.getBoundingClientRect().right) })));
    await record();
  }
  assert(metrics.documentWidth <= width + 1, JSON.stringify({ label, ...metrics }));
  assert.equal(metrics.bottomNavVisible, width <= 760, label + ' mobile nav');
  if (width <= 760) {
    assert(metrics.accountVisible, label + ' mobile account action');
    assert.equal(metrics.visibleMobileIcons, 8, label + ' mobile icon visibility');
  }
  assert.deepEqual(metrics.broken, [], label + ' image errors');
  if (width === 390) {
    if (label.startsWith('home')) {
      const height = await page.evaluate(() => document.documentElement.scrollHeight);
      for (let offset = 0; offset < height; offset += 750) {
        await page.mouse.wheel(0, 750);
        await page.waitForTimeout(85);
      }
      await page.waitForLoadState('networkidle');
    }
    await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
    await page.screenshot({ path: path.join(output, label + '-390.jpg'), fullPage: true, type: 'jpeg', quality: 85, animations: 'disabled' });
  }
}
async function audit(label) {
  for (const width of widths) await capture(label, width);
  await page.setViewportSize({ width: 390, height: 844 });
}
async function addProduct(slug) {
  await go('/produk/' + slug);
  await page.locator('#detail-form').waitFor();
  await page.locator('.size-buttons label').filter({ has: page.locator('input:not([disabled])') }).first().click();
  await page.getByRole('button', { name: 'Tambah ke keranjang' }).click();
  await page.waitForURL('**/keranjang');
  await page.locator('.cart-item').first().waitFor();
  await page.waitForLoadState('networkidle');
}
async function fillShipping() {
  await page.locator('[name=recipient_name]').fill('Penerima QA');
  await page.locator('[name=recipient_phone]').fill('0800000000');
  await page.locator('[name=address]').fill('Alamat uji terisolasi');
  await page.locator('[name=province]').fill('Jawa Tengah');
  await page.locator('[name=city]').fill('Banyumas');
  await page.locator('[name=district]').fill('Purwokerto');
  await page.locator('[name=village]').fill('Purwokerto');
  await page.locator('[name=postal_code]').fill('53100');
  await page.getByRole('button', { name: 'Hitung ongkir' }).click();
  await page.locator('#shipping-rates input').first().waitFor();
  assert.match(await page.locator('#shipping-rates').textContent(), /MOCK DEVELOPMENT/);
  await page.locator('#shipping-rates input').first().check();
}

try {
  await go('/');
  await page.locator('[data-hero-slide][aria-label="1 dari 7"]:not([hidden])').waitFor();
  await page.locator('#product-grid .product-card').first().waitFor();
  assert.equal(await page.locator('[data-mobile-section=home]').getAttribute('aria-current'), 'page');
  await audit('home-30');
  await page.locator('.hero-prev').click();
  await page.locator('[data-hero-slide][aria-label="7 dari 7"]:not([hidden])').waitFor();
  await page.locator('.hero-next').click();
  await page.locator('[data-hero-slide][aria-label="1 dari 7"]:not([hidden])').waitFor();
  await page.locator('.navigation > summary').click();
  await page.locator('#mobile-nav-dialog[open]').waitFor();
  await page.locator('[data-mobile-language=en]').click();
  await page.waitForFunction(() => document.getElementById('language-code')?.textContent === 'EN');
  await page.locator('[data-mobile-language=id]').click();
  await page.waitForFunction(() => document.getElementById('language-code')?.textContent === 'ID');
  await page.locator('.section-six-layout-link:not([hidden])').click();
  await page.waitForURL('**/?tampilan=ringkas');
  await page.locator('.section-one-benefits').waitFor();
  await page.locator('[data-hero-slide][aria-label="1 dari 7"]:not([hidden])').waitFor();
  await audit('home-01-compact');
  await page.locator('.navigation > summary').click();
  await page.locator('.section-six-layout-link:not([hidden])').click();
  await page.waitForURL(base + '/');
  await page.waitForLoadState('networkidle');
  await page.locator('[data-mobile-section=catalog]').click();
  await page.waitForURL('**/katalog');
  await page.locator('#catalog-grid .product-card').first().waitFor();
  assert.equal(await page.locator('[data-mobile-section=catalog]').getAttribute('aria-current'), 'page');
  await audit('catalog-31');
  await page.locator('#mobile-catalog-filter').click();
  assert.equal(await page.locator('#mobile-catalog-filter').getAttribute('aria-expanded'), 'true');
  const choice = page.locator('#catalog-brands label').filter({ has: page.locator('input[value]:not([value=""])') }).first();
  await choice.click();
  await page.locator('#catalog-active button').first().waitFor();
  await page.getByRole('button',{name:'Tutup filter',exact:true}).click();
  await page.locator('#mobile-filter-dialog[open]').waitFor({state:'hidden'});
  assert.equal(await page.locator('#mobile-catalog-filter').getAttribute('aria-expanded'), 'false');
  await page.locator('#catalog-active button').first().click();
  await page.locator('#catalog-sort').selectOption('low');
  assert.match(page.url(), /sort=low/);
  result.actions.push('Home carousels, alternate layout, bottom navigation, mobile filter toggle, chip, sorting');
  await page.locator('#open-search').click();
  await page.locator('#query').fill('QA Storefront verified');
  await page.locator('#search-form button[type=submit]').click();
  await page.waitForURL('**/katalog?q=*');
  await page.locator('#catalog-grid .product-card').first().waitFor();
  await audit('search-26');
  await page.locator('#catalog-query').fill('inexistent-section06-qa');
  await page.locator('#catalog-search button[type=submit]').click();
  await page.locator('#catalog-empty').waitFor();
  await audit('search-27-empty');
  await page.locator('#catalog-reset').click();
  await page.locator('#catalog-grid .product-card').first().waitFor();
  result.actions.push('Header search, search results, empty-state reset');
  await page.locator('[data-mobile-section=event]').click();
  await page.waitForURL('**/kegiatan');
  await page.waitForLoadState('networkidle');
  assert.equal(await page.locator('[data-mobile-section=event]').getAttribute('aria-current'), 'page');
  await page.locator('[data-mobile-section=account]').click();
  await page.waitForURL('**/masuk');
  await page.waitForLoadState('networkidle');
  assert(await page.locator('#account-email').isVisible());
  result.actions.push('Mobile language switch and real event/account destinations');
  await go('/produk/' + product);
  await page.locator('#detail-form').waitFor();
  await audit('product-32-04');
  await page.getByRole('button', { name: 'Panduan ukuran', exact: true }).first().click();
  await page.locator('#size-dialog[open]').waitFor();
  await page.getByRole('link', { name: 'Lihat panduan ukuran lengkap' }).click();
  await page.waitForURL('**/panduan-ukuran');
  await audit('size-25');
  await page.locator('#size-guide-return').click();
  await page.waitForURL('**/produk/' + product);
  await page.waitForLoadState('networkidle');
  result.actions.push('Data-backed product, size guide dialog, complete guide and return');
  await go('/keranjang');
  await page.getByRole('heading', { name: 'Keranjang masih kosong' }).waitFor();
  await audit('cart-28-empty');
  await addProduct(product);
  await audit('cart-33-05');
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.getByRole('button', { name: /^Tambah / }).first().click(),
  ]);
  assert.equal(await page.locator('.cart-item .quantity span').first().textContent(), '2');
  await page.reload();
  await page.locator('.cart-item .quantity span').first().waitFor();
  assert.equal(await page.locator('.cart-item .quantity span').first().textContent(), '2');
  await page.getByRole('link', { name: 'Lanjut checkout' }).click();
  await page.waitForURL('**/checkout');
  await fillShipping();
  await audit('checkout-34-guest');
  assert(await page.getByRole('button', { name: 'Lanjut ke pembayaran' }).isEnabled());
  await page.getByRole('button', { name: 'Lanjut ke pembayaran' }).click();
  await page.waitForURL('**/pesanan/**');
  await page.getByRole('heading', { name: 'Pilih pembayaran' }).waitFor();
  await audit('payment-35-08');
  const mock = page.locator('input[value=mock]');
  assert(await mock.isVisible(), 'Only test with the mock payment method.');
  await mock.check();
  await page.locator('.checkout-confirm-check input').check();
  await page.getByRole('button', { name: 'Bayar pesanan' }).click();
  await page.getByRole('heading', { name: 'Menunggu pembayaran' }).waitFor();
  await audit('payment-09-pending');
  result.actions.push('Cart quantity persistence, guest checkout, mock shipping and mock payment');
  await go(paidWithoutResi);
  await page.getByRole('heading', { name: 'Pembayaran diterima' }).waitFor();
  await audit('payment-10-no-resi');
  await page.getByRole('link', { name: 'Lacak pesanan', exact: true }).click();
  await page.locator('#tracking-number').waitFor();
  assert.equal(await page.locator('#tracking-number').textContent(), 'Belum tersedia');
  await audit('tracking-no-resi');
  await go(orderRoute('paid'));
  await page.getByRole('heading', { name: 'Pembayaran diterima' }).waitFor();
  await audit('payment-10-tracked');
  await page.getByRole('link', { name: 'Lacak pesanan', exact: true }).click();
  await page.locator('#tracking-number').waitFor();
  assert.equal(await page.locator('#tracking-number').textContent(), 'QA-SECTION01-RESI');
  await audit('tracking-with-resi');
  result.actions.push('Confirmed fixture payment with and without shipment, tracking status and history');
  await go('/masuk');
  await page.locator('#account-email').fill(email);
  await page.locator('#account-password').fill(password);
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await page.waitForURL('**/akun');
  await page.locator('[data-account-panel=profil]').waitFor();
  await page.waitForLoadState('networkidle');
  assert.equal(await page.locator('[data-mobile-section=account]').getAttribute('aria-current'), 'page');
  await addProduct(product);
  await audit('cart-05-signed-in');
  await page.getByRole('link', { name: 'Lanjut checkout' }).click();
  await page.waitForURL('**/checkout');
  assert.match(await page.locator('.checkout-mode-banner').textContent(), /Masuk sebagai/);
  await fillShipping();
  await audit('checkout-07-signed-in');
  result.actions.push('Authenticated customer checkout form and real account identity');
  await go('/keranjang');
  await page.locator('.cart-item button[data-remove]').first().click();
  await page.locator('.cart-item').waitFor({ state: 'detached' });
  if (process.env.STOREFRONT_QA_STOCK_PHP) {
    const updateStock = mode => execFileSync(process.env.STOREFRONT_QA_STOCK_PHP, ['tests/Browser/section-six-seed.php', mode], { stdio: 'pipe' });
    updateStock('stock-restore');
    await addProduct('qa-section06-stock');
    try {
      updateStock('stock-out');
      await page.reload();
      await page.getByRole('heading', { name: 'Periksa kembali keranjangmu' }).waitFor();
      assert(await page.locator('.section-six-stock-alert').isVisible());
      assert.equal(await page.getByRole('link', { name: 'Lanjut checkout' }).count(), 0);
      await audit('cart-13-stock-changed');
      await page.getByRole('link', { name: 'Selesaikan perubahan stok' }).click();
      assert.match(page.url(), /#page-cart-items$/);
      await page.locator('.cart-item button[data-remove]').first().click();
      await page.getByRole('heading', { name: 'Keranjang masih kosong' }).waitFor();
      result.actions.push('Isolated stock adjustment, disabled checkout, review and remove unavailable item');
    } finally {
      updateStock('stock-restore');
    }
  }
  await record();
  assert.deepEqual(result.errors, []);
  console.log(engine + ': ' + result.checks.length + ' layout/state checks; ' + result.actions.length + ' interaction groups.');
} finally {
  await context.close();
  await browser.close();
}
