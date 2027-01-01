import test from 'node:test';
import assert from 'node:assert/strict';
import { once } from 'node:events';
import { chromium } from 'playwright';
import { createPreviewServer, routeViews } from '../../scripts/preview.mjs';

const expected = new Map([
  ['/', 'There are no paid product sales yet'], ['/-', 'Page not found'], ['/kategori', 'Shop by category'], ['/brand', 'Explore the collection by brand'],
  ['/tentang', 'Opening hours'], ['/kontak', 'Contact Planet Shoes'], ['/pengaduan', 'Help & complaints'], ['/panduan-ukuran', 'Measure your foot length'],
  ['/kebijakan-privasi', 'Privacy Policy'], ['/syarat-dan-ketentuan', 'Terms and Conditions'], ['/kebijakan-retur', 'Return Information'],
  ['/kebijakan-pengiriman', 'Shipping Information'], ['/kebijakan-cookie', 'Cookie Policy'], ['/kebijakan-garansi', 'Warranty Information'],
  ['/kegiatan', 'Sunday 5K Run'], ['/kegiatan/sunday-5k-run', 'Sunday 5K Run'], ['/katalog', 'All products'], ['/keranjang', 'Your bag is empty'],
  ['/cabang', 'Find this store on Google Maps'], ['/masuk', 'Forgot password?'], ['/daftar', 'Already have an account?'],
  ['/akun/verifikasi-email', 'Verification code'], ['/akun/verifikasi-email/berhasil', 'Email verified!'], ['/akun/lupa-kata-sandi', 'Send code'],
  ['/akun/verifikasi-reset', 'Verification code'], ['/akun/reset-kata-sandi', 'Save password'],
]);

async function checkEnglish(page, url, phrase) {
  const response = await page.goto(url);
  assert.ok(response && [200, 404].includes(response.status()), url);
  await page.waitForFunction(() => document.documentElement.lang === 'en');
  try {
    await page.waitForFunction(text => document.querySelector('main').textContent.toLowerCase().includes(text.toLowerCase()), phrase, { timeout: 8_000 });
  } catch {
    assert.fail(`${url}: expected “${phrase}”; rendered heading: ${await page.locator('main h1').first().textContent()}`);
  }
  assert.equal(await page.locator('#language-code').textContent(), 'EN', url);
}

test('all static storefront pages respect English, and switching language returns to Indonesian', { timeout: 120_000 }, async t => {
  const server = createPreviewServer();
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  t.after(() => new Promise(resolve => { server.close(resolve); server.closeAllConnections(); }));
  const base = `http://127.0.0.1:${server.address().port}`;
  const browser = await chromium.launch();
  t.after(() => browser.close());
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
  await page.addInitScript(() => {
    localStorage.setItem('planet_shoes_preferred_branch', 'purwokerto');
    if (!localStorage.getItem('planet-shoes:language')) localStorage.setItem('planet-shoes:language', 'en');
    const path = location.pathname;
    const purpose = path.includes('reset') ? 'reset' : 'register';
    const stage = path === '/akun/reset-kata-sandi' ? 'grant' : path.endsWith('/berhasil') ? 'registered' : 'challenge';
    if (path.startsWith('/akun') && /verifikasi|reset-kata-sandi/.test(path)) {
      const expiry = Date.now() + 600_000;
      sessionStorage.setItem('planet-shoes:auth-demo', JSON.stringify({ purpose, stage, email: 'd••••@example.test', code: '123456', expiresAt: expiry, flowExpiresAt: expiry, resendAt: expiry, attempts: 0, attemptsUntil: expiry }));
    }
  });
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  for (const [route] of routeViews) {
    assert.ok(expected.has(route), `Missing language assertion for ${route}`);
    await checkEnglish(page, base + route, expected.get(route));
  }
  await checkEnglish(page, base + '/katalog?category=Voli', 'Volleyball shoes with high-traction soles');
  await checkEnglish(page, base + '/katalog?category=Trail%20Run', 'Trail running shoes with durable grip');
  await checkEnglish(page, base + '/katalog?brand=Adidas', 'Explore the collection by brand');
  await checkEnglish(page, base + '/-', expected.get('/-'));
  await page.locator('#language-toggle').click();
  await page.waitForFunction(() => document.documentElement.lang === 'id' && document.querySelector('h1').textContent === 'Halaman tidak ditemukan');
  await page.goto(base + '/daftar');
  await page.waitForFunction(() => document.documentElement.lang === 'id' && document.querySelector('main').textContent.includes('Sudah punya akun?'));
  await page.locator('#language-toggle').click();
  await page.waitForFunction(() => document.documentElement.lang === 'en' && document.querySelector('main').textContent.includes('Already have an account?'));
  await checkEnglish(page, base + '/kontak', expected.get('/kontak'));
  assert.deepEqual(errors, []);
});

test('database-backed customer pages use English and profile preferences update immediately', { timeout: 120_000, skip: !process.env.STOREFRONT_LANGUAGE_BASE }, async t => {
  const base = process.env.STOREFRONT_LANGUAGE_BASE.replace(/\/$/, '');
  assert.equal(new URL(base).hostname, '127.0.0.1', 'Run against an isolated local QA database');
  const browser = await chromium.launch();
  t.after(() => browser.close());
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
  await page.addInitScript(() => {
    localStorage.setItem('planet_shoes_preferred_branch', 'purwokerto');
    localStorage.setItem('planet-shoes:language', localStorage.getItem('planet-shoes:language') || 'en');
  });
  for (const [route, phrase] of [
    ['/', 'Shop by category'], ['/kategori', 'Shop by category'], ['/brand', 'Explore the collection by brand'], ['/katalog', 'All products'],
    ['/tentang', 'Opening hours'], ['/kontak', 'Contact Planet Shoes'], ['/pengaduan', 'Help & complaints'], ['/panduan-ukuran', 'Measure your foot length'],
    ['/kegiatan', 'Planet Shoes Events'], ['/kegiatan/sunday-5k-run', 'Sunday 5K Run'], ['/cabang', 'Find this store on Google Maps'], ['/masuk', 'Forgot password?'],
    ['/produk/qa-missing-product', 'Page not found'],
  ]) await checkEnglish(page, base + route, phrase);
  if (process.env.STOREFRONT_QA_EVENT) {
    await checkEnglish(page, base + '/kegiatan', 'QA Running Workshop');
    await checkEnglish(page, base + '/kegiatan/' + process.env.STOREFRONT_QA_EVENT, 'Join the QA running workshop.');
    assert.equal(await page.title(), 'QA Running Workshop — Planet Shoes Purwokerto');
    await page.locator('#language-toggle').click();
    await page.waitForFunction(() => document.documentElement.lang === 'id' && document.querySelector('#event-title').textContent === 'Lokakarya Lari QA');
    await page.locator('#language-toggle').click();
    await page.waitForFunction(() => document.documentElement.lang === 'en' && document.querySelector('#event-title').textContent === 'QA Running Workshop');
  }
  await checkEnglish(page, `${base}/produk/${process.env.STOREFRONT_QA_PRODUCT || 'contoh-sepatu-voli-pro'}`, 'Select a size');
  const token = await page.locator('meta[name="csrf-token"]').getAttribute('content');
  const cart = await page.request.post(base + '/keranjang/items', { form: { _token: token, variant_id: process.env.STOREFRONT_QA_VARIANT || '1', quantity: '1' } });
  assert.ok(cart.ok());
  await checkEnglish(page, base + '/keranjang', 'Shopping bag');
  const checkout = page.getByRole('link', { name: 'Checkout (1 item)', exact: true });
  await checkout.waitFor({ state: 'visible' });
  assert.equal(await checkout.getAttribute('href'), '/checkout/masuk');
  await checkEnglish(page, base + '/checkout', 'Sign in');
  assert.equal(new URL(page.url()).pathname, '/masuk');
  await checkEnglish(page, base + '/checkout/masuk', 'Sign in');
  await checkEnglish(page, base + '/akun/lupa-kata-sandi', 'Send reset link');
  await checkEnglish(page, base + '/akun/reset-kata-sandi/qa-token', 'Repeat new password');
  await checkEnglish(page, base + '/daftar', 'Full name');
  const signup = await browser.newPage();
  await signup.goto(base + '/daftar');
  const csrf = await signup.locator('meta[name="csrf-token"]').getAttribute('content');
  const registration = await signup.request.post(base + '/daftar', {
    form: {
      _token: csrf, name: 'Language QA', email: `language-${Date.now()}@example.test`,
      password: 'PlanetShoes@2026', password_confirmation: 'PlanetShoes@2026', terms: '1',
    },
  });
  assert.ok(registration.ok());
  assert.equal(new URL(registration.url()).pathname, '/akun/verifikasi');
  await signup.close();

  // Profile and checkout require a verified customer. Use the isolated browser seed.
  await checkEnglish(page, base + '/masuk', 'Forgot password?');
  await page.locator('#account-email').fill(process.env.STOREFRONT_QA_EMAIL || 'browser-customer@qa.test');
  await page.locator('#account-password').fill(process.env.STOREFRONT_QA_PASSWORD || 'qa-password');
  await page.locator('form[data-account-form="login"] button[type="submit"]').click();
  await page.waitForURL(url => url.pathname.startsWith('/akun') || url.pathname === '/checkout');
  await checkEnglish(page, base + '/checkout', 'Recipient information');
  await checkEnglish(page, base + '/akun', 'My profile');
  for (const [section, heading] of [['pesanan', 'My orders'], ['alamat', 'Saved addresses'], ['member', 'Planet Shoes membership'], ['hadiah', 'Member gift details'], ['pengaduan', 'My complaints'], ['pengaturan', 'Account settings'], ['keluar', 'Sign out']]) {
    await page.evaluate(section => { location.hash = section; }, section);
    await page.waitForFunction(({ section, heading }) => {
      const panel = document.querySelector(`[data-account-panel="${section}"]`);
      return panel && !panel.hidden && panel.querySelector('h1').textContent.toLowerCase() === heading.toLowerCase();
    }, { section, heading });
  }
  await page.evaluate(() => { location.hash = 'pengaturan'; });
  await page.locator('#settings-language').selectOption('id');
  await page.locator('[data-preferences-form] button[type="submit"]').click();
  await page.waitForFunction(() => document.documentElement.lang === 'id');
  await page.locator('#settings-language').selectOption('en');
  await page.locator('[data-preferences-form] button[type="submit"]').click();
  await page.waitForFunction(() => document.documentElement.lang === 'en');
  for (const [token, phrase, query] of [
    [process.env.STOREFRONT_QA_PENDING, 'Payment method', ''], [process.env.STOREFRONT_QA_PAID, 'Payment received', ''],
    [process.env.STOREFRONT_QA_PAID, 'Track order', '?lacak=1'], [process.env.STOREFRONT_QA_PAID, 'Order details', '?detail=1'],
    [process.env.STOREFRONT_QA_CANCELLED, 'Cancelled', ''],
  ]) if (token) await checkEnglish(page, `${base}/pesanan/${token}${query}`, phrase);
});
