import { chromium } from 'playwright';

const BASE = process.env.QA_BASE_URL || 'http://planet_shoes_purwokerto.test';

const results = [];
const allErrors = [];

function record(name, ok, detail = '') {
  results.push({ name, ok, detail });
  console.log(`${ok ? 'PASS' : 'FAIL'} | ${name}${detail ? ' — ' + detail : ''}`);
}

function attachMonitors(page, label) {
  const errors = [];
  page.on('pageerror', err => {
    const msg = `[${label}] pageerror: ${err.message}`;
    errors.push(msg);
    allErrors.push(msg);
  });
  page.on('console', msg => {
    if (msg.type() === 'error') {
      const text = msg.text();
      // Ignore expected external map/nominatim tile network blocks in headless sandbox
      if (/tile\.openstreetmap\.org|nominatim\.openstreetmap\.org/i.test(text)) return;
      const entry = `[${label}] console.error: ${text}`;
      errors.push(entry);
      allErrors.push(entry);
    }
  });
  page.on('response', resp => {
    const status = resp.status();
    const url = resp.url();
    if (!url.startsWith(BASE)) return;
    if (status >= 500) {
      const entry = `[${label}] HTTP ${status} ${url}`;
      errors.push(entry);
      allErrors.push(entry);
    } else if (status === 404 && /\.(js|css|svg|png|webp|jpg|jpeg|woff2?)(\?|$)/i.test(url)) {
      const entry = `[${label}] Broken asset 404 ${url}`;
      errors.push(entry);
      allErrors.push(entry);
    }
  });
  return errors;
}

const browser = await chromium.launch({ headless: true });

try {
  // =========================================================================
  // 1. PUBLIC STOREFRONT PAGES (DESKTOP) + BRAND DROPDOWN + BRANCH SWITCH
  // =========================================================================
  {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const page = await ctx.newPage();
    const errors = attachMonitors(page, 'Storefront-Desktop');

    await page.goto(`${BASE}/?cabang=purwokerto`, { waitUntil: 'networkidle' });
    await page.evaluate(() => localStorage.setItem('planet_shoes_preferred_branch', 'purwokerto'));

    const publicPages = [
      '/?cabang=purwokerto',
      '/?cabang=purbalingga',
      '/?cabang=purwokerto',
      '/katalog',
      '/kategori',
      '/brand',
      '/kegiatan',
      '/tentang',
      '/cabang',
      '/kontak',
      '/pengaduan',
      '/keranjang',
      '/masuk',
      '/daftar',
    ];
    let publicFailed = [];
    for (const p of publicPages) {
      const resp = await page.goto(`${BASE}${p}`, { waitUntil: 'networkidle' });
      if (!resp || resp.status() !== 200) {
        publicFailed.push(`${p}=${resp?.status()}`);
      }
    }
    record('All 14 public storefront pages return HTTP 200', publicFailed.length === 0, publicFailed.join(', ') || '14/14 OK');

    // Brand Dropdown with logos & search
    await page.goto(`${BASE}/?cabang=purwokerto`, { waitUntil: 'networkidle' });
    await page.click('[data-nav-toggle="nav-brands"]');
    await page.waitForSelector('#nav-brands:not([hidden])');
    await page.waitForTimeout(350);
    const totalBrands = await page.locator('#brand-menu-list li').count();
    const logoImgs = await page.locator('#brand-menu-list img.brand-choice-logo').count();
    const brokenBrandImgs = await page.evaluate(() =>
      [...document.querySelectorAll('#brand-menu-list img.brand-choice-logo')]
        .filter(img => img.complete && img.naturalWidth === 0)
        .map(img => img.src)
    );
    record('Brand dropdown displays real logos with zero broken images', totalBrands >= 49 && logoImgs >= 28 && brokenBrandImgs.length === 0, `${logoImgs}/${totalBrands} logos, broken=${brokenBrandImgs.length}`);

    await page.fill('#brand-menu-query', 'Yonex');
    const filteredCount = await page.locator('#brand-menu-list li').count();
    record('Brand dropdown live search filters accurately', filteredCount === 1, `filtered=${filteredCount}`);
    await page.click('#brand-menu-clear');
    const restoredCount = await page.locator('#brand-menu-list li').count();
    record('Brand dropdown clear button restores all brands', restoredCount === totalBrands, `restored=${restoredCount}`);

    // Branch switch PUR -> PBG with transition overlay + Lewati
    await page.click('.nav-branch-trigger');
    await page.locator('#nav-branches [data-branch-link="purbalingga"]').first().click();
    await page.waitForSelector('#branch-transition-overlay:not([hidden])');
    const skipLabel = (await page.textContent('[data-branch-transition-skip]'))?.trim();
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle' }),
      page.click('[data-branch-transition-skip]'),
    ]);
    const pbgCity = (await page.locator('[data-branch-nav-city]').first().textContent())?.trim();
    record('Branch switch PUR -> PBG transition overlay & Lewati works', skipLabel === 'Lewati' && pbgCity === 'Purbalingga', pbgCity);

    // Switch back PBG -> PUR
    await page.click('.nav-branch-trigger');
    await page.locator('#nav-branches [data-branch-link="purwokerto"]').first().click();
    await page.waitForSelector('#branch-transition-overlay:not([hidden])');
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle' }),
      page.click('[data-branch-transition-skip]'),
    ]);
    const purCity = (await page.locator('[data-branch-nav-city]').first().textContent())?.trim();
    record('Branch switch PBG -> PUR restores Purwokerto context', purCity === 'Purwokerto', purCity);

    record('Public storefront desktop has 0 JS/console/500/asset errors', errors.length === 0, errors.join(' ; '));
    await ctx.close();
  }

  // =========================================================================
  // 2. CUSTOMER AUTH + PROFILE DATE PICKER + ADDRESS MAP PICKER + FULL CRUD + DELETE MODAL
  // =========================================================================
  {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const page = await ctx.newPage();
    const errors = attachMonitors(page, 'Customer-Desktop');

    // Intercept any accidental native dialog (confirm/alert) — MUST NEVER happen
    let nativeDialogFired = false;
    page.on('dialog', async d => {
      nativeDialogFired = true;
      await d.dismiss();
    });

    await page.goto(`${BASE}/?cabang=purwokerto`, { waitUntil: 'networkidle' });
    await page.evaluate(() => localStorage.setItem('planet_shoes_preferred_branch', 'purwokerto'));
    await page.goto(`${BASE}/masuk`, { waitUntil: 'networkidle' });

    const loginResponses = [];
    page.on('response', r => {
      if (r.url().includes('/masuk') || r.url().includes('/akun')) {
        loginResponses.push(`${r.status()} ${r.request().method()} ${r.url()}`);
      }
    });

    await page.fill('[data-account-form="login"] input[name="email"]', 'qa-dec30@planet-shoes.test');
    await page.fill('[data-account-form="login"] input[name="password"]', 'Password!123');
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle' }),
      page.click('[data-account-form="login"] button[type="submit"]'),
    ]);
    const loginAlerts = (await page.locator('[role="alert"], .form-error, .account-alert').allTextContents()).map(t => t.trim()).filter(Boolean);
    record('Customer login succeeds and lands on account hub', page.url().includes('/akun'), `${page.url()} | ${loginResponses.join(' -> ')} | alerts=${loginAlerts.join('; ')}`);

    // Profile Birth Date Picker + DB persistence
    await page.goto(`${BASE}/akun#profil`, { waitUntil: 'networkidle' });
    await page.click('[data-date-picker-open]');
    await page.waitForSelector('#ps-date-picker-dialog[open]');
    await page.selectOption('[data-dp-year]', '1997');
    await page.selectOption('[data-dp-month]', '5');
    await page.click('.ps-date-day[data-dp-iso="1997-05-12"]');
    await page.click('[data-dp-apply]');
    const displayDate = await page.inputValue('#profile-birth-date-display');
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle' }),
      page.click('[data-profile-form] button[type="submit"]'),
    ]);
    await page.reload({ waitUntil: 'networkidle' });
    const savedBirth = await page.inputValue('#profile-birth-date');
    record('Customer profile birth_date saves & reloads from DB', savedBirth === '1997-05-12' && displayDate.includes('Mei 1997'), `${savedBirth} / ${displayDate}`);

    // Address section: Map Picker + Full Create + Edit + Custom Delete Modal (Cancel + Confirm)
    await page.click('.account-hub-nav [data-account-nav="alamat"]');
    await page.waitForSelector('[data-account-panel="alamat"]:not([hidden])');
    await page.waitForSelector('[data-address-list-state="ready"]');

    // Wait for province select to be enabled
    await page.waitForFunction(() => {
      const sel = document.getElementById('addr-province');
      return sel && !sel.disabled && sel.options.length > 1;
    }, { timeout: 15000 });

    // Open Map Picker -> verify Purwokerto default -> set custom coordinates -> confirm
    await page.click('#addr-map-btn');
    await page.waitForSelector('#ps-map-picker-dialog[open]');
    const defLat = await page.inputValue('[data-map-lat]');
    const defLng = await page.inputValue('[data-map-lng]');
    await page.fill('[data-map-lat]', '-7.41850000');
    await page.fill('[data-map-lng]', '109.24500000');
    await page.click('[data-map-confirm]');
    record('Map Picker defaults to Purwokerto & confirms custom coordinates', defLat.startsWith('-7.4167') && defLng.startsWith('109.2432') && (await page.inputValue('#addr-latitude')).startsWith('-7.4185'), `def=(${defLat},${defLng})`);

    // Fill address fields & cascading regions
    await page.fill('#addr-label', 'QA Browser Temp');
    await page.fill('#addr-recipient', 'QA Temp Penerima');
    await page.fill('#addr-phone', '081234567891');
    await page.selectOption('#addr-province', { index: 1 });
    await page.waitForFunction(() => {
      const sel = document.getElementById('addr-city');
      return sel && !sel.disabled && sel.options.length > 1;
    }, { timeout: 15000 });
    await page.selectOption('#addr-city', { index: 1 });
    await page.waitForFunction(() => {
      const sel = document.getElementById('addr-district');
      return sel && !sel.disabled && sel.options.length > 1;
    }, { timeout: 15000 });
    await page.selectOption('#addr-district', { index: 1 });
    await page.waitForFunction(() => {
      const sel = document.getElementById('addr-subdistrict');
      return sel && !sel.disabled && sel.options.length > 1;
    }, { timeout: 15000 });
    await page.selectOption('#addr-subdistrict', { index: 1 });
    await page.fill('#addr-postal', '53114');
    await page.fill('#addr-street', 'Jl. QA Browser Full E2E No. 99');

    await page.click('[data-address-submit]');
    await page.waitForFunction(() => document.querySelector('[data-address-list]')?.textContent?.includes('QA Browser Temp'), { timeout: 15000 });
    const listTextAfterCreate = await page.textContent('[data-address-list]');
    record('Address create persists GPS coordinates and renders in list', listTextAfterCreate.includes('QA Browser Temp') && listTextAfterCreate.includes('-7.4185'), 'saved & displayed');

    // Delete via custom modal: first Cancel, then Confirm (no page reload, no native confirm)
    const tempCard = page.locator('.account-address-card', { hasText: 'QA Browser Temp' });
    await tempCard.locator('[data-address-delete]').click();
    await page.waitForSelector('#account-address-delete-dialog[open]');
    const modalTitle = (await page.textContent('#address-delete-dialog-title'))?.trim();
    await page.click('[data-address-delete-cancel]');
    const stillPresent = await tempCard.count();
    record('Custom address delete modal cancel keeps address intact', modalTitle === 'Hapus alamat ini?' && stillPresent === 1 && !nativeDialogFired, `title=${modalTitle}`);

    await tempCard.locator('[data-address-delete]').click();
    await page.waitForSelector('#account-address-delete-dialog[open]');
    await page.click('[data-address-delete-confirm]');
    await page.waitForFunction(() => !document.querySelector('[data-address-list]')?.textContent?.includes('QA Browser Temp'), { timeout: 15000 });
    record('Custom address delete modal confirm deletes address asynchronously', !nativeDialogFired, 'deleted cleanly');

    // Visit remaining Account Hub tabs
    for (const tab of ['pesanan', 'member', 'pengaduan', 'pengaturan']) {
      const btn = page.locator(`.account-hub-nav [data-account-nav="${tab}"]`);
      if (await btn.count() > 0) {
        await btn.first().click();
        await page.waitForTimeout(150);
      }
    }
    record('All customer account hub tabs switch without error', errors.length === 0, errors.join(' ; '));
    await ctx.close();
  }

  // =========================================================================
  // 3. MOBILE RESPONSIVE QA (390x844)
  // =========================================================================
  {
    const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true });
    const page = await ctx.newPage();
    const errors = attachMonitors(page, 'Mobile-390');

    await page.goto(`${BASE}/?cabang=purwokerto`, { waitUntil: 'networkidle' });
    await page.evaluate(() => localStorage.setItem('planet_shoes_preferred_branch', 'purwokerto'));

    const mobileRoutes = ['/?cabang=purwokerto', '/katalog', '/brand', '/kategori', '/masuk'];
    let overflowPages = [];
    for (const r of mobileRoutes) {
      await page.goto(`${BASE}${r}`, { waitUntil: 'networkidle' });
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 2);
      if (overflow) overflowPages.push(r);
    }
    record('Mobile (390x844) public pages have 0 horizontal overflow', overflowPages.length === 0, overflowPages.join(', ') || '5/5 OK');
    record('Mobile (390x844) has 0 JS/console/500/asset errors', errors.length === 0, errors.join(' ; '));
    await ctx.close();
  }

  // =========================================================================
  // 4. ADMIN CMS FULL AUDIT — SUPER ADMIN, ADMIN PURWOKERTO, ADMIN PURBALINGGA
  // =========================================================================
  const loginAdmin = async (email, password, label) => {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const page = await ctx.newPage();
    const errors = attachMonitors(page, label);
    await page.goto(`${BASE}/admin/login`, { waitUntil: 'networkidle' });
    const hasLoginDropdown = await page.locator('#login_branch').count();
    await page.fill('.admin-login-form #email', email);
    await page.fill('.admin-login-form #password', password);
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle' }),
      page.click('.admin-login-form button[type="submit"]'),
    ]);
    const badge = (await page.textContent('[data-admin-identity-badge]'))?.trim();
    const hasHeaderDropdown = await page.locator('#admin-branch-switch').count();
    return { ctx, page, errors, badge, hasLoginDropdown, hasHeaderDropdown };
  };

  // 4a. SUPER ADMIN — crawl EVERY admin section
  {
    const { ctx, page, errors, badge, hasLoginDropdown, hasHeaderDropdown } = await loginAdmin('admin@planet-shoes.test', 'password', 'SuperAdmin');
    record('Super Admin badge & zero branch dropdowns', badge === 'SUPER ADMIN' && hasLoginDropdown === 0 && hasHeaderDropdown === 0, `badge=${badge}`);

    const superRoutes = [
      '/admin',
      '/admin/products',
      '/admin/products/create',
      '/admin/categories',
      '/admin/brands',
      '/admin/brands/create',
      '/admin/inventory',
      '/admin/orders',
      '/admin/payments',
      '/admin/customers',
      '/admin/shipments',
      '/admin/pengiriman/instant',
      '/admin/shipments/history',
      '/admin/members',
      '/admin/members/discount',
      '/admin/members/loyalty',
      '/admin/events',
      '/admin/content',
      '/admin/complaints',
      '/admin/reviews',
      '/admin/promotions',
      '/admin/reports',
      '/admin/settings',
      '/admin/settings/integrations',
      '/admin/settings/roles',
      '/admin/ai/settings',
      '/admin/ai/knowledge',
      '/admin/ai/conversations',
      '/admin/branches',
      '/admin/settings/activity',
      '/admin/notifications',
    ];
    let failedSuper = [];
    for (const r of superRoutes) {
      const resp = await page.goto(`${BASE}${r}`, { waitUntil: 'networkidle' });
      if (!resp || resp.status() !== 200) {
        failedSuper.push(`${r}=${resp?.status()}`);
      }
    }
    record(`Super Admin visits all ${superRoutes.length} CMS routes (HTTP 200)`, failedSuper.length === 0, failedSuper.join(', ') || `${superRoutes.length}/${superRoutes.length} OK`);

    // Check Brand CMS Edit & Logo live preview card
    await page.goto(`${BASE}/admin/brands`, { waitUntil: 'networkidle' });
    await page.locator('.admin-actions a', { hasText: 'Edit & Logo' }).first().click();
    await page.waitForLoadState('networkidle');
    const hasDropdownPreview = await page.locator('[data-logo-dropdown-preview]').count();
    record('Admin Brand Edit & Logo page renders live dropdown preview', hasDropdownPreview === 1);

    record('Super Admin crawl has 0 JS/console/500/asset errors', errors.length === 0, errors.join(' ; '));
    await ctx.close();
  }

  // 4b. ADMIN PURWOKERTO — allowed PUR + Instant, denied Super Admin routes
  {
    const { ctx, page, errors, badge, hasLoginDropdown, hasHeaderDropdown } = await loginAdmin('admin.pur@qa.test', 'Password!123', 'AdminPUR');
    record('Admin PUR badge & zero branch dropdowns', badge === 'ADMIN PURWOKERTO' && hasLoginDropdown === 0 && hasHeaderDropdown === 0, `badge=${badge}`);

    const purAllowed = ['/admin', '/admin/products', '/admin/orders', '/admin/payments', '/admin/shipments', '/admin/pengiriman/instant', '/admin/shipments/history', '/admin/customers', '/admin/reports'];
    let purFail = [];
    for (const r of purAllowed) {
      const resp = await page.goto(`${BASE}${r}`, { waitUntil: 'networkidle' });
      if (!resp || resp.status() !== 200) purFail.push(`${r}=${resp?.status()}`);
    }
    record('Admin PUR accesses operational & Instant CMS routes (HTTP 200)', purFail.length === 0, purFail.join(', ') || `${purAllowed.length}/${purAllowed.length} OK`);

    let allowExpected403 = false;
    const origErrors = errors;
    // Check 0 errors on all allowed routes before intentional 403 probes
    record('Admin PUR allowed routes have 0 JS/console/500/asset errors', origErrors.length === 0, origErrors.join(' ; '));

    const purDenied = ['/admin/settings', '/admin/settings/roles', '/admin/branches'];
    let purDeniedFail = [];
    for (const r of purDenied) {
      const resp = await page.goto(`${BASE}${r}`, { waitUntil: 'networkidle' });
      if (!resp || resp.status() !== 403) purDeniedFail.push(`${r}=${resp?.status()}`);
    }
    record('Admin PUR denied global Super Admin routes (HTTP 403)', purDeniedFail.length === 0, purDeniedFail.join(', ') || '3/3 403');
    // Remove expected 403 console logs from the intentional negative-test block
    for (let i = allErrors.length - 1; i >= 0; i--) {
      if (allErrors[i].startsWith('[AdminPUR] console.error: Failed to load resource: the server responded with a status of 403')) {
        allErrors.splice(i, 1);
      }
    }
    await ctx.close();
  }

  // 4c. ADMIN PURBALINGGA — allowed PBG, DENIED Instant CMS & global routes
  {
    const { ctx, page, errors, badge, hasLoginDropdown, hasHeaderDropdown } = await loginAdmin('admin.pbg@qa.test', 'Password!123', 'AdminPBG');
    record('Admin PBG badge & zero branch dropdowns', badge === 'ADMIN PURBALINGGA' && hasLoginDropdown === 0 && hasHeaderDropdown === 0, `badge=${badge}`);

    const pbgAllowed = ['/admin', '/admin/products', '/admin/orders', '/admin/payments', '/admin/shipments', '/admin/shipments/history', '/admin/customers', '/admin/reports'];
    let pbgFail = [];
    for (const r of pbgAllowed) {
      const resp = await page.goto(`${BASE}${r}`, { waitUntil: 'networkidle' });
      if (!resp || resp.status() !== 200) pbgFail.push(`${r}=${resp?.status()}`);
    }
    record('Admin PBG accesses operational routes (HTTP 200)', pbgFail.length === 0, pbgFail.join(', ') || `${pbgAllowed.length}/${pbgAllowed.length} OK`);

    record('Admin PBG allowed routes have 0 JS/console/500/asset errors', errors.length === 0, errors.join(' ; '));

    const pbgDenied = ['/admin/pengiriman/instant', '/admin/settings', '/admin/settings/roles', '/admin/branches'];
    let pbgDeniedFail = [];
    for (const r of pbgDenied) {
      const resp = await page.goto(`${BASE}${r}`, { waitUntil: 'networkidle' });
      if (!resp || resp.status() !== 403) pbgDeniedFail.push(`${r}=${resp?.status()}`);
    }
    record('Admin PBG denied Instant CMS & global routes (HTTP 403)', pbgDeniedFail.length === 0, pbgDeniedFail.join(', ') || '4/4 403');
    for (let i = allErrors.length - 1; i >= 0; i--) {
      if (allErrors[i].startsWith('[AdminPBG] console.error: Failed to load resource: the server responded with a status of 403')) {
        allErrors.splice(i, 1);
      }
    }
    await ctx.close();
  }
} finally {
  await browser.close();
}

const passed = results.filter(r => r.ok).length;
console.log(`\n========================================`);
console.log(`FULL QA SUMMARY: ${passed}/${results.length} PASS | Total runtime errors: ${allErrors.length}`);
console.log(`========================================`);
if (allErrors.length > 0) {
  console.log('Runtime errors detail:\n' + allErrors.join('\n'));
}
if (passed !== results.length || allErrors.length > 0) {
  process.exitCode = 1;
}
