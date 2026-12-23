import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';

const { chromium, firefox, webkit } = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');

const base = process.env.STOREFRONT_QA_URL;
const output = process.env.STOREFRONT_QA_OUTPUT;
const productSlug = process.env.STOREFRONT_QA_PRODUCT || 'contoh-sepatu-running-lite';
const customerEmail = process.env.STOREFRONT_QA_EMAIL || 'qa-section06-chromium@qa.test';
const customerPassword = process.env.STOREFRONT_QA_PASSWORD || 'qa-password';
const adminEmail = process.env.ADMIN_QA_EMAIL || 'admin@planet-shoes.test';
const adminPassword = process.env.ADMIN_QA_PASSWORD || 'password';
const engineName = process.env.STOREFRONT_QA_ENGINE || 'chromium';
const captureMode = process.env.PHASE5_CAPTURE || 'all'; // 'all' | 'before' | 'after'
const widths = (process.env.STOREFRONT_QA_WIDTHS || '320,360,390,430,760,761,768,1024,1100,1101,1200,1280,1440,1920')
  .split(',')
  .map(Number);

assert(base && output, 'Set STOREFRONT_QA_URL and STOREFRONT_QA_OUTPUT.');
assert(['127.0.0.1', 'localhost'].includes(new URL(base).hostname), 'Use a local isolated QA instance.');
await mkdir(output, { recursive: true });

const fixtureToken = state => createHash('sha256').update('section-one-qa-' + state).digest('hex');
const executablePath = process.env[engineName.toUpperCase() + '_EXE'];
const browser = await { chromium, firefox, webkit }[engineName].launch({
  headless: true,
  ...(executablePath ? { executablePath } : {}),
});

const report = {
  engine: engineName,
  widths,
  checks: [],
  findings: [],
  actions: [],
  errors: [],
  boundaryTransitions: [],
};

async function saveReport() {
  await writeFile(path.join(output, `phase5-${engineName}.json`), JSON.stringify(report, null, 2));
}

async function selectDefaultBranch(page) {
  const branch = page.locator('#branch-dialog[open]');
  if (await branch.isVisible().catch(() => false)) {
    await branch.locator('[data-branch-select="purwokerto"]').first().click();
    await branch.waitFor({ state: 'hidden' });
  }
}

async function go(page, route, expectedStatus = 200) {
  const response = await page.goto(base + route, { waitUntil: 'domcontentloaded' });
  if (response) assert.equal(response.status(), expectedStatus, `${route} returned ${response.status()}`);
  await page.waitForLoadState('networkidle');
  await selectDefaultBranch(page);
  await page.evaluate(() => document.fonts.ready);
  await page.evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))));
}

async function collectMetrics(page, label, route, width, isAdmin = false) {
  return page.evaluate(({ label, route, width, isAdmin }) => {
    const docWidth = document.documentElement.scrollWidth;
    const brokenImages = [...document.images]
      .filter(img => img.getAttribute('src') && img.complete && !img.naturalWidth)
      .map(img => img.getAttribute('src'));
    const openDialogs = document.querySelectorAll('dialog[open]').length;
    const openAccount = document.querySelector('#open-account');
    const openAccountAriaCurrent = openAccount ? openAccount.getAttribute('aria-current') : null;
    const bodyClasses = [...document.body.classList];
    const header = document.querySelector('.site-header');
    const headerRect = header ? header.getBoundingClientRect() : null;
    const headerOverflow = header ? header.scrollWidth > header.clientWidth + 1 : false;

    const overlappingControls = [];
    if (!isAdmin && header && headerRect) {
      const logo = header.querySelector('.logo');
      const actions = header.querySelector('.header-actions');
      const nav = header.querySelector('.navigation nav');
      const checkRect = el => {
        if (!el) return null;
        const r = el.getBoundingClientRect();
        if (r.width === 0 || r.height === 0) return null;
        return r;
      };
      const overlaps = (a, b) =>
        a && b && a.left < b.right - 2 && a.right > b.left + 2 && a.top < b.bottom - 2 && a.bottom > b.top + 2;
      const lr = checkRect(logo);
      const ar = checkRect(actions);
      const nr = nav && getComputedStyle(nav).display !== 'none' ? checkRect(nav) : null;
      if (overlaps(lr, ar)) overlappingControls.push('logo<->header-actions');
      if (overlaps(lr, nr)) overlappingControls.push('logo<->nav');
      if (overlaps(nr, ar)) overlappingControls.push('nav<->header-actions');
    }

    const sidebar = isAdmin ? document.querySelector('.admin-sidebar') : null;
    const sidebarStyle = sidebar ? getComputedStyle(sidebar) : null;
    const workspace = isAdmin ? document.querySelector('.admin-workspace') : null;
    const sidebarRect = sidebar ? sidebar.getBoundingClientRect() : null;
    const workspaceRect = workspace ? workspace.getBoundingClientRect() : null;
    const adminOverlap =
      isAdmin && sidebarRect && workspaceRect && width > 760
        ? workspaceRect.left < sidebarRect.right - 1
        : false;
    const adminSidebarPosition = sidebarStyle ? sidebarStyle.position : null;

    return {
      label,
      route,
      width,
      documentWidth: docWidth,
      overflowPx: Math.max(0, docWidth - width),
      headerOverflow,
      overlappingControls,
      adminOverlap,
      adminSidebarPosition,
      brokenImages,
      openDialogs,
      openAccountAriaCurrent,
      hasBodyCompactHeader: bodyClasses.includes('phase-four-compact-header'),
    };
  }, { label, route, width, isAdmin });
}

async function auditRoute(page, label, route, { shotWidths = [], isAdmin = false, expectWidths = widths } = {}) {
  await go(page, route);
  for (const width of expectWidths) {
    await page.setViewportSize({ width, height: 844 });
    await page.waitForFunction(expected => window.innerWidth === expected, width);
    await page.waitForLoadState('networkidle');
    await page.evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))));
    await page.waitForTimeout(40);
    const metrics = await collectMetrics(page, label, route, width, isAdmin);
    report.checks.push(metrics);

    if (metrics.overflowPx > 1) {
      const offenders = await page.evaluate(() => {
        const vw = innerWidth;
        return [...document.querySelectorAll('*')]
          .filter(el => el.getBoundingClientRect().right > vw + 1)
          .slice(0, 12)
          .map(el => ({
            tag: el.tagName.toLowerCase(),
            id: el.id || undefined,
            cls: (el.className && typeof el.className === 'string' ? el.className.slice(0, 80) : undefined),
            right: Math.round(el.getBoundingClientRect().right),
            width: Math.round(el.getBoundingClientRect().width),
          }));
      });
      report.findings.push({ type: 'overflow', label, route, width, overflowPx: metrics.overflowPx, offenders });
    }
    if (metrics.headerOverflow) {
      report.findings.push({ type: 'header-overflow', label, route, width });
    }
    if (metrics.overlappingControls.length > 0) {
      report.findings.push({ type: 'header-overlap', label, route, width, pairs: metrics.overlappingControls });
    }
    if (metrics.adminOverlap) {
      report.findings.push({ type: 'admin-overlap', label, route, width });
    }
    if (metrics.brokenImages.length > 0) {
      report.findings.push({ type: 'broken-image', label, route, width, images: metrics.brokenImages });
    }
    if (metrics.openDialogs > 0) {
      report.findings.push({ type: 'unexpected-dialog', label, route, width, openDialogs: metrics.openDialogs });
    }

    if (engineName === 'chromium' && shotWidths.includes(width)) {
      if (label.includes('home') || label === 'catalog' || label === 'brand-adidas' || label === 'about') {
        const height = await page.evaluate(() => document.documentElement.scrollHeight);
        for (let offset = 0; offset < height; offset += 800) {
          await page.evaluate(y => window.scrollTo({ top: y, behavior: 'instant' }), offset);
          await page.waitForTimeout(60);
        }
        await page.waitForLoadState('networkidle');
        await page.waitForFunction(
          () => [...document.images]
            .filter(img => img.getAttribute('src') && img.getClientRects().length > 0)
            .every(img => img.complete),
          { timeout: 10000 },
        ).catch(() => {});
      }
      await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
      await page.screenshot({
        path: path.join(output, `${label}-${width}.jpg`),
        fullPage: true,
        type: 'jpeg',
        quality: 82,
        animations: 'disabled',
      });
    }
  }
  await saveReport();
}

try {
  // ---- STOREFRONT AUDIT (guest) ----
  const guestContext = await browser.newContext({ viewport: { width: 1280, height: 844 }, reducedMotion: 'reduce' });
  const page = await guestContext.newPage();
  page.on('pageerror', err => report.errors.push(`[guest] ${err.message}`));

  const storefrontRoutes = [
    ['home', '/', [390, 1200, 1280]],
    ['home-compact', '/?tampilan=ringkas', [390]],
    ['catalog', '/katalog', [390, 1200]],
    ['catalog-running', '/katalog?category=Running', []],
    ['search', '/katalog?q=qa', [390]],
    ['brand-adidas', '/brand?brand=Adidas', [390, 1200]],
    ['product', `/produk/${productSlug}`, [390, 1200]],
    ['cart-empty', '/keranjang', [390]],
    ['about', '/tentang', [390]],
    ['about-compact', '/tentang?tampilan=ringkas', [390]],
    ['contact', '/kontak', [1200]],
    ['complaint', '/pengaduan', [390]],
    ['complaint-compact', '/pengaduan?tampilan=ringkas', [390]],
    ['events', '/kegiatan', [390]],
    ['events-compact', '/kegiatan?tampilan=ringkas', [390]],
    ['sizeguide', '/panduan-ukuran', [390]],
    ['login', '/masuk', [390]],
    ['login-compact', '/masuk?tampilan=ringkas', [390]],
    ['register', '/daftar', [390]],
    ['forgot', '/akun/lupa-kata-sandi', []],
    ['payment-pending', `/pesanan/${fixtureToken('pending')}`, [390]],
    ['payment-paid', `/pesanan/${fixtureToken('paid')}`, [390, 1200]],
    ['order-detail', `/pesanan/${fixtureToken('paid')}?detail=1`, [390]],
    ['order-tracking', `/pesanan/${fixtureToken('paid')}?lacak=1`, [390, 1200]],
  ];

  // For Firefox/WebKit use representative subset including all critical breakpoints
  const matrixWidths = engineName === 'chromium' ? widths : [320, 390, 760, 761, 1024, 1100, 1101, 1200, 1280];
  const primaryOnlyRoutes = engineName === 'chromium'
    ? storefrontRoutes
    : storefrontRoutes.filter(([lbl]) => ['home', 'catalog', 'product', 'brand-adidas', 'about-compact', 'login-compact', 'order-tracking'].includes(lbl));

  for (const [label, route, shotWidths] of primaryOnlyRoutes) {
    await auditRoute(page, label, route, { shotWidths, expectWidths: matrixWidths });
  }

  // ---- INTERACTION & ACCESSIBILITY QA (guest) ----
  await page.setViewportSize({ width: 1280, height: 844 });
  await go(page, '/');
  // Search overlay pointer + Escape
  await page.locator('#open-search').click();
  await page.locator('#query').waitFor({ state: 'visible' });
  await page.keyboard.press('Escape');
  await page.locator('#header-search').waitFor({ state: 'hidden' });
  // Language switch ID <-> EN on desktop
  await page.locator('#language-toggle').click();
  await page.waitForFunction(() => document.documentElement.lang === 'en');
  await page.locator('#language-toggle').click();
  await page.waitForFunction(() => document.documentElement.lang === 'id');
  // Hero carousel next/prev
  await page.locator('[data-hero-next]').click();
  await page.locator('[data-hero-prev]').click();
  // Category / Brand / Branch dropdowns
  await page.locator('[data-nav-toggle="nav-categories"]').click();
  await page.locator('#nav-categories').waitFor({ state: 'visible' });
  await page.keyboard.press('Escape');
  await page.locator('[data-nav-toggle="nav-branches"]').click();
  await page.locator('#nav-branches').waitFor({ state: 'visible' });
  await page.keyboard.press('Escape');
  report.actions.push('Desktop header search/Escape, ID/EN toggle, hero carousel, dropdowns verified.');

  // Breakpoint transition & layout restoration test on /katalog
  await go(page, '/katalog');
  const seq = [1280, 761, 760, 390, 761, 1100, 1101, 1280];
  for (const w of seq) {
    await page.setViewportSize({ width: w, height: 844 });
    await page.waitForFunction(expected => window.innerWidth === expected, w);
    await page.waitForFunction(
      isMobile => {
        const inDrawer = Boolean(document.querySelector('#mobile-filter-content .catalog-sidebar'));
        const inDesk = Boolean(document.querySelector('.catalog-layout > .catalog-sidebar'));
        return isMobile ? (inDrawer && !inDesk) : (inDesk && !inDrawer);
      },
      w <= 760,
      { timeout: 5000 },
    );
    const inMobileDrawer = await page.evaluate(() => Boolean(document.querySelector('#mobile-filter-content .catalog-sidebar')));
    const inDesktop = await page.evaluate(() => Boolean(document.querySelector('.catalog-layout > .catalog-sidebar')));
    report.boundaryTransitions.push({ route: '/katalog', width: w, inMobileDrawer, inDesktop });
    if (w <= 760) {
      assert(inMobileDrawer && !inDesktop, `Expected filter form inside mobile drawer at ${w}px`);
    } else {
      assert(inDesktop && !inMobileDrawer, `Expected filter form in desktop sidebar at ${w}px`);
    }
  }
  // Mobile drawer open & Escape focus restore at 390px
  await page.setViewportSize({ width: 390, height: 844 });
  await page.waitForTimeout(80);
  const filterBtn = page.locator('.section-six-filter-button');
  await filterBtn.click();
  await page.locator('#mobile-filter-dialog[open]').waitFor();
  if (engineName === 'chromium') {
    await page.screenshot({ path: path.join(output, 'catalog-filter-drawer-390.jpg'), fullPage: false, type: 'jpeg', quality: 82 });
  }
  await page.keyboard.press('Escape');
  await page.locator('#mobile-filter-dialog').waitFor({ state: 'hidden' });

  // Mobile menu drawer ID/EN
  await page.locator('.navigation > summary').click();
  const mobileMenu = page.locator('#mobile-nav-dialog[open]');
  await mobileMenu.waitFor();
  if (engineName === 'chromium') {
    await page.screenshot({ path: path.join(output, 'mobile-menu-390.jpg'), fullPage: false, type: 'jpeg', quality: 82 });
  }
  await mobileMenu.locator('[data-mobile-language="en"]').click();
  await page.waitForFunction(() => document.documentElement.lang === 'en');
  await mobileMenu.locator('[data-mobile-language="id"]').click();
  await page.waitForFunction(() => document.documentElement.lang === 'id');
  await page.keyboard.press('Escape');
  await page.locator('#mobile-nav-dialog').waitFor({ state: 'hidden' });
  report.actions.push('Catalog breakpoint restoration (1280->761->760->390->761->1100->1101->1280), filter drawer, and bilingual mobile menu verified.');

  // Size guide modal open/Escape + full product detail clickability
  await page.setViewportSize({ width: 1200, height: 844 });
  await go(page, `/produk/${productSlug}`);
  await page.locator('[data-size-guide]').first().click();
  await page.locator('#size-dialog[open]').waitFor();
  await page.keyboard.press('Escape');
  await page.locator('#size-dialog').waitFor({ state: 'hidden' });

  // Product detail size selection, quantity +/-, and description tabs
  const sizeLabels = page.locator('.size-buttons label');
  if ((await sizeLabels.count()) > 1) {
    await sizeLabels.nth(1).click();
  }
  const qtyInput = page.locator('.detail-quantity input[type="number"], .detail-quantity input').first();
  const plusBtn = page.locator('.detail-quantity button').last();
  const minusBtn = page.locator('.detail-quantity button').first();
  if (await qtyInput.isVisible().catch(() => false)) {
    const initialQty = Number(await qtyInput.inputValue());
    await plusBtn.click();
    const afterPlus = Number(await qtyInput.inputValue());
    assert.equal(afterPlus, initialQty + 1, 'Expected quantity + button to increment');
    await minusBtn.click();
    assert.equal(Number(await qtyInput.inputValue()), initialQty, 'Expected quantity - button to decrement');
  }
  const detailTabBtns = page.locator('.detail-tabs [role="tab"], .detail-tabs button');
  if ((await detailTabBtns.count()) >= 3) {
    await detailTabBtns.nth(1).click();
    assert.equal(await detailTabBtns.nth(1).getAttribute('aria-selected'), 'true');
    await detailTabBtns.nth(2).click();
    assert.equal(await detailTabBtns.nth(2).getAttribute('aria-selected'), 'true');
    await detailTabBtns.nth(0).click();
    assert.equal(await detailTabBtns.nth(0).getAttribute('aria-selected'), 'true');
  }

  // Brand page desktop toolbar alignment & sort interaction
  await go(page, '/brand?brand=Adidas');
  const brandToolbarAlign = await page.evaluate(() => {
    const pills = document.querySelector('#brand-collection-links');
    const toolbar = document.querySelector('.brand-products-toolbar');
    if (!pills || !toolbar) return null;
    const pr = pills.getBoundingClientRect();
    const tr = toolbar.getBoundingClientRect();
    return { pillsY: Math.round(pr.y), toolbarY: Math.round(tr.y), deltaY: Math.abs(pr.y - tr.y) };
  });
  if (brandToolbarAlign && brandToolbarAlign.deltaY >= 16) {
    report.findings.push({ type: 'brand-toolbar-misaligned', route: '/brand?brand=Adidas', width: 1200, detail: brandToolbarAlign });
  }
  await page.locator('#brand-sort').selectOption('low');
  await page.waitForFunction(() => location.search.includes('sort=low'));
  await page.locator('#brand-sort').selectOption('featured');

  // Paid order summary divider + double-dot check & tracking yellow badge check
  await go(page, `/pesanan/${fixtureToken('paid')}`);
  const paidCheck = await page.evaluate(() => {
    const metas = [...document.querySelectorAll('.checkout-summary-meta')].map(el => el.textContent.trim());
    const hasDoubleDot = metas.some(text => /·\s*·/.test(text));
    const list = document.querySelector('.section-one-status .status-box .checkout-summary-items');
    const borderBottomWidth = list ? getComputedStyle(list).borderBottomWidth : null;
    return { metas, hasDoubleDot, borderBottomWidth };
  });
  if (paidCheck.hasDoubleDot) {
    report.findings.push({ type: 'double-middle-dot', route: '/pesanan/paid', detail: paidCheck });
  }
  if (paidCheck.borderBottomWidth && paidCheck.borderBottomWidth !== '0px') {
    report.findings.push({ type: 'duplicate-summary-divider', route: '/pesanan/paid', detail: paidCheck });
  }

  await go(page, `/pesanan/${fixtureToken('paid')}?lacak=1`);
  const trackingCheck = await page.evaluate(() => {
    const badge = document.querySelector('.page-heading .section-one-badge');
    const copyBtn = document.querySelector('[data-copy-target="tracking-number"]');
    return {
      hasAccentClass: badge ? badge.classList.contains('section-one-badge-accent') : false,
      badgeBg: badge ? getComputedStyle(badge).backgroundColor : null,
      hasCopyBtn: Boolean(copyBtn),
    };
  });
  if (!trackingCheck.hasAccentClass) {
    report.findings.push({ type: 'tracking-badge-style', route: '/pesanan/paid?lacak=1', detail: trackingCheck });
  }
  if (trackingCheck.hasCopyBtn) {
    await page.locator('[data-copy-target="tracking-number"]').click();
  }

  report.actions.push(`Product detail tabs/qty/size, brand toolbar alignment (${JSON.stringify(brandToolbarAlign)}), paid summary (${JSON.stringify(paidCheck)}), and tracking badge (${JSON.stringify(trackingCheck)}) verified.`);
  await guestContext.close();

  // ---- AUTHENTICATED CUSTOMER CHECK (aria-current bug check + account views) ----
  const custContext = await browser.newContext({ viewport: { width: 1200, height: 844 }, reducedMotion: 'reduce' });
  const cPage = await custContext.newPage();
  cPage.on('pageerror', err => report.errors.push(`[customer] ${err.message}`));
  await go(cPage, '/masuk');
  await cPage.locator('#account-email').fill(customerEmail);
  await cPage.locator('#account-password').fill(customerPassword);
  await cPage.getByRole('button', { name: 'Masuk' }).click();
  await cPage.waitForURL('**/akun**');
  await cPage.waitForLoadState('networkidle');
  await selectDefaultBranch(cPage);

  // Verify #open-account aria-current on /akun vs /
  const onAccountAria = await cPage.locator('#open-account').getAttribute('aria-current');
  await auditRoute(cPage, 'account-profile', '/akun#profil', { shotWidths: [390, 1200], expectWidths: matrixWidths });
  await auditRoute(cPage, 'account-orders-compact', '/akun?tampilan=ringkas#pesanan', { shotWidths: [390], expectWidths: [390, 760, 761, 1200] });
  await go(cPage, '/');
  const onHomeAria = await cPage.locator('#open-account').getAttribute('aria-current');
  report.actions.push(`Authenticated #open-account aria-current: on /akun="${onAccountAria}", on /="${onHomeAria}"`);
  if (onHomeAria === 'page') {
    report.findings.push({ type: 'a11y-aria-current', route: '/', detail: '#open-account has aria-current="page" outside account page' });
  }

  // Mobile account hub nav card container & tab clickability at 390px
  await cPage.setViewportSize({ width: 390, height: 844 });
  await go(cPage, '/akun#profil');
  await cPage.waitForFunction(() => window.innerWidth === 390);
  const mobileNavBg = await cPage.locator('.account-hub-nav').evaluate(el => getComputedStyle(el).backgroundColor);
  if (mobileNavBg !== 'rgb(247, 247, 247)') {
    report.findings.push({ type: 'mobile-account-nav-bg', route: '/akun#profil', width: 390, actual: mobileNavBg });
  }
  for (const key of ['pesanan', 'alamat', 'member', 'pengaturan', 'profil']) {
    await cPage.locator(`.account-hub-nav [data-account-nav="${key}"]`).click();
    await cPage.locator(`[data-account-panel="${key}"]:not([hidden])`).waitFor({ state: 'visible' });
  }
  report.actions.push(`Mobile account nav container background="${mobileNavBg}" and 5 tab switches verified.`);
  await custContext.close();

  // ---- ADMIN AUDIT ----
  const adminContext = await browser.newContext({ viewport: { width: 1200, height: 844 }, reducedMotion: 'reduce' });
  const aPage = await adminContext.newPage();
  aPage.on('pageerror', err => report.errors.push(`[admin] ${err.message}`));
  await auditRoute(aPage, 'admin-login', '/admin/login', { shotWidths: [1200], isAdmin: true, expectWidths: [390, 760, 761, 1024, 1200] });
  // Verify Admin Login "Lupa kata sandi?" details disclosure toggles by real click and keyboard
  const forgotSummary = aPage.locator('.admin-login-options summary');
  await forgotSummary.click();
  assert.equal(await aPage.locator('.admin-login-options details').evaluate(el => el.open), true, 'Expected forgot password details to open on click');
  await forgotSummary.press('Enter');
  assert.equal(await aPage.locator('.admin-login-options details').evaluate(el => el.open), false, 'Expected forgot password details to close on Enter');
  const forgotMarker = await forgotSummary.evaluate(el => getComputedStyle(el).listStyleType);
  if (forgotMarker !== 'none') {
    report.findings.push({ type: 'admin-login-summary-marker', actual: forgotMarker });
  }
  await aPage.locator('#email').fill(adminEmail);
  await aPage.locator('#password').fill(adminPassword);
  await aPage.getByRole('button', { name: 'Masuk sebagai admin' }).click();
  await aPage.waitForURL(url => url.pathname.startsWith('/admin') && url.pathname !== '/admin/login');
  await aPage.waitForLoadState('networkidle');

  const adminRoutes = [
    ['admin-dashboard', '/admin', [1200]],
    ['admin-orders', '/admin/orders', [1024, 1200]],
    ['admin-products', '/admin/products', [390, 1200]],
    ['admin-inventory', '/admin/inventory', []],
    ['admin-settings', '/admin/settings', []],
  ];
  for (const [label, route, shotWidths] of adminRoutes) {
    await auditRoute(aPage, label, route, { shotWidths, isAdmin: true, expectWidths: matrixWidths });
  }

  // Verify Admin Dashboard Figma fidelity (action list typography, header link alignment, localized status)
  await aPage.setViewportSize({ width: 1200, height: 844 });
  await go(aPage, '/admin');
  const dashboardCheck = await aPage.evaluate(() => {
    const titles = [...document.querySelectorAll('.admin-action-list li > div > span')].map(el => ({
      text: el.textContent.trim(),
      fontSize: parseFloat(getComputedStyle(el).fontSize),
    }));
    const headH2 = document.querySelector('.admin-panel-head h2');
    const headLink = document.querySelector('.admin-panel-head a');
    const headDeltaY = headH2 && headLink
      ? Math.abs(headH2.getBoundingClientRect().top - headLink.getBoundingClientRect().top)
      : null;
    const timelineText = document.querySelector('.admin-timeline')?.textContent || '';
    return { titles, headDeltaY, hasRawPendingPayment: timelineText.includes('pending_payment') };
  });
  if (dashboardCheck.titles.length === 0 || dashboardCheck.titles.some(t => t.fontSize > 14)) {
    report.findings.push({ type: 'admin-dashboard-action-typography', detail: dashboardCheck });
  }
  if (dashboardCheck.headDeltaY !== null && dashboardCheck.headDeltaY > 12) {
    report.findings.push({ type: 'admin-dashboard-activity-header', detail: dashboardCheck });
  }
  if (dashboardCheck.hasRawPendingPayment) {
    report.findings.push({ type: 'admin-dashboard-raw-status', detail: dashboardCheck });
  }

  // Verify Admin Orders filter bar interaction at 1200px
  await go(aPage, '/admin/orders');
  await aPage.locator('.admin-orders-filters input[name="q"]').fill('QA-SECTION01');
  await aPage.locator('.admin-orders-filters select[name="status"]').selectOption('shipped');
  await aPage.locator('.admin-orders-filters button[type="submit"]').click();
  await aPage.waitForURL(url => url.pathname === '/admin/orders' && url.searchParams.get('q') === 'QA-SECTION01');
  report.actions.push(`Admin login disclosure, dashboard fidelity (${JSON.stringify(dashboardCheck)}), and orders filter submit verified.`);

  // Test admin bulk bar wrap & reduced-motion modal animation
  await aPage.setViewportSize({ width: 320, height: 844 });
  await go(aPage, '/admin/products');
  const bulkCheck = await aPage.evaluate(() => {
    const bar = document.querySelector('.admin-bulk-bar');
    const checkbox = document.querySelector('tbody input[type="checkbox"]');
    if (checkbox && !checkbox.checked) checkbox.click();
    if (!bar) return null;
    const s = getComputedStyle(bar);
    return {
      flexWrap: s.flexWrap,
      scrollWidth: bar.scrollWidth,
      clientWidth: bar.clientWidth,
      docOverflow: document.documentElement.scrollWidth - innerWidth,
    };
  });
  let modalReducedMotion = null;
  const archiveBtn = aPage.locator('.admin-bulk-bar [data-bulk-archive], .admin-bulk-bar button[type="submit"]').first();
  if (await archiveBtn.isVisible().catch(() => false)) {
    await archiveBtn.click();
    const dlg = aPage.locator('#admin-confirm-modal[open]');
    if (await dlg.isVisible().catch(() => false)) {
      modalReducedMotion = await dlg.locator('.admin-modal-content').evaluate(el => getComputedStyle(el).animationName);
      await aPage.keyboard.press('Escape');
      await dlg.waitFor({ state: 'hidden' });
    }
  }
  report.actions.push(`Admin 320px bulk bar check: ${JSON.stringify(bulkCheck)}, reduced-motion modal animationName: ${modalReducedMotion}`);
  if (bulkCheck && bulkCheck.docOverflow > 1) {
    report.findings.push({ type: 'admin-bulk-overflow', width: 320, detail: bulkCheck });
  }
  if (modalReducedMotion && modalReducedMotion !== 'none') {
    report.findings.push({ type: 'a11y-reduced-motion-modal', detail: `Expected animationName "none" under prefers-reduced-motion: reduce, got "${modalReducedMotion}"` });
  }
  await adminContext.close();

  await saveReport();
  console.log(JSON.stringify({
    engine: engineName,
    checks: report.checks.length,
    findings: report.findings.length,
    errors: report.errors.length,
    actions: report.actions.length,
  }, null, 2));
  if (process.env.PHASE5_ASSERT === '1') {
    assert.equal(report.errors.length, 0, `JS errors: ${JSON.stringify(report.errors)}`);
    assert.equal(report.findings.length, 0, `Phase 5 findings: ${JSON.stringify(report.findings)}`);
  }
} finally {
  await browser.close();
}
