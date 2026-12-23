import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
const { chromium, firefox, webkit } = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');
const base = process.env.STOREFRONT_QA_URL;
const output = process.env.STOREFRONT_QA_OUTPUT;
const email = process.env.STOREFRONT_QA_EMAIL;
const password = process.env.STOREFRONT_QA_PASSWORD;
const product = process.env.STOREFRONT_QA_PRODUCT;
assert(base && output && email && password && product);
assert(['localhost', '127.0.0.1'].includes(new URL(base).hostname));
await mkdir(output, { recursive: true });
const engine = process.env.STOREFRONT_QA_ENGINE || 'chromium';
const executablePath = process.env[engine.toUpperCase() + '_EXE'];
const browser = await { chromium, firefox, webkit }[engine].launch({ headless: true, ...(executablePath ? { executablePath } : {}) });
const context = await browser.newContext({ viewport: { width: 390, height: 844 }, hasTouch: true, reducedMotion: 'reduce' });
const page = await context.newPage();
const widths = (process.env.STOREFRONT_QA_WIDTHS || '320,360,390,430,768,1024,1200,1280,1440,1920').split(',').map(Number);
const results = { engine, checks: [], actions: [], errors: [] };
page.on('pageerror', error => results.errors.push(page.url() + ': ' + error.message));
const fixture = state => '/pesanan/' + createHash('sha256').update('section-one-qa-' + state).digest('hex');
async function record() {
  await writeFile(path.join(output, 'results.json'), JSON.stringify(results, null, 2));
}
async function go(route) {
  const response = await page.goto(base + route);
  assert.equal(response.status(), 200, route);
  await page.waitForLoadState('networkidle');
  const branch = page.locator('#branch-dialog[open]');
  if (await branch.isVisible()) await branch.locator('[data-branch-select="purwokerto"]').first().click();
  await page.locator('main').waitFor();
}
async function capture(label, width, modal = false) {
  await page.setViewportSize({ width, height: 844 });
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready);
  await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  const data = await page.evaluate(() => ({
    width: innerWidth,
    documentWidth: document.documentElement.scrollWidth,
    brokenImages: [...document.images].filter(el => el.getAttribute('src') && el.complete && !el.naturalWidth).map(el => el.getAttribute('src')),
    visibleDialog: [...document.querySelectorAll('dialog[open]')].map(el => el.id || el.className),
  }));
  if (data.documentWidth > width + 1) {
    data.overflow = await page.evaluate(() => [...document.querySelectorAll('body *')].filter(el => {
      const bounds = el.getBoundingClientRect();
      return bounds.width && bounds.right > innerWidth+1 && getComputedStyle(el).position !== 'fixed';
    }).slice(0, 20).map(el => ({ name: el.className?.baseVal || el.className, right: Math.round(el.getBoundingClientRect().right) })));
  }
  results.checks.push({ label, ...data });
  await record();
  assert(data.documentWidth <= width + 1, JSON.stringify({ label, ...data }));
  assert.deepEqual(data.brokenImages, [], label);
  if (modal) assert(data.visibleDialog.length, label + ' open dialog');
  if (width === 390) {
    if (!modal) await page.evaluate(() => window.scrollTo({top:0,behavior:'instant'}));
    await page.screenshot({ path: path.join(output, label + '-390.jpg'), fullPage: !modal, type: 'jpeg', quality: 85, animations: 'disabled' });
  }
}
async function audit(label) {
  for (const width of widths) await capture(label, width);
  await page.setViewportSize({ width: 390, height: 844 });
}
async function openMenu() {
  await page.locator('.navigation > summary').click();
  await page.locator('#mobile-nav-dialog[open]').waitFor();
}
async function closeMenu() {
  await page.locator('#mobile-nav-dialog').getByRole('button', { name: /Tutup menu|Close menu/ }).click();
  await page.locator('#mobile-nav-dialog[open]').waitFor({ state: 'hidden' });
}
async function accountPanel(key) {
  await page.locator('.account-hub-nav [data-account-nav="' + key + '"]').click();
  await page.locator('[data-account-panel="' + key + '"]').waitFor();
}
try {
  await go('/');
  await openMenu();
  await capture('10-id-menu', 390, true);
  const categoryMenu = page.locator('#mobile-nav-dialog .section-six-menu-group').first();
  await categoryMenu.locator('summary').click();
  await categoryMenu.locator('a').first().waitFor();
  await capture('10-id-categories',390,true);
  const branchMenu = page.locator('#mobile-nav-dialog .section-six-menu-group').last();
  await branchMenu.locator('summary').click();
  await branchMenu.locator('a').first().waitFor();
  assert.equal(await categoryMenu.getAttribute('open'), null);
  await capture('10-id-branches',390,true);
  await branchMenu.locator('summary').click();
  await page.locator('[data-mobile-language=en]').click();
  await page.waitForFunction(() => document.documentElement.lang === 'en');
  assert.equal(await branchMenu.locator('[data-mobile-menu-branch-label]').textContent(), 'Branches');
  await capture('10-en-menu',390,true);
  await categoryMenu.locator('summary').click();
  assert.equal(await categoryMenu.locator('[data-mobile-menu-all-products]').textContent(), 'All Products');
  await capture('10-en-categories',390,true);
  await branchMenu.locator('summary').click();
  await capture('10-en-branches',390,true);
  await page.locator('[data-mobile-language=id]').click();
  await page.waitForFunction(() => document.documentElement.lang === 'id');
  await closeMenu();
  await openMenu();
  await page.keyboard.press('Escape');
  await page.locator('#mobile-nav-dialog[open]').waitFor({state:'hidden'});
  assert.equal(await page.evaluate(() => document.documentElement.classList.contains('has-modal-open')), false);
  results.actions.push('Six ID/EN drawer states, exclusive menu groups, explicit language switch, keyboard dismissal');
  for (const [key, category] of [['lifestyle','Lifestyle'],['running','Running'],['accessories','Aksesoris'],['all','']]) {
    await go('/katalog' + (category ? '?category='+encodeURIComponent(category) : ''));
    await audit('07-category-'+key);
    await page.locator('#mobile-catalog-filter').click();
    await page.locator('#mobile-filter-dialog[open]').waitFor();
    if (category) assert(await page.locator('#catalog-categories input:checked').inputValue());
    await capture('07-filter-'+key,390,true);
    await page.getByRole('button',{name:'Tutup filter'}).click();
    await page.locator('#mobile-filter-dialog[open]').waitFor({state:'hidden'});
  }
  await go('/brand?brand=Adidas');
  await page.locator('#brand-product-grid .product-card').first().waitFor();
  await page.locator('#brand-sort').selectOption('low');
  await audit('07-brand');
  results.actions.push('Four filter drawer states, category pages and actual brand sorting');
  for (const [label, route] of [['08-profile-store','/tentang'],['09-profile-instagram','/tentang'],['09-contact','/kontak'],['08-events','/kegiatan'],['08-event-detail','/kegiatan/sunday-5k-run']]) {
    await go(route);
    await audit(label);
  }
  await go('/pengaduan');
  await audit('08-complaint-form');
  await page.locator('#complaint-draft [name=name]').fill('Pelanggan QA');
  await page.locator('#complaint-draft [name=email]').fill(email);
  await page.locator('#complaint-draft [name=message]').fill('Pengujian lokal tanpa mengirim pesan.');
  await page.locator('#complaint-draft input[type=checkbox]').check();
  await page.getByRole('button',{name:'Siapkan pesan WhatsApp'}).click();
  await page.locator('#complaint-result').waitFor();
  assert.match(await page.locator('#complaint-whatsapp').getAttribute('href'), /wa.me/);
  await audit('08-complaint-status');
  await page.locator('#complaint-edit').click();
  assert.match(await page.locator('#complaint-draft [name=message]').inputValue(),/Pengujian lokal/);
  await go(fixture('paid')+'?detail=1');
  await audit('08-order-detail');
  await go(fixture('failed'));
  await audit('09-payment-failed');
  await go(fixture('expired'));
  await audit('09-payment-expired');
  await go(fixture('paid')+'?lacak=1');
  await audit('09-shipping-tracking');
  await go('/produk/'+product);
  await page.locator('.size-buttons label').filter({has:page.locator('input:not([disabled])')}).first().click();
  await page.getByRole('button',{name:'Tambah ke keranjang'}).click();
  await page.waitForURL('**/keranjang');
  await page.getByRole('link',{name:'Masuk untuk checkout'}).click();
  await page.waitForURL('**/checkout/masuk');
  await audit('09-checkout-login');
  await go('/keranjang');
  await page.locator('.cart-item button[data-remove]').first().click();
  await page.getByRole('heading',{name:'Keranjang masih kosong'}).waitFor();
  results.actions.push('Store, contact, event, public complaint draft, order detail, failed/expired payments, tracking and login-before-checkout');
  await go('/daftar');
  await audit('08-register');
  await go('/masuk');
  await audit('08-login');
  await page.getByRole('link',{name:'Lupa kata sandi?'}).click();
  await page.waitForURL('**/akun/lupa-kata-sandi');
  await audit('08-forgot');
  await page.locator('#forgot-email').fill(email);
  await page.getByRole('button',{name:'Kirim tautan reset'}).click();
  await page.getByRole('heading',{name:'Periksa emailmu'}).waitFor();
  await audit('08-reset-confirmation');
  await page.getByRole('link',{name:'Kembali ke halaman masuk'}).click();
  await page.waitForURL('**/masuk');
  await page.locator('#account-email').fill(email);
  await page.locator('#account-password').fill(password);
  await page.getByRole('button',{name:'Masuk',exact:true}).click();
  await page.waitForURL(url => ['/akun', '/checkout', '/keranjang'].includes(url.pathname));
  await go('/akun');
  await page.locator('[data-account-panel=profil]').waitFor();
  await page.waitForLoadState('networkidle');
  await audit('08-account-profile');
  await page.locator('.account-hub-grid > .account-help-box').waitFor();
  await accountPanel('pesanan');
  await page.locator('[data-order-card]').first().waitFor();
  await audit('08-account-orders');
  await page.locator('[data-order-filter=completed]').click();
  assert(await page.locator('[data-order-card]:visible').count() > 0);
  await page.locator('[data-order-filter=all]').click();
  await page.locator('[data-order-search]').fill('QA-MOBILE');
  assert(await page.locator('[data-order-card]:visible').count() > 0);
  await page.locator('[data-order-search]').fill('');
  await accountPanel('alamat');
  await page.locator('#addr-province:not([disabled])').waitFor();
  await audit('08-account-address');
  const addressLabel = 'QA Mobile '+Date.now();
  await page.locator('#addr-label').fill(addressLabel);
  await page.locator('#addr-recipient').fill('Penerima QA Mobile');
  await page.locator('#addr-phone').fill('081200000000');
  for (const id of ['addr-province','addr-city','addr-district','addr-subdistrict']) {
    const select = page.locator('#'+id);
    await select.locator('option[value]:not([value=""])').first().waitFor({state:'attached'});
    await select.selectOption({index:1});
  }
  await page.locator('#addr-postal').fill('53100');
  await page.locator('#addr-street').fill('Alamat uji mobile');
  await page.locator('[data-address-submit]').click();
  const card = page.locator('[data-address-card]').filter({hasText:addressLabel});
  await card.waitFor();
  await page.reload();
  await card.waitFor();
  await capture('08-account-address-saved',390);
  await card.locator('[data-address-edit]').click();
  await page.locator('[data-address-form]:not([aria-busy=true])').waitFor();
  await page.locator('#addr-street').fill('Alamat mobile diperbarui');
  await page.locator('[data-address-submit]').click();
  await card.getByText('Alamat mobile diperbarui',{exact:false}).waitFor();
  page.once('dialog', dialog => dialog.accept());
  await card.locator('[data-address-delete]').click();
  await card.waitFor({state:'detached'});
  results.actions.push('Browser customer login/reset confirmation, real order list and tabs, address CRUD persisted after refresh');
  await accountPanel('member');
  await audit('08-member');
  await page.getByRole('link',{name:'Lihat informasi hadiah'}).click();
  await page.locator('[data-account-panel=hadiah]').waitFor();
  await audit('08-member-gift');
  await accountPanel('pengaduan');
  await page.locator('#complaint-topic').selectOption({label:'Lainnya'});
  await page.locator('#complaint-subject').fill('Uji draf mobile');
  await page.locator('#complaint-message').fill('Draf lokal tanpa mengirim pesan.');
  await page.getByRole('button',{name:'Simpan draf pengaduan'}).click();
  await page.locator('[data-ticket-card]').waitFor();
  await audit('08-account-complaints');
  await page.getByRole('button',{name:'Lihat detail draf'}).first().click();
  await page.locator('[data-ticket-dialog][open]').waitFor();
  await capture('08-account-draft-detail',390,true);
  await page.getByRole('button',{name:'Tutup',exact:true}).click();
  await accountPanel('pengaturan');
  const notification = page.locator('[data-pref-switch=notify_promo]');
  const initial = await notification.getAttribute('aria-checked');
  await notification.click();
  assert.notEqual(await notification.getAttribute('aria-checked'),initial);
  await page.getByRole('button',{name:'Simpan preferensi'}).click();
  await page.reload();
  await page.locator('[data-account-panel=pengaturan]').waitFor();
  assert.notEqual(await notification.getAttribute('aria-checked'),initial);
  await audit('08-account-settings');
  await accountPanel('keluar');
  await audit('08-account-logout');
  await page.getByRole('button',{name:'Ya, keluar akun'}).click();
  await page.waitForURL(url=>!url.pathname.startsWith('/akun'));
  results.actions.push('Member information, local complaint draft/modal, preferences and logout');
  await record();
  assert.deepEqual(results.errors,[]);
  console.log(engine+': '+results.checks.length+' additional mobile state/layout checks; '+results.actions.length+' interaction groups.');
} finally {
  await context.close();
  await browser.close();
}
