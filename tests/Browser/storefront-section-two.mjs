import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';

const { chromium, firefox, webkit } = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');
const base = process.env.STOREFRONT_QA_URL;
const output = process.env.STOREFRONT_QA_OUTPUT;
const product = process.env.STOREFRONT_QA_PRODUCT;
const email = process.env.STOREFRONT_QA_EMAIL;
const password = process.env.STOREFRONT_QA_PASSWORD;
assert(base && output && product && email && password, 'Use local QA fixtures and credentials from the environment.');
assert(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
await mkdir(output, { recursive: true });
const widths = (process.env.STOREFRONT_QA_WIDTHS || '320,360,390,430,768,1024,1200,1280,1440,1920').split(',').map(Number);
const paid = '/pesanan/' + createHash('sha256').update('section-one-qa-paid').digest('hex');
const results = [];
const actions = [];
const engine = process.env.STOREFRONT_QA_ENGINE || 'chromium';
const browser = await { chromium, firefox, webkit }[engine].launch({
  headless: true, ...(process.env[engine.toUpperCase() + '_EXE'] ? { executablePath: process.env[engine.toUpperCase() + '_EXE'] } : {}),
});
const context = await browser.newContext({ viewport: { width: 1200, height: 900 }, reducedMotion: 'reduce' });
const page = await context.newPage();
const errors = [];
page.on('pageerror', error => errors.push(page.url() + ': ' + error.message));
async function go(route) {
  const result = await page.goto(base + route, { waitUntil: 'domcontentloaded' });
  assert.equal(result.status(), 200, route);
  await page.waitForLoadState('networkidle');
  const branch = page.locator('#branch-dialog[open]');
  if (await branch.isVisible()) {
    await branch.locator('[data-branch-select="purwokerto"]').first().click();
  }
  await page.locator('main').waitFor();
}
async function capture(label) {
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready);
  await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  const metrics = await page.evaluate(() => ({
    width: innerWidth,
    documentWidth: document.documentElement.scrollWidth,
    heading: [...document.querySelectorAll('main h1')].find(el => el.getClientRects().length)?.textContent.trim(),
    broken: [...document.images].filter(el => el.getAttribute('src') && el.complete && !el.naturalWidth).map(el => el.getAttribute('src')),
  }));
  results.push({ engine, label, ...metrics });
  await writeFile(path.join(output, 'results.json'), JSON.stringify({ results, actions, errors }, null, 2));
  assert(metrics.documentWidth <= metrics.width + 1, JSON.stringify({ label, ...metrics }));
  assert.deepEqual(metrics.broken, [], label);
  if (metrics.width === 1200 || metrics.width === 390 || (metrics.width === 1280 && label.startsWith('03-'))) {
    if (!label.includes('draft-detail')) await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
    await page.screenshot({ path: path.join(output, label + '-' + metrics.width + '.jpg'), fullPage: true, type: 'jpeg', quality: 85, animations: 'disabled' });
  }
}
async function audit(label) {
  for (const width of widths) {
    await page.setViewportSize({ width, height: 900 });
    await capture(label);
  }
  await page.setViewportSize({ width: 1200, height: 900 });
}
const card = page.locator('#catalog-grid .product-card').filter({ has: page.locator('a[href="/produk/' + product + '"]') });
const filter = (name, value) => page.locator('#catalog-filters label').filter({ has: page.locator('input[name="' + name + '"][value="' + value.replaceAll('"', '\\"') + '"]') });
async function panel(key) {
  await page.locator('.account-hub-nav [data-account-nav="' + key + '"]').click();
  await page.locator('[data-account-panel="' + key + '"]').waitFor();
}
try {
  await go('/katalog');
  await card.waitFor();
  const fixtureData = await page.evaluate(slug => window.__PLANET_SHOES_CATALOG__.find(entry => entry.slug === slug), product);
  assert(fixtureData);
  await audit('02-01-catalog');
  await filter('category', fixtureData.category.name).click();
  assert(await card.isVisible());
  assert(await page.locator('#catalog-active button').count());
  await page.locator('#catalog-active button').first().click();
  await filter('brand', fixtureData.brand.name).click();
  assert(await card.isVisible());
  await filter('size', fixtureData.variants[0].size).click();
  assert(await card.isVisible());
  const color = fixtureData.variants.find(variant => variant.color)?.color;
  if (color) {
    await filter('color', color).click();
    assert(await card.isVisible());
  }
  await page.locator('[name=minimum]').fill('999999999');
  await page.locator('[name=minimum]').press('Tab');
  await page.locator('#catalog-empty').waitFor();
  await page.locator('#catalog-reset').click();
  await card.waitFor();
  const availableColor = page.locator('#catalog-colors .filter-option').filter({has:page.locator('input[value]:not([value=""])')}).first();
  if (await availableColor.count()) {
    const selectedColor = await availableColor.locator('input').inputValue();
    await availableColor.click();
    assert.match(page.url(), /color=/);
    assert(await page.locator('#catalog-grid .product-card').count());
    await page.getByRole('button', {name:'Hapus filter ' + selectedColor,exact:true}).click();
  }
  for (const value of ['low', 'high', 'newest', 'popular', 'discount']) {
    await page.locator('#catalog-sort').selectOption(value);
    assert.match(page.url(), new RegExp('sort=' + value));
    const prices = await page.locator('#catalog-grid .prices strong').allTextContents();
    const numbers = prices.map(price => Number(price.replace(/\D/g, '')));
    if (value === 'low') assert(numbers.every((v, i) => i === 0 || numbers[i - 1] <= v));
    if (value === 'high') assert(numbers.every((v, i) => i === 0 || numbers[i - 1] >= v));
  }
  await page.reload();
  assert.equal(await page.locator('#catalog-sort').inputValue(), 'discount');
  await capture('04-01-sort');
  actions.push('Catalog category, brand, size, price, optional real color, removable chip, reset, all sort controls, reload');
  for (const [label, category] of [['02-02-lifestyle', 'Lifestyle'], ['02-03-running', 'Running'], ['02-04-accessories', 'Aksesoris']]) {
    await go('/katalog?category=' + encodeURIComponent(category));
    assert(await page.locator('#catalog-active button').count());
    await audit(label);
  }
  await go('/katalog?q=' + encodeURIComponent(fixtureData.name));
  await card.waitFor();
  await audit('02-25-search');
  await page.locator('#catalog-query').fill('inexistent-qa-term-123456');
  await page.locator('#catalog-search button').click();
  await page.locator('#catalog-empty').waitFor();
  await audit('02-26-empty-search');
  await page.locator('#catalog-reset').click();
  await card.waitFor();
  actions.push('Search results, no-result state, reset');
  await go('/brand');
  await page.locator('#brand-product-grid .product-card').first().waitFor();
  await page.locator('#brand-directory-query').fill(fixtureData.brand.name);
  await page.locator('#brand-directory a').filter({hasText:fixtureData.brand.name}).first().click();
  await page.waitForURL(url => url.searchParams.get('brand') === fixtureData.brand.name);
  await page.locator('#brand-product-grid a[href="/produk/' + product + '"]').first().waitFor();
  await page.locator('#brand-sort').selectOption('low');
  assert.match(page.url(), /sort=low/);
  await audit('02-19-brand');
  await go('/produk/' + product);
  await page.getByRole('button', {name:'Panduan ukuran',exact:true}).first().click();
  await page.locator('#size-dialog[open]').waitFor();
  await page.getByRole('link', {name:'Lihat panduan ukuran lengkap'}).click();
  await page.waitForURL('**/panduan-ukuran');
  await audit('02-24-size-guide');
  await page.locator('#size-guide-return').click();
  await page.waitForURL('**/produk/' + product);
  await page.waitForLoadState('networkidle');
  actions.push('Brand collection and sort, size guide pointer navigation and return');
  await go('/kegiatan');
  await page.locator('a[href="/kegiatan/qa-phase-two-event"]').first().waitFor();
  await audit('02-20-events');
  await page.locator('a[href="/kegiatan/qa-phase-two-event"]').first().click();
  await page.waitForURL('**/kegiatan/qa-phase-two-event');
  assert.match(await page.locator('main h1').textContent(), /Komunitas QA/);
  await audit('02-21-event-detail');
  await page.getByRole('link',{name:'Kembali ke daftar event'}).click();
  await page.waitForURL('**/kegiatan');
  await page.waitForLoadState('networkidle');
  await go('/kegiatan/sunday-5k-run');
  await capture('02-21-event-concept');
  await go(paid + '?detail=1');
  await page.getByRole('heading',{name:'Detail pesanan'}).waitFor();
  await audit('02-16-order-detail');
  await page.getByRole('link',{name:'Lacak pengiriman'}).click();
  await page.locator('#tracking-number').waitFor();
  assert.equal(await page.locator('#tracking-number').textContent(), 'QA-SECTION01-RESI');
  await page.waitForLoadState('networkidle');
  actions.push('Published event list/detail, order detail and verified tracking');
  await go('/pengaduan');
  await audit('02-22-complaint');
  await page.locator('#complaint-draft [name=name]').fill('Pelanggan QA');
  await page.locator('#complaint-draft [name=email]').fill(email);
  await page.locator('#complaint-draft [name=message]').fill('Pengujian draf, tidak dikirim.');
  await page.locator('#complaint-draft input[type=checkbox]').check();
  await page.getByRole('button',{name:'Siapkan pesan WhatsApp'}).click();
  await page.locator('#complaint-result').waitFor();
  assert.match(await page.locator('#complaint-result-message').textContent(), /Pengujian draf/);
  assert.match(await page.locator('#complaint-whatsapp').getAttribute('href'), /wa.me/);
  await audit('02-23-complaint-local-status');
  await page.locator('#complaint-edit').click();
  assert.equal(await page.locator('#complaint-draft [name=message]').inputValue(), 'Pengujian draf, tidak dikirim.');
  actions.push('Public complaint draft review and edit without sending');
  await go('/daftar');
  await audit('02-13-register');
  await go('/masuk');
  await audit('02-12-login');
  await page.getByRole('link',{name:'Lupa kata sandi?'}).click();
  await page.waitForURL('**/akun/lupa-kata-sandi');
  await audit('02-14-forgot');
  await page.locator('#forgot-email').fill(email);
  await page.getByRole('button',{name:'Kirim tautan reset'}).click();
  await page.getByRole('heading',{name:'Periksa emailmu'}).waitFor();
  await audit('02-15-reset-confirmation');
  await page.getByRole('link',{name:'Kembali ke halaman masuk'}).click();
  await page.waitForURL('**/masuk');
  await page.locator('#account-email').fill(email);
  await page.locator('#account-password').fill(password);
  await page.getByRole('button',{name:'Masuk',exact:true}).click();
  await page.waitForURL('**/akun');
  await page.locator('[data-account-panel=profil]').waitFor();
  await audit('03-01-profile');
  await panel('pesanan');
  await audit('03-02-orders');
  await panel('alamat');
  await page.locator('#addr-province:not([disabled])').waitFor();
  await audit('03-03-addresses');
  const label = 'QA Phase 2 ' + Date.now();
  await page.locator('#addr-label').fill(label);
  await page.locator('#addr-recipient').fill('Penerima QA');
  await page.locator('#addr-phone').fill('081200000000');
  for (const id of ['addr-province', 'addr-city', 'addr-district', 'addr-subdistrict']) {
    const select = page.locator('#' + id);
    await select.locator('option[value]:not([value=""])').first().waitFor({ state:'attached' });
    await select.selectOption({ index: 1 });
  }
  await page.locator('#addr-postal').fill('53100');
  await page.locator('#addr-street').fill('Alamat pengujian terisolasi');
  await page.locator('[data-address-submit]').click();
  let address = page.locator('[data-address-card]').filter({hasText:label});
  await address.waitFor();
  await page.reload();
  await page.locator('[data-account-panel=alamat]').waitFor();
  await address.waitFor();
  await address.locator('[data-address-edit]').click();
  await page.locator('[data-address-form]:not([aria-busy=true])').waitFor();
  await page.locator('#addr-street').fill('Alamat QA diperbarui');
  await page.locator('[data-address-submit]').click();
  await address.getByText('Alamat QA diperbarui',{exact:false}).waitFor();
  page.once('dialog', dialog => dialog.accept());
  await address.locator('[data-address-delete]').click();
  await address.waitFor({state:'detached'});
  actions.push('Password reset confirmation using array mail, login, account address create/reload/edit/delete');
  await panel('member');
  await audit('03-04-member');
  await page.getByRole('link',{name:'Lihat informasi hadiah'}).click();
  await page.locator('[data-account-panel=hadiah]').waitFor();
  await audit('03-05-gift');
  await panel('pengaduan');
  assert.equal(await page.locator('[data-ticket-card]').count(), 0);
  await page.locator('#complaint-topic').selectOption({label:'Lainnya'});
  await page.locator('#complaint-subject').fill('Uji draf lokal');
  await page.locator('#complaint-message').fill('Tidak ada pesan sungguhan yang dikirim.');
  await page.getByRole('button',{name:'Simpan draf pengaduan'}).click();
  await page.locator('[data-ticket-card]').waitFor();
  await page.getByRole('button',{name:'Lihat detail draf'}).click();
  await page.locator('[data-ticket-dialog][open]').waitFor();
  assert.match(await page.locator('[data-ticket-whatsapp]').getAttribute('href'), /wa.me\/628981103354\?text=/);
  await capture('03-06-draft-detail');
  await page.getByRole('button',{name:'Tutup',exact:true}).click();
  await page.reload();
  await page.locator('[data-ticket-card]').waitFor();
  await audit('03-06-complaints');
  await panel('pengaturan');
  const notification = page.locator('[data-pref-switch=notify_promo]');
  const initial = await notification.getAttribute('aria-checked');
  await notification.click();
  assert.notEqual(await notification.getAttribute('aria-checked'), initial);
  await page.getByRole('button',{name:'Simpan preferensi'}).click();
  await page.reload();
  await page.locator('[data-account-panel=pengaturan]').waitFor();
  assert.notEqual(await notification.getAttribute('aria-checked'), initial);
  await audit('03-07-settings');
  await panel('keluar');
  await audit('03-08-logout');
  await page.getByRole('link',{name:'Tetap masuk'}).click();
  await page.locator('[data-account-panel=profil]').waitFor();
  await panel('keluar');
  await page.getByRole('button',{name:'Ya, keluar akun'}).click();
  await page.waitForURL(url => !url.pathname.startsWith('/akun'));
  actions.push('Member and gift informational states, local complaint draft persistence, preferences persistence, cancel and confirm logout');
  assert.deepEqual(errors, []);
  await writeFile(path.join(output, 'results.json'), JSON.stringify({ results, actions, errors }, null, 2));
  console.log(engine + ': ' + results.length + ' screenshot/layout checks, ' + actions.length + ' interaction sequences');
} finally {
  await context.close();
  await browser.close();
}
