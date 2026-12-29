import test from 'node:test';
import assert from 'node:assert/strict';
import { once } from 'node:events';
import { chromium, firefox, webkit } from 'playwright';
import { createPreviewServer } from '../../scripts/preview.mjs';

const engines = { chromium, firefox, webkit };
const selected = (process.env.AUTH_PREVIEW_BROWSERS || 'chromium,firefox,webkit').split(',');
const server = createPreviewServer();
server.listen(0, '127.0.0.1');
await once(server, 'listening');
const base = `http://127.0.0.1:${server.address().port}`;
test.after(() => new Promise(resolve => { server.close(resolve); server.closeAllConnections(); }));

async function settle(page) {
  await page.waitForLoadState('networkidle', { timeout: 5000 }).catch(() => {});
}

async function checkLayout(page, width) {
  await page.setViewportSize({ width, height: 850 });
  const fits = await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
  assert.ok(fits, `${page.url()} overflows at ${width}px`);
}

async function fillRegistration(page, email = 'demo@example.test') {
  await page.locator('#account-name').fill('Customer Demo');
  await page.locator('#account-email').fill(email);
  await page.locator('#account-password').fill('Password123');
  await page.locator('#account-confirm').fill('Password123');
  await page.locator('input[name="terms"]').check();
  await page.locator('form .account-submit').click();
  await page.waitForURL('**/akun/verifikasi-email');
  await settle(page);
}

async function getCode(page) {
  await page.waitForFunction(() => {
    const challenge = JSON.parse(sessionStorage.getItem('planet-shoes:auth-demo'));
    return /^\d{6}$/.test(challenge?.code) && document.querySelector('[data-demo-email]')?.textContent === challenge.email;
  });
  const code = await page.evaluate(() => JSON.parse(sessionStorage.getItem('planet-shoes:auth-demo')).code);
  assert.equal(await page.locator('[data-demo-code], .account-demo-inbox').count(), 0);
  return code;
}

async function verify(page, code, next) {
  await page.locator('#demo-otp').fill(code);
  await page.locator('form .account-submit').click();
  await page.waitForURL(`**${next}`);
  await settle(page);
}

for (const engine of selected) {
  test(`${engine}: complete registration and reset OTP preview on mobile and desktop`, { timeout: 120_000 }, async t => {
    const executablePath = process.env[`AUTH_PREVIEW_${engine.toUpperCase()}_PATH`];
    const browser = await engines[engine].launch(executablePath ? { executablePath } : {});
    t.after(() => browser.close());
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
    await page.addInitScript(() => localStorage.setItem('planet_shoes_preferred_branch', 'purwokerto'));
    page.setDefaultTimeout(15_000);
    const pageErrors = [];
    const mutations = [];
    page.on('pageerror', error => pageErrors.push(error.message));
    page.on('request', request => { if (request.method() !== 'GET') mutations.push(request.url()); });
    await page.clock.install();

    await page.goto(base + '/akun/reset-kata-sandi');
    await settle(page);
    await page.waitForURL('**/akun/lupa-kata-sandi');
    await settle(page);
    await page.goto(base + '/daftar');
    await settle(page);
    await checkLayout(page, 1440);
    await fillRegistration(page);
    let code = await getCode(page);
    assert.equal(await page.locator('[data-demo-email]').textContent(), 'd••••@example.test');
    assert.ok(await page.locator('[data-demo-resend]').isDisabled());
    const persisted = await page.evaluate(() => sessionStorage.getItem('planet-shoes:auth-demo'));
    assert.doesNotMatch(persisted, /Password123|Customer Demo|demo@example\.test/);
    await checkLayout(page, 320);
    await page.reload();
    await settle(page);
    assert.equal(await getCode(page), code);
    await page.locator('#demo-otp').fill(code === '000000' ? '111111' : '000000');
    await page.locator('form .account-submit').click();
    await page.locator('#demo-otp-error').waitFor({ state: 'visible' });
    assert.match(await page.locator('#demo-otp-error').textContent(), /Kode tidak valid/);
    await checkLayout(page, 1440);
    await page.locator('#language-toggle').click();
    await page.waitForFunction(() => document.querySelector('#demo-otp-error').textContent.includes('Invalid code'));
    await page.locator('#language-toggle').click();
    await page.waitForFunction(() => document.querySelector('#demo-otp-error').textContent.includes('Kode tidak valid'));
    await checkLayout(page, 320);

    await page.clock.fastForward(61_000);
    await page.locator('[data-demo-resend]').click();
    const newCode = await getCode(page);
    assert.notEqual(newCode, code);
    await page.locator('#demo-otp').fill(code);
    await page.locator('form .account-submit').click();
    assert.match(await page.locator('#demo-otp-error').textContent(), /Kode tidak valid/);
    await page.locator('#demo-otp').evaluate((input, value) => {
      const clipboard = new DataTransfer();
      clipboard.setData('text/plain', `${value.slice(0, 3)} ${value.slice(3)}`);
      const paste = new Event('paste', { bubbles: true, cancelable: true });
      Object.defineProperty(paste, 'clipboardData', { value: clipboard });
      input.dispatchEvent(paste);
    }, newCode);
    assert.equal(await page.locator('#demo-otp').inputValue(), newCode);
    await page.locator('form .account-submit').click();
    await page.waitForURL('**/akun/verifikasi-email/berhasil');
    await settle(page);
    await page.locator('[data-demo-complete]').waitFor({ state: 'visible' });
    await checkLayout(page, 375);
    assert.match(await page.locator('h1').textContent(), /berhasil diverifikasi/);
    await page.getByRole('link', { name: 'Kembali ke halaman masuk' }).click();
    await page.waitForURL('**/masuk');
    await settle(page);

    await page.getByRole('link', { name: 'Lupa kata sandi?' }).click();
    await page.waitForURL('**/akun/lupa-kata-sandi');
    await settle(page);
    await checkLayout(page, 768);
    await page.locator('#forgot-email').fill('reset@example.test');
    await page.locator('form .account-submit').click();
    await page.waitForURL('**/akun/verifikasi-reset');
    await settle(page);
    code = await getCode(page);
    await checkLayout(page, 375);
    for (let attempt = 0; attempt < 5; attempt++) {
      await page.locator('#demo-otp').fill(code === '000000' ? '111111' : '000000');
      await page.locator('form .account-submit').click();
    }
    await page.reload();
    await settle(page);
    await page.locator('#demo-otp-error').waitFor({ state: 'visible' });
    assert.match(await page.locator('#demo-otp-error').textContent(), /Terlalu banyak percobaan/);
    assert.ok(await page.locator('[data-demo-resend]').isDisabled());
    await page.clock.fastForward(10 * 60_000 + 1000);
    await page.waitForFunction(() => document.querySelector('[data-demo-expiry]').textContent === '00:00');
    assert.ok(await page.locator('form .account-submit').isDisabled());
    assert.match(await page.locator('#demo-otp-error').textContent(), /kedaluwarsa/);
    await page.locator('[data-demo-resend]').click();
    const resetCode = await getCode(page);
    assert.notEqual(resetCode, code);
    await verify(page, resetCode, '/akun/reset-kata-sandi');
    await checkLayout(page, 320);
    await page.locator('#account-password').fill('NewPassword456');
    await page.locator('#account-confirm').fill('WrongPassword456');
    await page.locator('form .account-submit').click();
    assert.ok(await page.locator('#account-confirm').evaluate(input => !input.validity.valid));
    await page.locator('#account-confirm').fill('NewPassword456');
    await page.locator('[data-password-toggle="account-password"]').click();
    await page.waitForFunction(() => document.querySelector('#account-password').type === 'text');
    await page.locator('form .account-submit').click();
    await page.waitForURL('**/masuk');
    await settle(page);
    await page.locator('[data-demo-status]').waitFor({ state: 'visible' });
    assert.match(await page.locator('[data-demo-status]').textContent(), /Demo reset kata sandi berhasil/);
    assert.equal(await page.evaluate(() => sessionStorage.getItem('planet-shoes:auth-demo')), null);
    await page.locator('#account-email').fill('reset@example.test');
    await page.locator('#account-password').fill('NewPassword456');
    await page.locator('form .account-submit').click();
    assert.match(await page.locator('[data-demo-status]').textContent(), /Demo masuk berhasil/);
    assert.equal(await page.locator('#account-password').inputValue(), '');
    await page.goto(base + '/akun/reset-kata-sandi');
    await settle(page);
    await page.waitForURL('**/akun/lupa-kata-sandi');
    await settle(page);

    await page.goto(base + '/daftar');
    await settle(page);
    await fillRegistration(page, 'wrong@example.test');
    await getCode(page);
    await page.getByRole('link', { name: 'Ubah email' }).click();
    await page.waitForURL('**/daftar');
    await settle(page);
    assert.equal(await page.evaluate(() => sessionStorage.getItem('planet-shoes:auth-demo')), null);
    await page.goto(base + '/akun/verifikasi-email');
    await settle(page);
    await page.waitForURL('**/daftar');
    await settle(page);
    assert.deepEqual(mutations, []);
    assert.deepEqual(pageErrors, []);

    const noJs = await browser.newPage({ javaScriptEnabled: false });
    await noJs.goto(base + '/daftar');
    assert.ok(await noJs.locator('form .account-submit').isDisabled());
    await noJs.close();
  });
}
