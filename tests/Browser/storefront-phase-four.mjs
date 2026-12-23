import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';

const { chromium, firefox, webkit } = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');
const base = process.env.STOREFRONT_QA_URL;
const output = process.env.STOREFRONT_QA_OUTPUT;
const email = process.env.STOREFRONT_QA_EMAIL;
const password = process.env.STOREFRONT_QA_PASSWORD;
assert(base && output && email && password, 'Use a local isolated QA instance and fixture customer.');
assert(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
await mkdir(output, { recursive: true });
const engine = process.env.STOREFRONT_QA_ENGINE || 'chromium';
const executablePath = process.env[engine.toUpperCase() + '_EXE'];
const browser = await { chromium, firefox, webkit }[engine].launch({
  headless: true, ...(executablePath ? { executablePath } : {}),
});
const context = await browser.newContext({ viewport: { width: 390, height: 844 }, reducedMotion: 'reduce' });
const page = await context.newPage();
const widths = (process.env.STOREFRONT_QA_WIDTHS || '320,360,390,430,760,761,768,1024,1200,1280,1440,1920').split(',').map(Number);
const results = { engine, checks: [], actions: [], errors: [] };
page.on('pageerror', error => results.errors.push(error.message));

async function record() {
  await writeFile(path.join(output, 'results.json'), JSON.stringify(results, null, 2));
}

async function go(route) {
  const response = await page.goto(base + route);
  if (response) assert.equal(response.status(), 200, route);
  await page.waitForLoadState('networkidle');
  const branch = page.locator('#branch-dialog[open]');
  if (await branch.isVisible()) await branch.locator('[data-branch-select="purwokerto"]').first().click();
  await page.locator('main').waitFor();
}

async function check(label, { compactHeader = false, bodyClass = null } = {}) {
  for (const width of widths) {
    await page.setViewportSize({ width, height: 844 });
    await page.waitForLoadState('networkidle');
    await page.evaluate(() => document.fonts.ready);
    await page.waitForFunction(({ mobile, compactHeader, bodyClass }) => {
      const body = document.body;
      return body.classList.contains('phase-four-compact-header') === (mobile && compactHeader)
        && (!bodyClass || body.classList.contains(bodyClass) === mobile);
    }, { mobile: width <= 760, compactHeader, bodyClass });
    const metrics = await page.evaluate(() => ({
      width: innerWidth,
      documentWidth: document.documentElement.scrollWidth,
      broken: [...document.images].filter(img => img.getAttribute('src') && img.complete && !img.naturalWidth).map(img => img.src),
      compactHeader: document.body.classList.contains('phase-four-compact-header'),
      visibleDialogs: document.querySelectorAll('dialog[open]').length,
    }));
    results.checks.push({ label, ...metrics });
    await record();
    assert(metrics.documentWidth <= width + 1, JSON.stringify({ label, ...metrics }));
    assert.deepEqual(metrics.broken, [], label);
    assert.equal(metrics.visibleDialogs, 0, label);
    if ([390, 1200].includes(width)) {
      await page.evaluate(() => scrollTo({ top: 0, behavior: 'instant' }));
      await page.screenshot({ path: path.join(output, label + '-' + width + '.jpg'), fullPage: true, type: 'jpeg', quality: 85, animations: 'disabled' });
    }
  }
  await page.setViewportSize({ width: 390, height: 844 });
  await page.waitForFunction(compactHeader => document.body.classList.contains('phase-four-compact-header') === compactHeader, compactHeader);
}

async function openCompactLayout(selector = '.section-six-layout-link:not([hidden])') {
  await page.locator('.navigation > summary').click();
  const drawer = page.locator('#mobile-nav-dialog[open]');
  await drawer.waitFor();
  await drawer.locator(selector).first().click();
  await page.waitForLoadState('networkidle');
}

async function accountPanel(key) {
  await page.locator('.account-hub-nav [data-account-nav="' + key + '"]').click();
  await page.locator('[data-account-panel="' + key + '"]').waitFor();
}

try {
  await go('/masuk');
  await openCompactLayout();
  assert.match(page.url(), /tampilan=ringkas/);
  await check('11-login', { compactHeader: true });
  assert(await page.locator('.account-content').evaluate(el => el.nextElementSibling.matches('.account-art')));
  await page.locator('#language-toggle').click();
  await page.waitForFunction(() => document.documentElement.lang === 'en');
  await page.locator('#language-toggle').click();
  await page.waitForFunction(() => document.documentElement.lang === 'id');
  await page.locator('#open-search').click();
  await page.locator('#query').waitFor();
  await page.locator('#close-search').click();
  await page.locator('#account-password').fill('QA password');
  await page.locator('[data-password-toggle=account-password]').click();
  assert.equal(await page.locator('#account-password').getAttribute('type'), 'text');
  await page.locator('[data-password-toggle=account-password]').click();
  assert.equal(await page.locator('#account-password').getAttribute('type'), 'password');
  results.actions.push('Compact login, mobile language switch, search and password toggle.');

  await page.locator('.phase-four-compact-nav a[href="/tentang?tampilan=ringkas"]').click();
  await check('11-about', { compactHeader: true, bodyClass: 'phase-four-collection-profile' });
  await page.getByRole('link', { name: 'Bantuan ukuran produk', exact: true }).click();
  await page.waitForURL('**/panduan-ukuran');
  await page.goBack();
  await page.locator('.phase-four-layout-return').click();
  await page.waitForURL('**/tentang');
  await check('09-about-instagram');
  await openCompactLayout('.phase-four-secondary-layout');
  await check('08-about', { bodyClass: 'phase-four-collection-profile' });
  await page.locator('.phase-four-layout-return').click();
  await page.waitForURL('**/tentang');
  results.actions.push('Both collection profile variants, official store profile and actual size guide link.');

  await go('/kegiatan?tampilan=ringkas');
  await check('11-events', { compactHeader: true });
  await page.locator('#events-cards a[href^="/kegiatan/"]').first().click();
  await page.waitForURL('**/kegiatan/*');
  assert(await page.locator('main h1').isVisible());
  results.actions.push('Compact event listing opens an actual event detail.');

  await go('/pengaduan');
  await openCompactLayout('.phase-four-contact-layout');
  await check('08-complaint-contact', { compactHeader: true, bodyClass: 'phase-four-official-complaint' });
  assert.equal(await page.locator('.section-one-support-aside').evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(255, 234, 0)');
  await go('/pengaduan?tampilan=ringkas');
  await check('11-complaint', { compactHeader: true });
  await page.locator('#complaint-draft [name=name]').fill('Pelanggan QA');
  await page.locator('#complaint-draft [name=email]').fill(email);
  await page.locator('#complaint-draft [name=message]').fill('Pengujian draf lokal tanpa pengiriman.');
  await page.locator('#complaint-draft input[type=checkbox]').check();
  await page.getByRole('button', { name: 'Siapkan pesan WhatsApp' }).click();
  await page.locator('#complaint-result').waitFor();
  assert.match(await page.locator('#complaint-whatsapp').getAttribute('href'), /wa.me/);
  await page.locator('#complaint-edit').click();
  assert.match(await page.locator('#complaint-draft [name=message]').inputValue(), /Pengujian draf lokal/);
  results.actions.push('Complaint variants, valid draft, feedback and edit; no external message sent.');

  await go('/masuk?tampilan=ringkas');
  await page.locator('#account-email').fill(email);
  await page.locator('#account-password').fill(password);
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await page.waitForURL('**/akun');
  await page.locator('[data-account-panel=profil]').waitFor();
  await page.waitForLoadState('networkidle');
  await accountPanel('pesanan');
  await openCompactLayout();
  await page.locator('[data-account-panel=pesanan]').waitFor();
  await page.locator('[data-order-card]').first().waitFor();
  await check('11-orders', { compactHeader: true, bodyClass: 'phase-four-compact-orders' });
  await page.locator('[data-order-filter=completed]').click();
  assert(await page.locator('[data-order-card]:visible').count() > 0);
  await page.locator('[data-order-filter=all]').click();
  await page.locator('[data-order-search]').fill('QA-MOBILE');
  assert(await page.locator('[data-order-card]:visible').count() > 0);
  await page.locator('[data-order-card]:visible').first().getByRole('link', { name: 'Lihat detail' }).click();
  await page.waitForURL('**/pesanan/*?detail=1');
  await page.goBack();
  await page.locator('[data-account-panel=pesanan]').waitFor();
  await page.waitForLoadState('networkidle');
  await page.locator('.account-hub-breadcrumb [data-account-nav=profil]').click();
  await page.locator('.account-hub-sidebar').waitFor();
  await accountPanel('alamat');
  await page.locator('#addr-province:not([disabled])').waitFor({ state: 'attached' });
  await check('08-addresses', { bodyClass: 'phase-four-compact-addresses' });
  const form = page.locator('[data-address-form]');
  await form.waitFor({ state: 'hidden' });
  await page.locator('[data-address-add]').click();
  await form.waitFor();
  const addressLabel = 'QA Tahap 4 ' + Date.now();
  await page.locator('#addr-label').fill(addressLabel);
  await page.locator('#addr-recipient').fill('Penerima QA');
  await page.locator('#addr-phone').fill('081200000000');
  for (const id of ['addr-province', 'addr-city', 'addr-district', 'addr-subdistrict']) {
    const select = page.locator('#' + id);
    await select.locator('option[value]:not([value=""])').first().waitFor({ state: 'attached' });
    await select.selectOption({ index: 1 });
  }
  await page.locator('#addr-postal').fill('53100');
  await page.locator('#addr-street').fill('Alamat uji tahap empat');
  await page.locator('[data-address-submit]').click();
  const card = page.locator('[data-address-card]').filter({ hasText: addressLabel });
  await card.waitFor();
  await form.waitFor({ state: 'hidden' });
  await page.reload();
  await card.waitFor();
  await page.evaluate(() => scrollTo({ top: 0, behavior: 'instant' }));
  await page.screenshot({ path: path.join(output, '08-addresses-saved-390.jpg'), fullPage: true, type: 'jpeg', quality: 85 });
  await card.locator('[data-address-edit]').click();
  await form.waitFor();
  await page.locator('[data-address-form]:not([aria-busy=true])').waitFor();
  await page.locator('#addr-street').fill('Alamat uji tahap empat diperbarui');
  await page.locator('[data-address-submit]').click();
  await card.getByText('Alamat uji tahap empat diperbarui', { exact: false }).waitFor();
  page.once('dialog', dialog => dialog.accept());
  await card.locator('[data-address-delete]').click();
  await card.waitFor({ state: 'detached' });
  await page.locator('[data-address-add]').click();
  await page.locator('[data-address-cancel]').click();
  await form.waitFor({ state: 'hidden' });
  await page.setViewportSize({ width: 1200, height: 844 });
  await form.waitFor();
  await page.setViewportSize({ width: 390, height: 844 });
  await form.waitFor({ state: 'hidden' });
  await accountPanel('keluar');
  await page.getByRole('button', { name: 'Ya, keluar akun' }).click();
  await page.waitForURL(url => !url.pathname.startsWith('/akun'));
  results.actions.push('Authenticated orders, status filter, search, detail, account navigation, address CRUD and persistence, form cancellation, breakpoint restore and logout.');
  await record();
  assert.deepEqual(results.errors, []);
  console.log(engine + ': ' + results.checks.length + ' layout/state checks; ' + results.actions.length + ' interaction groups.');
} finally {
  await context.close();
  await browser.close();
}
