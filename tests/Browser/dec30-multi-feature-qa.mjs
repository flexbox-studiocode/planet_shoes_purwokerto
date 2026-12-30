import { chromium } from 'playwright';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
const outDir = path.join(root, 'docs/QA/dec-30-evidence');
const BASE = process.env.QA_BASE_URL || 'http://planet_shoes_purwokerto.test';

await mkdir(outDir, { recursive: true });

const results = [];
function record(name, ok, detail = '') {
  results.push({ name, ok, detail });
  console.log(`${ok ? 'PASS' : 'FAIL'} | ${name}${detail ? ' — ' + detail : ''}`);
}

const browser = await chromium.launch({ headless: true });

try {
  // -------------------------------------------------------------------------
  // 1. Desktop Customer QA: Profile Birth Date Picker, Map Picker, Delete Modal, Branch Switch
  // -------------------------------------------------------------------------
  const custCtx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
  const page = await custCtx.newPage();

  // Pre-seed branch preference so first-visit modal doesn't intercept login
  await page.goto(`${BASE}/masuk`, { waitUntil: 'networkidle' });
  await page.evaluate(() => localStorage.setItem('planet_shoes_preferred_branch', 'purwokerto'));
  await page.reload({ waitUntil: 'networkidle' });

  await page.fill('[data-account-form="login"] input[name="email"]', 'qa-dec30@planet-shoes.test');
  await page.fill('[data-account-form="login"] input[name="password"]', 'Password!123');
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.click('[data-account-form="login"] button[type="submit"]'),
  ]);

  // 1a. Profile Birth Date + Custom Date Picker
  await page.goto(`${BASE}/akun#profil`, { waitUntil: 'networkidle' });
  await page.click('[data-date-picker-open]');
  await page.waitForSelector('#ps-date-picker-dialog[open]');
  await page.waitForTimeout(350);
  await page.selectOption('[data-dp-year]', '1998');
  await page.selectOption('[data-dp-month]', '8');
  await page.click('.ps-date-day[data-dp-iso="1998-08-17"]');
  await page.screenshot({ path: path.join(outDir, '01-desktop-date-picker.png') });
  await page.click('[data-dp-apply]');

  const hiddenBirthVal = await page.inputValue('#profile-birth-date');
  const displayBirthVal = await page.inputValue('#profile-birth-date-display');
  record('Desktop custom date picker commits ISO + Indonesian label', hiddenBirthVal === '1998-08-17' && displayBirthVal.includes('Agustus 1998'), `${hiddenBirthVal} / ${displayBirthVal}`);

  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.click('[data-profile-form] button[type="submit"]'),
  ]);
  await page.reload({ waitUntil: 'networkidle' });
  const persistedBirthVal = await page.inputValue('#profile-birth-date');
  record('Profile birth_date persists in DB across reload', persistedBirthVal === '1998-08-17', persistedBirthVal);

  // 1b. Address Map Picker + Custom Delete Modal
  await page.click('.account-hub-nav [data-account-nav="alamat"]');
  await page.waitForSelector('[data-account-panel="alamat"]:not([hidden])');
  await page.waitForSelector('[data-address-list-state="ready"]');

  // Open add address form if collapsed (mobile compact mode) & launch Map Location Picker
  if (await page.locator('[data-address-add]').isVisible()) {
    await page.click('[data-address-add]');
  }
  await page.click('#addr-map-btn');
  await page.waitForSelector('#ps-map-picker-dialog[open]');
  await page.waitForTimeout(900);
  const initialMapLat = await page.inputValue('[data-map-lat]');
  const initialMapLng = await page.inputValue('[data-map-lng]');
  record('Map Picker defaults to Purwokerto origin when inputs are blank', initialMapLat.startsWith('-7.4167') && initialMapLng.startsWith('109.2432'), `${initialMapLat}, ${initialMapLng}`);
  await page.screenshot({ path: path.join(outDir, '02-desktop-map-picker.png') });
  await page.fill('[data-map-lat]', '-7.41720000');
  await page.fill('[data-map-lng]', '109.24410000');
  await page.click('[data-map-confirm]');
  const filledLat = await page.inputValue('#addr-latitude');
  const filledLng = await page.inputValue('#addr-longitude');
  record('Desktop Map Picker confirms coordinates into form', filledLat.startsWith('-7.4172') && filledLng.startsWith('109.2441'), `${filledLat}, ${filledLng}`);

  // Custom Delete Modal (open & cancel without deleting)
  const deleteTrigger = page.locator('[data-address-delete]').first();
  if (await deleteTrigger.count() > 0) {
    await deleteTrigger.click();
    await page.waitForSelector('#account-address-delete-dialog[open]');
    await page.waitForTimeout(350);
    await page.screenshot({ path: path.join(outDir, '03-desktop-address-delete-modal.png') });
    const modalTitle = await page.textContent('#address-delete-dialog-title');
    await page.click('[data-address-delete-cancel]');
    const isClosed = !(await page.locator('#account-address-delete-dialog[open]').count());
    record('Custom address delete modal opens and cancels cleanly', modalTitle?.trim() === 'Hapus alamat ini?' && isClosed, modalTitle?.trim());
  } else {
    record('Custom address delete modal opens and cancels cleanly', false, 'No saved address rendered');
  }

  // 1c. Storefront Branch Switch Transition Overlay (<=7s + Lewati)
  await page.goto(`${BASE}/?cabang=purwokerto`, { waitUntil: 'networkidle' });
  await page.click('.nav-branch-trigger');
  const pbgOption = page.locator('#nav-branches [data-branch-link="purbalingga"]').first();
  await pbgOption.click();
  await page.waitForSelector('#branch-transition-overlay:not([hidden])');
  await page.waitForTimeout(350);
  await page.screenshot({ path: path.join(outDir, '04-desktop-branch-transition.png') });
  const skipText = await page.textContent('[data-branch-transition-skip]');
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.click('[data-branch-transition-skip]'),
  ]);
  const afterSwitchCity = await page.locator('[data-branch-nav-city]').first().textContent();
  record('Branch switch transition overlay renders and Lewati navigates to target branch', skipText?.trim() === 'Lewati' && (page.url().includes('cabang=purbalingga') || afterSwitchCity?.includes('Purbalingga')), `${page.url()} (${afterSwitchCity?.trim()})`);

  await custCtx.close();

  // -------------------------------------------------------------------------
  // 2. Mobile Customer QA (390x844): Date Picker + Map Picker
  // -------------------------------------------------------------------------
  const mobCtx = await browser.newContext({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true });
  const mobPage = await mobCtx.newPage();
  await mobPage.goto(`${BASE}/masuk`, { waitUntil: 'networkidle' });
  await mobPage.evaluate(() => localStorage.setItem('planet_shoes_preferred_branch', 'purwokerto'));
  await mobPage.reload({ waitUntil: 'networkidle' });
  await mobPage.fill('[data-account-form="login"] input[name="email"]', 'qa-dec30@planet-shoes.test');
  await mobPage.fill('[data-account-form="login"] input[name="password"]', 'Password!123');
  await Promise.all([
    mobPage.waitForNavigation({ waitUntil: 'networkidle' }),
    mobPage.click('[data-account-form="login"] button[type="submit"]'),
  ]);

  await mobPage.goto(`${BASE}/akun#profil`, { waitUntil: 'networkidle' });
  await mobPage.click('[data-date-picker-open]');
  await mobPage.waitForSelector('#ps-date-picker-dialog[open]');
  await mobPage.waitForTimeout(350);
  await mobPage.screenshot({ path: path.join(outDir, '05-mobile-date-picker.png') });
  const mobDateOverflow = await mobPage.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 2);
  await mobPage.locator('[data-dp-cancel]').first().click();
  record('Mobile custom date picker opens cleanly without overflow', !mobDateOverflow, `390x844 overflow=${mobDateOverflow}`);

  await mobPage.click('[data-account-nav="alamat"]');
  await mobPage.waitForSelector('[data-account-panel="alamat"]:not([hidden])');
  await mobPage.waitForSelector('[data-address-list-state="ready"]');
  if (await mobPage.locator('[data-address-add]').isVisible()) {
    await mobPage.click('[data-address-add]');
  }
  await mobPage.click('#addr-map-btn');
  await mobPage.waitForSelector('#ps-map-picker-dialog[open]');
  await mobPage.waitForTimeout(900);
  await mobPage.screenshot({ path: path.join(outDir, '06-mobile-map-picker.png') });
  const mobMapOverflow = await mobPage.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 2);
  await mobPage.locator('[data-map-cancel]').first().click();
  record('Mobile Map Location Picker opens cleanly without overflow', !mobMapOverflow, `390x844 overflow=${mobMapOverflow}`);
  await mobCtx.close();

  // -------------------------------------------------------------------------
  // 3. Admin QA: Login (no dropdown), Super Admin, Admin PUR (Instant OK), Admin PBG (Instant 403)
  // -------------------------------------------------------------------------
  const adminLoginAndCheck = async (email, password, expectedBadge, screenshotName, checkInstant) => {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const p = await ctx.newPage();
    await p.goto(`${BASE}/admin/login`, { waitUntil: 'networkidle' });
    const hasLoginBranchDropdown = await p.locator('#login_branch').count();
    await p.fill('.admin-login-form #email', email);
    await p.fill('.admin-login-form #password', password);
    await Promise.all([
      p.waitForNavigation({ waitUntil: 'networkidle' }),
      p.click('.admin-login-form button[type="submit"]'),
    ]);
    const badge = (await p.textContent('[data-admin-identity-badge]'))?.trim();
    const hasHeaderDropdown = await p.locator('#admin-branch-switch').count();
    await p.screenshot({ path: path.join(outDir, screenshotName) });
    record(`Admin ${expectedBadge} identity & no dropdown`, badge === expectedBadge && hasLoginBranchDropdown === 0 && hasHeaderDropdown === 0, `badge=${badge}`);

    if (checkInstant === 'allow') {
      const resp = await p.goto(`${BASE}/admin/pengiriman/instant`, { waitUntil: 'networkidle' });
      await p.screenshot({ path: path.join(outDir, '09-admin-pur-instant-cms.png') });
      record(`Admin ${expectedBadge} accesses Instant CMS`, resp?.status() === 200, `HTTP ${resp?.status()}`);
    } else if (checkInstant === 'deny') {
      const resp = await p.goto(`${BASE}/admin/pengiriman/instant`, { waitUntil: 'networkidle' });
      record(`Admin ${expectedBadge} denied Instant CMS (403)`, resp?.status() === 403, `HTTP ${resp?.status()}`);
    }
    await ctx.close();
  };

  await adminLoginAndCheck('admin@planet-shoes.test', 'password', 'SUPER ADMIN', '07-admin-super-dashboard.png', null);
  await adminLoginAndCheck('admin.pur@qa.test', 'Password!123', 'ADMIN PURWOKERTO', '08-admin-pur-dashboard.png', 'allow');
  await adminLoginAndCheck('admin.pbg@qa.test', 'Password!123', 'ADMIN PURBALINGGA', '10-admin-pbg-dashboard.png', 'deny');
} finally {
  await browser.close();
}

const failed = results.filter(r => !r.ok);
console.log(`\nSummary: ${results.length - failed.length}/${results.length} PASS`);
if (failed.length > 0) {
  process.exitCode = 1;
}
