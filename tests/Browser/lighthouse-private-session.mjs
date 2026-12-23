import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import path from 'node:path';
import { chromium } from 'playwright';

const base = process.env.STOREFRONT_PERF_URL;
const output = process.env.STOREFRONT_QA_OUTPUT;
const product = process.env.STOREFRONT_QA_PRODUCT;
const email = process.env.STOREFRONT_QA_EMAIL;
const password = process.env.STOREFRONT_QA_PASSWORD;
assert(base && output && product && email && password, 'Use isolated local fixture credentials and output.');
assert(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
const relativeOutput = path.relative(process.cwd(), path.resolve(output));
assert(path.isAbsolute(relativeOutput) || relativeOutput.startsWith('..'), 'Keep session headers outside the repository.');
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ headless: true, ...(process.env.CHROMIUM_EXE ? { executablePath: process.env.CHROMIUM_EXE } : {}) });
const targets = [];
async function go(page, route) {
  const response = await page.goto(base + route, { waitUntil: 'domcontentloaded' });
  assert.equal(response.status(), 200, route);
  await page.waitForLoadState('networkidle');
  const branch = page.locator('#branch-dialog');
  if (await branch.isVisible()) await branch.locator('[data-branch-select="purwokerto"]').first().click();
}
async function addCart(page) {
  await go(page, '/produk/' + product);
  await page.locator('#detail-form').waitFor();
  const size = page.locator('.size-buttons label').filter({ has: page.locator('input:not([disabled])') }).first();
  if (await size.count()) await size.click();
  await page.locator('[data-action="add-to-cart"]').click();
  await page.waitForURL('**/keranjang');
  await page.locator('.cart-item').first().waitFor();
}
async function headerFile(context, filename) {
  const cookies = await context.cookies(base);
  const file = path.join(output, filename);
  await writeFile(file, JSON.stringify({ Cookie: cookies.map(({ name, value }) => `${name}=${value}`).join('; ') }));
  return file;
}
try {
  const customer = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const account = await customer.newPage();
  await go(account, '/masuk');
  await account.locator('[name=email]').fill(email);
  await account.locator('[name=password]').fill(password);
  await account.locator('form[data-account-form="login"] button[type="submit"]').click();
  await account.waitForURL('**/akun');
  await addCart(account);
  const customerHeaders = await headerFile(customer, 'customer-headers.json');
  for (const section of ['profil', 'pesanan', 'alamat', 'member', 'hadiah', 'pengaduan', 'pengaturan', 'keluar']) {
    targets.push({ route: '/akun#' + section, label: '/akun#' + section, headersFile: customerHeaders, private: true });
  }
  for (const section of ['pesanan', 'alamat']) {
    targets.push({ route: '/akun?tampilan=ringkas#' + section, label: '/akun?tampilan=ringkas#' + section, headersFile: customerHeaders, private: true });
  }
  targets.push({ route: '/keranjang', label: '/keranjang (customer filled)', headersFile: customerHeaders, private: true });
  targets.push({ route: '/checkout', label: '/checkout (customer filled)', headersFile: customerHeaders, private: true });
  await customer.close();

  const guest = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const guestPage = await guest.newPage();
  await addCart(guestPage);
  const guestHeaders = await headerFile(guest, 'guest-headers.json');
  targets.push({ route: '/keranjang', label: '/keranjang (guest filled)', headersFile: guestHeaders, private: true });
  targets.push({ route: '/checkout', label: '/checkout (guest filled)', headersFile: guestHeaders, private: true });
  for (const state of ['pending', 'paid', 'failed', 'expired']) {
    const access = createHash('sha256').update('section-one-qa-' + state).digest('hex');
    targets.push({ route: '/pesanan/' + access, label: '/pesanan (QA ' + state + ')', headersFile: guestHeaders, private: true });
  }
  const paidWithoutTracking = createHash('sha256').update('section-six-qa-paid-no-resi').digest('hex');
  targets.push({ route: '/pesanan/' + paidWithoutTracking, label: '/pesanan (QA paid without tracking)', headersFile: guestHeaders, private: true });
  const paidAccess = createHash('sha256').update('section-one-qa-paid').digest('hex');
  const pendingAccess = createHash('sha256').update('section-one-qa-pending').digest('hex');
  targets.push({ route: '/pesanan/' + paidAccess + '?lacak=1', label: '/pesanan (QA paid tracking)', headersFile: guestHeaders, private: true });
  targets.push({ route: '/pesanan/' + paidAccess + '?detail=1', label: '/pesanan (QA paid detail)', headersFile: guestHeaders, private: true });
  targets.push({ route: '/pesanan/' + pendingAccess + '?metode=1', label: '/pesanan (QA pending method)', headersFile: guestHeaders, private: true });
  await guest.close();
} finally {
  await browser.close();
}
for (const route of ['/?tampilan=ringkas', '/masuk?tampilan=ringkas', '/tentang?tampilan=ringkas', '/pengaduan?tampilan=kontak', '/kegiatan?tampilan=ringkas', '/katalog?q=sepatu', '/katalog?q=seo-qa-no-result', '/katalog?brand=Nike&category=Sepatu%20Running', '/katalog?sort=low', '/brand?brand=Nike&category=Sepatu%20Running']) {
  targets.push({ route });
}
targets.push({ route: '/akun/reset-kata-sandi/qa-performance-token?email=qa%40example.test', label: '/akun/reset-kata-sandi (fixture form)', private: true });
await writeFile(path.join(output, 'targets.json'), JSON.stringify(targets, null, 2));
console.log(`Prepared ${targets.length} isolated performance targets. No checkout was submitted.`);
