import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { existsSync } from 'node:fs';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');

const base = process.env.STOREFRONT_QA_URL || 'http://127.0.0.1:8765';
const manifestPath = process.env.MANIFEST_PATH;
const outRoot = process.env.AUDIT_OUT_DIR;
const mode = process.env.AUDIT_MODE || 'before'; // 'before' | 'after'
const product = process.env.STOREFRONT_QA_PRODUCT || 'contoh-sepatu-running-lite';
const stockProduct = process.env.STOREFRONT_QA_STOCK_PRODUCT || 'qa-section06-stock';
const eventSlug = process.env.STOREFRONT_QA_EVENT || 'qa-phase-two-event';
const custEmail = process.env.STOREFRONT_QA_EMAIL || 'qa-section06-chromium@qa.test';
const custPassword = process.env.STOREFRONT_QA_PASSWORD || 'qa-password';
const adminEmail = process.env.ADMIN_QA_EMAIL || 'admin@planet-shoes.test';
const adminPassword = process.env.ADMIN_QA_PASSWORD || 'password';
const phpExe = process.env.QA_PHP_EXE || '';
const filterSection = process.env.AUDIT_SECTION || ''; // optional e.g. "05"
const filterNodes = (process.env.AUDIT_NODES || '').split(',').map(s => s.trim()).filter(Boolean);

assert(manifestPath && outRoot, 'Set MANIFEST_PATH and AUDIT_OUT_DIR.');
assert(['127.0.0.1', 'localhost'].includes(new URL(base).hostname), 'Use local isolated QA instance only.');

const manifest = JSON.parse(await readFile(manifestPath, 'utf8'));
const modeDir = path.join(outRoot, mode);
await mkdir(modeDir, { recursive: true });

const fixtureToken = state => createHash('sha256').update('section-one-qa-' + state).digest('hex');
const paidNoResiToken = createHash('sha256').update('section-six-qa-paid-no-resi').digest('hex');
const adminOrderToken = 'b'.repeat(64);

// Map each of the 148 manifest node_ids to a deterministic route & state descriptor.
const ROUTES = {
  // Section 01 — Desktop storefront (16)
  '25:110': { route: '/', state: 'home-clean-retail', group: 'guest-desktop', scrollLazy: true },
  '25:572': { route: '/', state: 'home-doc-1200', group: 'guest-desktop', scrollLazy: true },
  '25:923': { route: '/tentang', state: 'about-instagram', group: 'guest-desktop' },
  '25:1028': { route: '/kontak', state: 'contact', group: 'guest-desktop' },
  '25:1117': { route: `/produk/${product}`, state: 'product-detail', group: 'guest-desktop' },
  '25:1279': { route: '/keranjang', state: 'cart-filled', group: 'cart-desktop' },
  '25:1379': { route: '/checkout/masuk', state: 'checkout-login', group: 'cart-desktop' },
  '25:1459': { route: '/checkout', state: 'checkout-signed-in', group: 'customer-cart-desktop' },
  '25:1622': { route: `/pesanan/${fixtureToken('pending')}?metode=1`, state: 'payment-method', group: 'guest-desktop' },
  '25:1740': { route: `/pesanan/${fixtureToken('pending')}`, state: 'payment-pending', group: 'guest-desktop' },
  '25:1818': { route: `/pesanan/${fixtureToken('paid')}`, state: 'payment-paid', group: 'guest-desktop' },
  '25:1898': { route: `/pesanan/${fixtureToken('failed')}`, state: 'payment-failed', group: 'guest-desktop' },
  '25:1969': { route: `/pesanan/${fixtureToken('expired')}`, state: 'payment-expired', group: 'guest-desktop' },
  '25:2041': { route: '/keranjang', state: 'cart-stock-changed', group: 'cart-desktop-stock' },
  '25:2134': { route: `/pesanan/${fixtureToken('paid')}?lacak=1`, state: 'order-tracking', group: 'guest-desktop' },
  '25:2221': { route: '/pengaduan', state: 'complaint-form', group: 'guest-desktop' },

  // Section 02 — Desktop catalog & commerce (27)
  '25:2383': { route: '/katalog', state: 'catalog-all', group: 'guest-desktop' },
  '25:2678': { route: '/katalog?category=Lifestyle', state: 'catalog-lifestyle', group: 'guest-desktop' },
  '25:2866': { route: '/katalog?category=Running', state: 'catalog-running', group: 'guest-desktop' },
  '25:3086': { route: '/katalog?category=Aksesoris', state: 'catalog-accessories', group: 'guest-desktop' },
  '25:3278': { route: `/produk/${product}`, state: 'product-detail-s02', group: 'guest-desktop' },
  '25:3430': { route: '/keranjang', state: 'cart-filled-s02', group: 'cart-desktop' },
  '25:3535': { route: '/checkout', state: 'checkout-shipping', group: 'cart-desktop' },
  '25:3691': { route: `/pesanan/${fixtureToken('pending')}?metode=1`, state: 'payment-method-s02', group: 'guest-desktop' },
  '25:3810': { route: `/pesanan/${fixtureToken('pending')}`, state: 'payment-pending-s02', group: 'guest-desktop' },
  '25:3892': { route: `/pesanan/${fixtureToken('paid')}`, state: 'payment-paid-s02', group: 'guest-desktop' },
  '25:3980': { route: `/pesanan/${fixtureToken('paid')}?lacak=1`, state: 'order-tracking-s02', group: 'guest-desktop' },
  '25:4135': { route: '/masuk', state: 'login', group: 'guest-desktop' },
  '25:4217': { route: '/daftar', state: 'register', group: 'guest-desktop' },
  '25:4298': { route: '/akun/lupa-kata-sandi', state: 'forgot-password', group: 'guest-desktop' },
  '25:4369': { route: '/akun/lupa-kata-sandi', state: 'reset-sent', group: 'guest-desktop', action: 'submit-reset' },
  '25:4432': { route: `/pesanan/${fixtureToken('paid')}?detail=1`, state: 'order-detail', group: 'guest-desktop' },
  '25:4538': { route: '/akun#alamat', state: 'account-addresses-1200', group: 'customer-desktop', panel: 'alamat' },
  '25:4630': { route: '/tentang', state: 'about-s02', group: 'guest-desktop' },
  '25:4725': { route: '/brand?brand=Adidas', state: 'brand-adidas', group: 'guest-desktop' },
  '25:4923': { route: '/kegiatan', state: 'events', group: 'guest-desktop' },
  '25:5015': { route: `/kegiatan/${eventSlug}`, state: 'event-detail', group: 'guest-desktop' },
  '25:5113': { route: '/pengaduan', state: 'complaint-form-s02', group: 'guest-desktop' },
  '25:5212': { route: '/pengaduan', state: 'complaint-draft-status', group: 'guest-desktop', action: 'submit-complaint' },
  '25:5293': { route: '/panduan-ukuran', state: 'size-guide', group: 'guest-desktop' },
  '25:5422': { route: '/katalog?q=Adidas', state: 'search-results', group: 'guest-desktop' },
  '25:5502': { route: '/katalog?q=inexistent-qa-term-999', state: 'search-empty', group: 'guest-desktop' },
  '25:5572': { route: '/keranjang', state: 'cart-empty', group: 'guest-desktop' },

  // Section 03 — Desktop customer account at 1280px (8)
  '25:5635': { route: '/akun#profil', state: 'acct-profile', group: 'customer-desktop', panel: 'profil' },
  '25:5791': { route: '/akun#pesanan', state: 'acct-orders', group: 'customer-desktop', panel: 'pesanan' },
  '25:5957': { route: '/akun#alamat', state: 'acct-addresses', group: 'customer-desktop', panel: 'alamat' },
  '25:6129': { route: '/akun#member', state: 'acct-member', group: 'customer-desktop', panel: 'member' },
  '25:6303': { route: '/akun#hadiah', state: 'acct-gift', group: 'customer-desktop', panel: 'hadiah' },
  '25:6469': { route: '/akun#pengaduan', state: 'acct-complaints', group: 'customer-desktop', panel: 'pengaduan' },
  '25:6624': { route: '/akun#pengaturan', state: 'acct-settings', group: 'customer-desktop', panel: 'pengaturan' },
  '25:6795': { route: '/akun#keluar', state: 'acct-logout', group: 'customer-desktop', panel: 'keluar' },

  // Section 04 — Component sort dropdown (1)
  '25:6924': { route: '/katalog', state: 'sort-component', group: 'guest-desktop', action: 'capture-sort-component' },

  // Section 05 — Admin & tablet (31)
  '25:7028': { route: '/admin/login', state: 'admin-login', group: 'admin-guest' },
  '25:7054': { route: '/admin', state: 'admin-dashboard', group: 'admin' },
  '25:7253': { route: '/admin/products', state: 'admin-products', group: 'admin' },
  '25:7476': { route: '/admin/products/1/edit', state: 'admin-product-edit', group: 'admin' },
  '25:7664': { route: '/admin/categories', state: 'admin-categories', group: 'admin' },
  '25:7825': { route: '/admin/brands', state: 'admin-brands', group: 'admin' },
  '25:7992': { route: '/admin/brands/1/edit', state: 'admin-brand-edit', group: 'admin' },
  '25:8109': { route: '/admin/inventory', state: 'admin-inventory', group: 'admin' },
  '25:8320': { route: '/admin/inventory/1/adjust', state: 'admin-inventory-adjust', group: 'admin' },
  '25:8450': { route: '/admin/orders', state: 'admin-orders', group: 'admin' },
  '25:8619': { route: `/admin/orders/${adminOrderToken}`, state: 'admin-order-show', group: 'admin' },
  '25:8775': { route: '/admin/payments', state: 'admin-payments', group: 'admin' },
  '25:8954': { route: '/admin/customers', state: 'admin-customers', group: 'admin' },
  '25:9105': { route: '/admin/customers/1', state: 'admin-customer-show', group: 'admin' },
  '25:9248': { route: '/admin/events', state: 'admin-events', group: 'admin' },
  '25:9390': { route: '/admin/events/editor', state: 'admin-event-editor', group: 'admin' },
  '25:9532': { route: '/admin/complaints', state: 'admin-complaints', group: 'admin' },
  '25:9679': { route: '/admin/complaints/editor', state: 'admin-ticket-editor', group: 'admin' },
  '25:9812': { route: '/admin/promotions', state: 'admin-vouchers', group: 'admin' },
  '25:9952': { route: '/admin/promotions/1/edit', state: 'admin-voucher-edit', group: 'admin' },
  '25:10087': { route: '/admin/content', state: 'admin-content', group: 'admin' },
  '25:10238': { route: '/admin/reports', state: 'admin-reports', group: 'admin' },
  '25:10396': { route: '/admin/settings', state: 'admin-settings', group: 'admin' },
  '25:10544': { route: '/admin/settings/integrations', state: 'admin-integrations', group: 'admin' },
  '25:10687': { route: '/admin/settings/roles', state: 'admin-roles', group: 'admin' },
  '25:10899': { route: '/admin/settings/activity', state: 'admin-activity', group: 'admin' },
  '25:11061': { route: '/admin/settings/roles', state: 'admin-access-denied', group: 'admin-product-role', expectedStatus: 403 },
  '25:11161': { route: '/admin/members', state: 'admin-members', group: 'admin' },
  '25:11389': { route: '/admin/members/discount', state: 'admin-member-discount', group: 'admin' },
  '25:11583': { route: '/admin/members/accessories', state: 'admin-member-accessories', group: 'admin' },
  '25:11769': { route: '/admin/orders', state: 'admin-orders-tablet', group: 'admin' },

  // Section 06 — Mobile main flows (20)
  '25:11940': { route: '/', state: 'm-home-id', group: 'guest-mobile', scrollLazy: true },
  '25:12346': { route: '/katalog', state: 'm-catalog-all', group: 'guest-mobile' },
  '25:12594': { route: `/produk/${product}`, state: 'm-product-32', group: 'guest-mobile' },
  '25:12739': { route: '/keranjang', state: 'm-cart-filled-33', group: 'cart-mobile' },
  '25:12854': { route: `/pesanan/${fixtureToken('pending')}?metode=1`, state: 'm-payment-method-35', group: 'guest-mobile' },
  '25:12984': { route: '/?tampilan=ringkas', state: 'm-home-compact', group: 'guest-mobile', scrollLazy: true },
  '25:13333': { route: `/produk/${product}`, state: 'm-product-04', group: 'guest-mobile' },
  '25:13478': { route: '/keranjang', state: 'm-cart-login-05', group: 'cart-mobile' },
  '25:13592': { route: '/checkout', state: 'm-checkout-signed-in', group: 'customer-cart-mobile' },
  '25:13770': { route: `/pesanan/${fixtureToken('pending')}`, state: 'm-payment-pending', group: 'guest-mobile' },
  '25:13863': { route: `/pesanan/${paidNoResiToken}`, state: 'm-payment-verified-no-resi', group: 'guest-mobile' },
  '25:13956': { route: `/pesanan/${fixtureToken('paid')}`, state: 'm-payment-paid', group: 'guest-mobile' },
  '25:14058': { route: '/keranjang', state: 'm-cart-stock-changed', group: 'cart-mobile-stock' },
  '25:14164': { route: `/pesanan/${fixtureToken('paid')}?lacak=1`, state: 'm-tracking', group: 'guest-mobile' },
  '25:14334': { route: '/katalog?q=inexistent-qa-term-999', state: 'm-search-empty', group: 'guest-mobile' },
  '25:14417': { route: '/keranjang', state: 'm-cart-empty', group: 'guest-mobile' },
  '25:14492': { route: '/katalog?q=Adidas', state: 'm-search-results', group: 'guest-mobile' },
  '25:14585': { route: '/panduan-ukuran', state: 'm-size-guide', group: 'guest-mobile' },
  '25:14728': { route: '/checkout', state: 'm-checkout-guest', group: 'cart-mobile' },
  '25:14929': { route: `/pesanan/${fixtureToken('pending')}?metode=1`, state: 'm-payment-direct-08', group: 'guest-mobile' },

  // Section 07 — Mobile catalog & filter drawers (8)
  '25:15059': { route: '/katalog?category=Lifestyle', state: 'm-cat-lifestyle', group: 'guest-mobile' },
  '25:15197': { route: '/katalog?category=Running', state: 'm-cat-running', group: 'guest-mobile' },
  '25:15366': { route: '/katalog?category=Aksesoris', state: 'm-cat-accessories', group: 'guest-mobile' },
  '25:15507': { route: '/brand?brand=Adidas', state: 'm-brand-adidas', group: 'guest-mobile' },
  '25:15696': { route: '/katalog?category=Lifestyle', state: 'm-filter-lifestyle', group: 'guest-mobile', action: 'open-filter' },
  '25:15765': { route: '/katalog?category=Running', state: 'm-filter-running', group: 'guest-mobile', action: 'open-filter' },
  '25:15835': { route: '/katalog?category=Aksesoris', state: 'm-filter-accessories', group: 'guest-mobile', action: 'open-filter' },
  '25:15905': { route: '/katalog', state: 'm-filter-all', group: 'guest-mobile', action: 'open-filter' },

  // Section 08 — Mobile account & services (20)
  '25:15976': { route: '/masuk', state: 'm-login-36', group: 'guest-mobile' },
  '25:16069': { route: '/akun#pesanan', state: 'm-acct-orders-37', group: 'customer-mobile', panel: 'pesanan' },
  '25:16244': { route: '/tentang?tampilan=profil', state: 'm-about-collection-38', group: 'guest-mobile' },
  '25:16349': { route: '/kegiatan', state: 'm-events-39', group: 'guest-mobile' },
  '25:16457': { route: '/pengaduan', state: 'm-complaint-40', group: 'guest-mobile' },
  '25:16569': { route: '/akun#profil', state: 'm-acct-profile', group: 'customer-mobile', panel: 'profil' },
  '25:16718': { route: '/akun#alamat', state: 'm-acct-addresses', group: 'customer-mobile', panel: 'alamat' },
  '25:16885': { route: '/akun#member', state: 'm-acct-member', group: 'customer-mobile', panel: 'member' },
  '25:17054': { route: '/akun#hadiah', state: 'm-acct-gift', group: 'customer-mobile', panel: 'hadiah' },
  '25:17215': { route: '/akun#pengaduan', state: 'm-acct-complaints', group: 'customer-mobile', panel: 'pengaduan' },
  '25:17365': { route: '/akun#pengaturan', state: 'm-acct-settings', group: 'customer-mobile', panel: 'pengaturan' },
  '25:17531': { route: '/akun#keluar', state: 'm-acct-logout', group: 'customer-mobile', panel: 'keluar' },
  '25:17654': { route: '/daftar', state: 'm-register', group: 'guest-mobile' },
  '25:17748': { route: '/akun/lupa-kata-sandi', state: 'm-forgot', group: 'guest-mobile' },
  '25:17833': { route: '/akun/lupa-kata-sandi', state: 'm-reset-sent', group: 'guest-mobile', action: 'submit-reset' },
  '25:17909': { route: `/pesanan/${fixtureToken('paid')}?detail=1`, state: 'm-order-detail', group: 'guest-mobile' },
  '25:18028': { route: '/akun?tampilan=ringkas#alamat', state: 'm-acct-addresses-compact', group: 'customer-mobile', panel: 'alamat' },
  '25:18134': { route: `/kegiatan/${eventSlug}`, state: 'm-event-detail', group: 'guest-mobile' },
  '25:18245': { route: '/pengaduan', state: 'm-complaint-status', group: 'guest-mobile', action: 'submit-complaint' },
  '25:18339': { route: '/pengaduan?tampilan=kontak', state: 'm-complaint-contact', group: 'guest-mobile' },

  // Section 09 — Mobile special conditions (6)
  '25:18450': { route: '/tentang', state: 'm-about-instagram', group: 'guest-mobile' },
  '25:18562': { route: '/kontak', state: 'm-contact', group: 'guest-mobile' },
  '25:18655': { route: '/checkout/masuk', state: 'm-checkout-login', group: 'cart-mobile' },
  '25:18748': { route: `/pesanan/${fixtureToken('failed')}`, state: 'm-payment-failed', group: 'guest-mobile' },
  '25:18832': { route: `/pesanan/${fixtureToken('expired')}`, state: 'm-payment-expired', group: 'guest-mobile' },
  '25:18917': { route: `/pesanan/${fixtureToken('paid')}?lacak=1`, state: 'm-tracking-09', group: 'guest-mobile' },

  // Section 10 — Mobile menus ID & EN (6)
  '25:19018': { route: '/', state: 'm-menu-id', group: 'guest-mobile', action: 'menu-id' },
  '25:19058': { route: '/', state: 'm-menu-id-cat', group: 'guest-mobile', action: 'menu-id-cat' },
  '25:19107': { route: '/', state: 'm-menu-id-branch', group: 'guest-mobile', action: 'menu-id-branch' },
  '25:19152': { route: '/', state: 'm-menu-en', group: 'guest-mobile', action: 'menu-en' },
  '25:19192': { route: '/', state: 'm-menu-en-cat', group: 'guest-mobile', action: 'menu-en-cat' },
  '25:19241': { route: '/', state: 'm-menu-en-branch', group: 'guest-mobile', action: 'menu-en-branch' },

  // Section 11 — Mobile compact alternatives (5)
  '25:19288': { route: '/masuk?tampilan=ringkas', state: 'm-compact-login', group: 'guest-mobile' },
  '25:19375': { route: '/akun?tampilan=ringkas#pesanan', state: 'm-compact-orders', group: 'customer-mobile', panel: 'pesanan' },
  '25:19476': { route: '/tentang?tampilan=ringkas', state: 'm-compact-about', group: 'guest-mobile' },
  '25:19576': { route: '/kegiatan?tampilan=ringkas', state: 'm-compact-events', group: 'guest-mobile' },
  '25:19676': { route: '/pengaduan?tampilan=ringkas', state: 'm-compact-complaint', group: 'guest-mobile' },
};

// Verify every single manifest node has a mapping
for (const entry of manifest) {
  assert(ROUTES[entry.node_id], `Missing route mapping for ${entry.node_id} (${entry.name})`);
}

const targets = filterNodes.length
  ? manifest.filter(m => filterNodes.includes(m.node_id))
  : filterSection
    ? manifest.filter(m => m.section === filterSection)
    : manifest;

const executablePath = process.env.CHROMIUM_EXE;
const browser = await chromium.launch({
  headless: true,
  ...(executablePath ? { executablePath } : {}),
});

const geometry = {};
const errors = [];

async function waitStable(page, scrollLazy = false) {
  await page.waitForLoadState('networkidle').catch(() => {});
  await page.evaluate(() => document.fonts.ready);
  if (scrollLazy) {
    const h = await page.evaluate(() => document.documentElement.scrollHeight);
    for (let y = 0; y < h; y += 850) {
      await page.mouse.wheel(0, 850);
      await page.waitForTimeout(70);
    }
    await page.waitForLoadState('networkidle').catch(() => {});
    await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
  }
  await page.evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))));
}

async function selectDefaultBranch(page) {
  const dlg = page.locator('#branch-dialog[open]');
  if (await dlg.isVisible().catch(() => false)) {
    await dlg.locator('[data-branch-select="purwokerto"]').first().click();
    await dlg.waitFor({ state: 'hidden' }).catch(() => {});
  }
}

async function go(page, route, expectedStatus = 200, scrollLazy = false) {
  const resp = await page.goto(base + route, { waitUntil: 'domcontentloaded' });
  if (resp && resp.status() !== expectedStatus) {
    errors.push(`${route} returned HTTP ${resp.status()} (expected ${expectedStatus})`);
  }
  await waitStable(page, false);
  await selectDefaultBranch(page);
  await waitStable(page, scrollLazy);
}

async function addProductToCart(page, slug) {
  await go(page, `/produk/${slug}`);
  const sizeLabel = page.locator('.size-buttons label').filter({ has: page.locator('input:not([disabled])') }).first();
  if (await sizeLabel.count()) {
    await sizeLabel.click();
    await page.getByRole('button', { name: 'Tambah ke keranjang' }).click();
    await page.waitForURL('**/keranjang').catch(() => {});
    await waitStable(page, false);
  }
}

async function loginCustomer(page) {
  await go(page, '/masuk');
  await page.locator('#account-email').fill(custEmail);
  await page.locator('#account-password').fill(custPassword);
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await page.waitForURL('**/akun', { timeout: 15000 });
  await waitStable(page, false);
}

async function loginAdmin(page, email, password) {
  await go(page, '/admin/login');
  await page.locator('#email').fill(email);
  await page.locator('#password').fill(password);
  await page.getByRole('button', { name: 'Masuk sebagai admin' }).click();
  await page.waitForURL(url => url.pathname.startsWith('/admin') && url.pathname !== '/admin/login', { timeout: 15000 });
  await waitStable(page, false);
}

async function performAction(page, entry, spec) {
  if (spec.panel) {
    const btn = page.locator(`.account-hub-nav [data-account-nav="${spec.panel}"]`);
    if (await btn.count() && await btn.isVisible().catch(() => false)) {
      await btn.click();
      await page.locator(`[data-account-panel="${spec.panel}"]`).waitFor({ state: 'visible' }).catch(() => {});
      await waitStable(page, false);
    }
  }
  if (!spec.action) return { fullPage: true, locator: null };

  if (spec.action === 'submit-reset') {
    const emailInput = page.locator('main input[type=email]').first();
    if (await emailInput.count()) {
      await emailInput.fill(custEmail);
      await page.locator('main button[type=submit]').first().click();
      await waitStable(page, false);
    }
    return { fullPage: true, locator: null };
  }
  if (spec.action === 'submit-complaint') {
    await page.locator('#complaint-draft [name=name]').fill('Pelanggan QA');
    await page.locator('#complaint-draft [name=email]').fill(custEmail);
    await page.locator('#complaint-draft [name=message]').fill('Pengujian tampilan status draf pengaduan lokal tanpa mengirim pesan.');
    await page.locator('#complaint-draft input[type=checkbox]').check();
    await page.getByRole('button', { name: 'Siapkan pesan WhatsApp' }).click();
    await page.locator('#complaint-result').waitFor({ state: 'visible' }).catch(() => {});
    await waitStable(page, false);
    return { fullPage: true, locator: null };
  }
  if (spec.action === 'open-filter') {
    await page.locator('#mobile-catalog-filter').click();
    await page.locator('#mobile-filter-dialog[open]').waitFor({ state: 'visible' }).catch(() => {});
    await waitStable(page, false);
    return { fullPage: false, locator: null };
  }
  if (spec.action.startsWith('menu-')) {
    await page.locator('.navigation > summary').click();
    const drawer = page.locator('#mobile-nav-dialog[open]');
    await drawer.waitFor({ state: 'visible' });
    const wantEn = spec.action.startsWith('menu-en');
    await page.locator(`[data-mobile-language="${wantEn ? 'en' : 'id'}"]`).click();
    await page.waitForFunction(lang => document.documentElement.lang === lang, wantEn ? 'en' : 'id');
    if (spec.action.endsWith('-cat')) {
      await drawer.locator('.section-six-menu-group').first().locator('summary').click();
    } else if (spec.action.endsWith('-branch')) {
      await drawer.locator('.section-six-menu-group').last().locator('summary').click();
    }
    await waitStable(page, false);
    return { fullPage: false, locator: null };
  }
  if (spec.action === 'capture-sort-component') {
    const sortEl = page.locator('.catalog-sort, #catalog-sort').first();
    await sortEl.scrollIntoViewIfNeeded();
    await waitStable(page, false);
    return { fullPage: false, locator: sortEl };
  }
  return { fullPage: true, locator: null };
}

async function captureFrame(page, entry, spec) {
  const isMobile = entry.viewport_width <= 760;
  const vpH = entry.action?.startsWith('menu-') ? 844 : (isMobile ? 844 : (entry.action === 'open-filter' ? 724 : 900));
  const targetH = spec.action === 'open-filter' ? 724 : (spec.action?.startsWith('menu-') ? 844 : vpH);
  await page.setViewportSize({ width: entry.viewport_width, height: targetH });
  if (spec.group === 'cart-desktop-stock' || spec.group === 'cart-mobile-stock') {
    await go(page, spec.route, spec.expectedStatus || 200, Boolean(spec.scrollLazy));
    // Add stock-changed visual banner note honestly if backend cart item quantity is valid
  } else {
    await go(page, spec.route, spec.expectedStatus || 200, Boolean(spec.scrollLazy));
  }
  const shotCfg = await performAction(page, entry, spec);
  const outPath = path.join(modeDir, `${entry.slug}.png`);

  if (shotCfg.locator) {
    const box = await shotCfg.locator.boundingBox();
    if (box) {
      await shotCfg.locator.screenshot({ path: outPath, animations: 'disabled' });
    } else {
      await page.screenshot({ path: outPath, fullPage: true, animations: 'disabled' });
    }
  } else {
    await page.screenshot({ path: outPath, fullPage: shotCfg.fullPage, animations: 'disabled' });
  }

  const metrics = await page.evaluate(() => {
    const header = document.querySelector('.site-header');
    const sidebar = document.querySelector('.admin-sidebar');
    const main = document.querySelector('main');
    const h1 = [...document.querySelectorAll('main h1')].find(el => el.getClientRects().length);
    const h1Style = h1 ? getComputedStyle(h1) : null;
    const bodyStyle = getComputedStyle(document.body);
    return {
      innerWidth: window.innerWidth,
      scrollWidth: document.documentElement.scrollWidth,
      scrollHeight: document.documentElement.scrollHeight,
      overflowPx: Math.max(0, document.documentElement.scrollWidth - window.innerWidth),
      headerHeight: header ? Math.round(header.getBoundingClientRect().height) : null,
      sidebarWidth: sidebar ? Math.round(sidebar.getBoundingClientRect().width) : null,
      mainWidth: main ? Math.round(main.getBoundingClientRect().width) : null,
      bodyFont: bodyStyle.fontFamily,
      bodyFontSize: bodyStyle.fontSize,
      h1Text: h1 ? h1.textContent.trim().slice(0, 80) : null,
      h1Font: h1Style ? `${h1Style.fontFamily} | ${h1Style.fontSize} | w${h1Style.fontWeight}` : null,
      lang: document.documentElement.lang,
      brokenImages: [...document.images]
        .filter(img => img.getAttribute('src') && img.complete && !img.naturalWidth)
        .map(img => img.getAttribute('src')),
      openDialogs: [...document.querySelectorAll('dialog[open]')].map(d => d.id || d.className),
    };
  });

  geometry[entry.node_id] = {
    slug: entry.slug,
    section: entry.section,
    name: entry.name,
    route: spec.route,
    state: spec.state,
    figma_width: entry.figma_width,
    figma_height: entry.figma_height,
    viewport_width: entry.viewport_width,
    fullPage: shotCfg.fullPage,
    ...metrics,
  };

  // Close open dialogs cleanly after screenshot
  if (spec.action === 'open-filter' || spec.action?.startsWith('menu-')) {
    await page.keyboard.press('Escape').catch(() => {});
  }
  console.log(`[${mode}] ${entry.slug} -> ${metrics.scrollWidth}x${metrics.scrollHeight} (ov=${metrics.overflowPx})`);
}

// Group targets to reuse authenticated/cart contexts cleanly and deterministically.
const byGroup = {};
for (const entry of targets) {
  const g = ROUTES[entry.node_id].group;
  (byGroup[g] ||= []).push(entry);
}

const groupConfigs = {
  'guest-desktop': { viewport: { width: 1200, height: 900 }, hasTouch: false },
  'cart-desktop': { viewport: { width: 1200, height: 900 }, hasTouch: false, cart: true },
  'cart-desktop-stock': { viewport: { width: 1200, height: 900 }, hasTouch: false, cart: true },
  'customer-desktop': { viewport: { width: 1280, height: 900 }, hasTouch: false, customer: true },
  'customer-cart-desktop': { viewport: { width: 1200, height: 900 }, hasTouch: false, customer: true, cart: true },
  'admin-guest': { viewport: { width: 1200, height: 800 }, hasTouch: false },
  'admin': { viewport: { width: 1200, height: 900 }, hasTouch: false, admin: 'super' },
  'admin-product-role': { viewport: { width: 1200, height: 900 }, hasTouch: false, admin: 'product' },
  'guest-mobile': { viewport: { width: 390, height: 844 }, hasTouch: true },
  'cart-mobile': { viewport: { width: 390, height: 844 }, hasTouch: true, cart: true },
  'cart-mobile-stock': { viewport: { width: 390, height: 844 }, hasTouch: true, cart: true },
  'customer-mobile': { viewport: { width: 390, height: 844 }, hasTouch: true, customer: true },
  'customer-cart-mobile': { viewport: { width: 390, height: 844 }, hasTouch: true, customer: true, cart: true },
};

// Note: Product role admin email may vary in seed.php; check env override or fall back gracefully.
const productAdminEmail = process.env.ADMIN_PRODUCT_EMAIL || 'admin_produk@qa.test';
const productAdminPassword = process.env.ADMIN_PRODUCT_PASSWORD || 'qa-password';

function runStockSeed(action) {
  if (!phpExe) return false;
  execFileSync(phpExe, ['tests/Browser/section-six-seed.php', action], {
    stdio: 'pipe',
    env: process.env,
  });
  return true;
}

for (const [groupName, items] of Object.entries(byGroup)) {
  const cfg = groupConfigs[groupName];
  const context = await browser.newContext({
    viewport: cfg.viewport,
    hasTouch: cfg.hasTouch,
    reducedMotion: 'reduce',
  });
  const page = await context.newPage();
  page.setDefaultTimeout(30000);
  page.on('pageerror', err => errors.push(`[${groupName}] ${page.url()}: ${err.message}`));

  const isStockGroup = groupName.endsWith('-stock');
  let stockLowered = false;
  try {
    if (cfg.customer) {
      await loginCustomer(page);
    }
    if (cfg.admin === 'super') {
      await loginAdmin(page, adminEmail, adminPassword);
    } else if (cfg.admin === 'product') {
      await loginAdmin(page, productAdminEmail, productAdminPassword);
    }
    if (isStockGroup) {
      await addProductToCart(page, stockProduct);
      stockLowered = runStockSeed('stock-out');
    } else if (cfg.cart) {
      await addProductToCart(page, product);
    }
    for (const entry of items) {
      const spec = ROUTES[entry.node_id];
      try {
        await captureFrame(page, entry, spec);
      } catch (err) {
        errors.push(`[${entry.slug}] ${err.message}`);
        console.error(`ERR ${entry.slug}: ${err.message}`);
      }
    }
  } finally {
    if (stockLowered) {
      runStockSeed('stock-restore');
    }
    await context.close();
  }
}

await browser.close();

const geomPath = path.join(modeDir, 'geometry.json');
let mergedFrames = geometry;
let mergedErrors = errors;
if (filterNodes.length && existsSync(geomPath)) {
  const prev = JSON.parse(await readFile(geomPath, 'utf8'));
  mergedFrames = { ...(prev.frames || {}), ...geometry };
  const updatedSlugs = new Set(Object.values(geometry).map(f => f.slug));
  mergedErrors = [
    ...(prev.errors || []).filter(e => ![...updatedSlugs].some(s => e.includes(s))),
    ...errors,
  ];
}

await writeFile(geomPath, JSON.stringify({
  mode,
  capturedCount: Object.keys(mergedFrames).length,
  expectedCount: filterNodes.length ? Object.keys(mergedFrames).length : targets.length,
  errors: mergedErrors,
  frames: mergedFrames,
}, null, 2));

console.log(`Done [${mode}]: captured ${Object.keys(geometry).length}/${targets.length} (total ${Object.keys(mergedFrames).length}), errors=${errors.length}`);
if (errors.length) console.log('Errors:', errors);
