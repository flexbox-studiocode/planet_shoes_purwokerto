import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';

const { chromium, firefox, webkit } = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');

const base = process.env.SWEEP_QA_URL || process.env.STOREFRONT_QA_URL;
const output = process.env.SWEEP_QA_OUTPUT || process.env.STOREFRONT_QA_OUTPUT;
const productSlug = process.env.SWEEP_QA_PRODUCT || process.env.STOREFRONT_QA_PRODUCT || 'contoh-sepatu-running-lite';
const customerEmail = process.env.SWEEP_CUSTOMER_EMAIL || process.env.STOREFRONT_QA_EMAIL || 'qa-section06-chromium@qa.test';
const customerPassword = process.env.SWEEP_CUSTOMER_PASSWORD || process.env.STOREFRONT_QA_PASSWORD || 'qa-password';
const adminEmail = process.env.ADMIN_QA_EMAIL || 'admin@planet-shoes.test';
const adminPassword = process.env.ADMIN_QA_PASSWORD || 'password';
const engineName = process.env.ENGINE || process.env.STOREFRONT_QA_ENGINE || 'chromium';

assert(base && output, 'Set SWEEP_QA_URL and SWEEP_QA_OUTPUT.');
assert(['127.0.0.1', 'localhost'].includes(new URL(base).hostname), 'Use a local isolated QA instance only.');
await mkdir(output, { recursive: true });

const fixtureToken = state => process.env['SWEEP_ORDER_' + state.toUpperCase()] || createHash('sha256').update('section-one-qa-' + state).digest('hex');
const adminOrderToken = 'b'.repeat(64);
const executablePath = process.env[engineName.toUpperCase() + '_EXE'];
const browser = await { chromium, firefox, webkit }[engineName].launch({
  headless: true,
  ...(executablePath ? { executablePath } : {}),
});

const report = {
  engine: engineName,
  startedAt: new Date().toISOString(),
  checks: [],
  findings: [],
  consoleErrors: [],
  pageErrors: [],
  routeAudits: [],
  deadLinks: [],
  hitboxIssues: [],
  overflowIssues: [],
};

function record(group, name, passed, detail = '') {
  report.checks.push({ group, name, passed, detail });
  if (!passed) report.findings.push({ group, name, detail });
}

function attachErrorListeners(page, scope) {
  page.on('pageerror', err => {
    report.pageErrors.push({ scope, url: page.url(), message: err.message });
  });
  page.on('console', msg => {
    if (msg.type() !== 'error') return;
    const text = msg.text();
    const loc = msg.location()?.url || '';
    // Ignore expected aborted requests during rapid navigation or external blocked hosts if any.
    if (/Failed to load resource:.*(404|net::ERR_ABORTED)/i.test(text) && loc.includes('favicon')) return;
    if (/fonts\.googleapis|fonts\.gstatic|instagram|cdninstagram/i.test(loc)) return;
    // Ignore intentional 403/422 validation tests only if flagged; otherwise record.
    if (page._ignoreConsoleError) return;
    report.consoleErrors.push({ scope, url: page.url(), text, loc });
  });
}

async function selectDefaultBranch(page, waitBriefly = false) {
  const branch = page.locator('#branch-dialog[open]');
  if (waitBriefly) {
    await branch.waitFor({ state: 'visible', timeout: 1200 }).catch(() => {});
  }
  if (await branch.isVisible().catch(() => false)) {
    const choice = branch.locator('[data-branch-select="purwokerto"]').first();
    if (await choice.isVisible().catch(() => false)) {
      await choice.click();
      await branch.waitFor({ state: 'hidden' });
    }
  }
}

async function go(page, route, expectedStatus = 200) {
  const response = await page.goto(base + route, { waitUntil: 'domcontentloaded' });
  if (response && expectedStatus !== null) {
    record('navigation', `${route} status`, response.status() === expectedStatus, `expected ${expectedStatus}, got ${response.status()}`);
  }
  await page.waitForLoadState('load', { timeout: 10000 }).catch(() => {});
  await selectDefaultBranch(page, !page._branchSelectedOnce && !route.startsWith('/admin'));
  page._branchSelectedOnce = true;
  await page.waitForLoadState('networkidle', { timeout: 5000 }).catch(() => {});
  await page.evaluate(() => document.fonts?.ready).catch(() => {});
  await page.evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))));
}

async function auditHitboxesAndLinks(page, route, scope) {
  const res = await page.evaluate(({ route, scope }) => {
    const issues = [];
    const deadLinks = [];

    const anchors = [...document.querySelectorAll('a[href]')];
    for (const a of anchors) {
      const raw = (a.getAttribute('href') || '').trim();
      if (raw === '' || raw === '#' || /^javascript:/i.test(raw)) {
        deadLinks.push({ scope, route, text: (a.textContent || '').trim().slice(0, 40), href: raw });
      }
    }

    const candidates = [...document.querySelectorAll('button, a[href], summary, input:not([type="hidden"]), select')];
    for (const el of candidates) {
      if (el.disabled || el.getAttribute('aria-disabled') === 'true') continue;
      if (el.closest('.sr-only, .skip, .admin-skip, [hidden], dialog:not([open])')) continue;
      // Skip elements inside closed <details> except the <summary> itself.
      let parentDetails = el.parentElement?.closest('details');
      let hiddenByDetails = false;
      while (parentDetails) {
        if (!parentDetails.open) {
          const ownSummary = parentDetails.querySelector(':scope > summary');
          if (ownSummary !== el && !ownSummary?.contains(el)) {
            hiddenByDetails = true;
            break;
          }
        }
        parentDetails = parentDetails.parentElement?.closest('details');
      }
      if (hiddenByDetails) continue;
      if (el.closest('[inert]')) continue;
      const cs = getComputedStyle(el);
      if (cs.display === 'none' || cs.visibility === 'hidden' || parseFloat(cs.opacity) < 0.05 || cs.pointerEvents === 'none') continue;
      // Skip clipped sr-only controls.
      if (cs.clipPath === 'inset(50%)' || (cs.overflow === 'hidden' && el.getBoundingClientRect().width <= 2)) continue;
      // Skip off-screen carousel slides or horizontal overflow scroller items far outside viewport.
      const rect0 = el.getBoundingClientRect();
      if (rect0.width === 0 || rect0.height === 0) continue;
      if (el.closest('.brand-list, .category-grid, .admin-table-scroll')) continue;
      if (rect0.right <= 2 || rect0.left >= window.innerWidth - 2) continue;

      el.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'instant' });
      const rect = el.getBoundingClientRect();
      if (rect.width < 4 || rect.height < 4) continue;
      const cx = Math.min(window.innerWidth - 2, Math.max(1, rect.left + rect.width / 2));
      const cy = Math.min(window.innerHeight - 2, Math.max(1, rect.top + rect.height / 2));
      if (cy < 0 || cy > window.innerHeight) continue;
      const hit = document.elementFromPoint(cx, cy);
      if (!hit) continue;
      const ok = el === hit
        || el.contains(hit)
        || hit.contains(el)
        || (el.tagName === 'INPUT' && el.closest('label')?.contains(hit))
        || (el.id && hit.closest(`label[for="${CSS.escape(el.id)}"]`))
        // A scrollable table/main edge or custom checkbox wrapper can hit sibling visual wrapper inside same label.
        || (hit.tagName === 'INPUT' && el.tagName === 'INPUT' && el.closest('label') === hit.closest('label'));
      if (!ok) {
        issues.push({
          scope,
          route,
          width: window.innerWidth,
          tag: el.tagName.toLowerCase(),
          text: (el.textContent || el.getAttribute('aria-label') || el.getAttribute('name') || '').trim().slice(0, 40),
          className: (el.className || '').toString().slice(0, 40),
          rect: { x: Math.round(rect.x), y: Math.round(rect.y), w: Math.round(rect.width), h: Math.round(rect.height) },
          hitTag: hit.tagName.toLowerCase(),
          hitClass: (hit.className || '').toString().slice(0, 50),
          hitText: (hit.textContent || '').trim().slice(0, 40),
        });
      }
    }
    const overflowPx = Math.max(0, document.documentElement.scrollWidth - window.innerWidth);
    window.scrollTo({ top: 0, behavior: 'instant' });
    return { scanned: candidates.length, issues, deadLinks, overflowPx };
  }, { route, scope });

  report.routeAudits.push({ scope, route, scanned: res.scanned, deadLinks: res.deadLinks.length, hitboxIssues: res.issues.length, overflowPx: res.overflowPx });
  report.deadLinks.push(...res.deadLinks);
  report.hitboxIssues.push(...res.issues);
  if (res.overflowPx > 0) {
    report.overflowIssues.push({ scope, route, overflowPx: res.overflowPx });
  }
  record(scope, `${route} dead links`, res.deadLinks.length === 0, res.deadLinks.map(d => `${d.text}(${d.href})`).join(', '));
  record(scope, `${route} hitbox occlusion`, res.issues.length === 0, res.issues.slice(0, 5).map(i => `${i.tag}[${i.text}] blocked by ${i.hitTag}.${i.hitClass}`).join(' | '));
  record(scope, `${route} zero horizontal overflow`, res.overflowPx === 0, `overflowPx=${res.overflowPx}`);
}

async function checkScrollReveal(page, route) {
  await go(page, route);
  const initialHeader = await page.locator('.site-header').evaluate(el => el.classList.contains('is-scrolled')).catch(() => null);
  const maxScroll = await page.evaluate(() => Math.max(0, document.documentElement.scrollHeight - window.innerHeight));
  const step = Math.max(300, Math.round((await page.viewportSize()).height * 0.7));
  for (let y = 0; y <= maxScroll; y += step) {
    await page.evaluate(pos => window.scrollTo({ top: pos, behavior: 'instant' }), y);
    await page.waitForTimeout(80);
  }
  await page.evaluate(pos => window.scrollTo({ top: pos, behavior: 'instant' }), maxScroll);
  const scrolledHeader = await page.locator('.site-header').evaluate(el => el.classList.contains('is-scrolled')).catch(() => null);
  await page.waitForTimeout(550);

  const stuck = await page.evaluate(() => {
    const els = [...document.querySelectorAll('.section-title,.product-card,.category-grid>a,.community-copy,.run-club,.about>div,.branch-card')];
    const problems = [];
    for (const el of els) {
      if (el.closest('[hidden]')) continue;
      const r = el.getBoundingClientRect();
      if (r.width === 0 || r.height === 0) continue;
      const cs = getComputedStyle(el);
      if (cs.display === 'none' || cs.visibility === 'hidden') continue;
      const op = parseFloat(cs.opacity);
      if (op < 0.99) {
        problems.push({ tag: el.tagName, cls: el.className, opacity: op, transform: cs.transform });
      }
      if (cs.transform && cs.transform !== 'none' && !cs.transform.includes('1, 0, 0, 1, 0, 0')) {
        problems.push({ tag: el.tagName, cls: el.className, opacity: op, transform: cs.transform });
      }
    }
    return { total: els.length, problems };
  });

  await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
  await page.waitForTimeout(150);
  const topHeader = await page.locator('.site-header').evaluate(el => el.classList.contains('is-scrolled')).catch(() => null);

  if (maxScroll > 20 && initialHeader !== null) {
    record('animation', `${route} header .is-scrolled toggles`, initialHeader === false && scrolledHeader === true && topHeader === false,
      `initial=${initialHeader} scrolled=${scrolledHeader} top=${topHeader} maxScroll=${maxScroll}`);
  }
  record('animation', `${route} scroll-reveal settles cleanly`, stuck.problems.length === 0,
    `checked=${stuck.total}, stuck=${JSON.stringify(stuck.problems.slice(0, 5))}`);
  await page.waitForLoadState('networkidle', { timeout: 5000 }).catch(() => {});
}

async function checkHeroCarousel(page, viewportLabel) {
  await go(page, '/');
  const carousel = page.locator('[data-hero-carousel]');
  if (!(await carousel.isVisible().catch(() => false))) {
    record('animation', `hero carousel ${viewportLabel}`, false, 'carousel not visible');
    return;
  }
  const readSlides = async () => page.evaluate(() => {
    const slides = [...document.querySelectorAll('[data-hero-slide]')];
    const visible = slides.filter(s => !s.hidden).length;
    const leaving = slides.filter(s => s.classList.contains('is-leaving')).length;
    const activeIndex = slides.findIndex(s => !s.hidden && !s.inert);
    const status = document.querySelector('[data-hero-status]')?.textContent?.trim() || '';
    const activeAnims = slides.reduce((sum, s) => sum + (s.getAnimations ? s.getAnimations().length : 0), 0);
    return { count: slides.length, visible, leaving, activeIndex, status, activeAnims };
  });

  const before = await readSlides();
  await carousel.locator('[data-hero-next]').click();
  await page.waitForTimeout(550);
  const afterNext = await readSlides();
  record('animation', `hero next (${viewportLabel})`,
    afterNext.visible === 1 && afterNext.leaving === 0 && afterNext.status !== before.status && afterNext.activeAnims === 0,
    `before=${JSON.stringify(before)} after=${JSON.stringify(afterNext)}`);

  await carousel.locator('[data-hero-prev]').click();
  await page.waitForTimeout(550);
  const afterPrev = await readSlides();
  record('animation', `hero prev (${viewportLabel})`,
    afterPrev.visible === 1 && afterPrev.leaving === 0 && afterPrev.activeIndex === before.activeIndex && afterPrev.activeAnims === 0,
    `afterPrev=${JSON.stringify(afterPrev)}`);

  // Rapid double-click must never leave 2 slides visible or stuck leaving.
  await carousel.locator('[data-hero-next]').click();
  await page.waitForTimeout(60);
  await carousel.locator('[data-hero-next]').click();
  await page.waitForTimeout(600);
  const afterRapid = await readSlides();
  record('animation', `hero rapid double-click (${viewportLabel})`,
    afterRapid.visible === 1 && afterRapid.leaving === 0 && afterRapid.activeAnims === 0,
    `afterRapid=${JSON.stringify(afterRapid)}`);

  // Keyboard ArrowRight / ArrowLeft.
  await carousel.locator('[data-hero-next]').focus();
  await page.keyboard.press('ArrowRight');
  await page.waitForTimeout(550);
  const afterArrowRight = await readSlides();
  await page.keyboard.press('ArrowLeft');
  await page.waitForTimeout(550);
  const afterArrowLeft = await readSlides();
  record('interaction', `hero keyboard arrows (${viewportLabel})`,
    afterArrowRight.visible === 1 && afterArrowLeft.visible === 1 && afterArrowLeft.activeIndex === afterRapid.activeIndex,
    `right=${afterArrowRight.activeIndex} left=${afterArrowLeft.activeIndex} rapid=${afterRapid.activeIndex}`);
}

try {
  // =========================================================================
  // 1. STOREFRONT NORMAL MOTION (DESKTOP 1280px)
  // =========================================================================
  const sfCtx = await browser.newContext({ viewport: { width: 1280, height: 800 }, reducedMotion: 'no-preference' });
  const page = await sfCtx.newPage();
  attachErrorListeners(page, 'storefront-desktop');

  // Cookie consent banner & preference dialog check (desktop 1280px) before general sweeps
  await go(page, '/');
  const cookieBannerDesk = page.locator('#cookie-banner');
  const bannerVisibleDesk = await cookieBannerDesk.isVisible().catch(() => false);
  let cookieDeskOk = false;
  let cookieDeskDetail = '';
  if (bannerVisibleDesk) {
    const rejectBtn = cookieBannerDesk.locator('[data-cookie-choice="reject"]');
    await rejectBtn.click();
    await cookieBannerDesk.waitFor({ state: 'hidden' });
    await page.reload({ waitUntil: 'domcontentloaded' });
    await page.waitForLoadState('load', { timeout: 10000 }).catch(() => {});
    const stayedHidden = await cookieBannerDesk.isHidden().catch(() => false);
    await page.locator('.footer-policies [data-cookie-settings]').click();
    const dlg = page.locator('#cookie-dialog[open]');
    await dlg.waitFor({ state: 'visible' });
    await dlg.locator('#cookie-analytics').check();
    await dlg.locator('[data-cookie-choice="custom"]').click();
    await dlg.waitFor({ state: 'hidden' });
    await page.locator('.footer-policies [data-cookie-settings]').click();
    await dlg.waitFor({ state: 'visible' });
    await page.keyboard.press('Escape');
    await dlg.waitFor({ state: 'hidden' });
    cookieDeskOk = stayedHidden;
    cookieDeskDetail = `bannerVisible=${bannerVisibleDesk} stayedHidden=${stayedHidden}`;
  }
  record('interaction', 'desktop cookie consent banner & dialog', cookieDeskOk, cookieDeskDetail || `bannerVisible=${bannerVisibleDesk}`);

  // Scroll-reveal checks across key public pages
  for (const route of ['/', '/katalog', '/brand', '/cabang', '/tentang']) {
    await checkScrollReveal(page, route);
  }

  // Hero carousel normal motion desktop
  await checkHeroCarousel(page, 'desktop-1280');

  // Pointer-events protection on closed dialogs & toast
  const overlaySafety = await page.evaluate(() => {
    const closedDialogs = [...document.querySelectorAll('dialog:not([open])')];
    const badDialogs = closedDialogs.filter(d => getComputedStyle(d).pointerEvents !== 'none').map(d => d.id);
    const toast = document.querySelector('.toast');
    const toastPE = toast ? getComputedStyle(toast).pointerEvents : 'missing';
    return { badDialogs, toastPE };
  });
  record('animation', 'closed dialogs & toast pointer-events: none',
    overlaySafety.badDialogs.length === 0 && (overlaySafety.toastPE === 'none' || overlaySafety.toastPE === 'missing'),
    JSON.stringify(overlaySafety));

  // Header mega menus, mutual exclusion, brand search, branch dropdown, search overlay, language toggle
  await go(page, '/');
  const catBtn = page.locator('[data-nav-toggle][aria-controls="nav-categories"]');
  const brandBtn = page.locator('[data-nav-toggle][aria-controls="nav-brands"]');
  const branchNavBtn = page.locator('[data-nav-toggle][aria-controls="nav-branches"]');
  await catBtn.click();
  const catOpen = await page.locator('#nav-categories').isVisible();
  await brandBtn.click();
  const mutualExclCatClosed = await page.locator('#nav-categories').isHidden();
  const brandOpen = await page.locator('#nav-brands').isVisible();
  await page.locator('#brand-menu-query').fill('Nike');
  await page.waitForTimeout(100);
  const nikeBtn = page.locator('#brand-menu-list button[data-brand]').first();
  if (await nikeBtn.isVisible().catch(() => false)) {
    await nikeBtn.click();
  }
  const brandAllHref = await page.locator('.nav-brand-link').getAttribute('href').catch(() => '');
  await page.keyboard.press('Escape');
  const brandClosedEsc = await page.locator('#nav-brands').isHidden();
  record('interaction', 'header mega-menus & mutual exclusion',
    catOpen && mutualExclCatClosed && brandOpen && brandClosedEsc && brandAllHref === '/brand',
    `catOpen=${catOpen} catClosed=${mutualExclCatClosed} brandOpen=${brandOpen} brandEsc=${brandClosedEsc} brandAllHref=${brandAllHref}`);

  // Branch dropdown
  if (await branchNavBtn.isVisible().catch(() => false)) {
    await branchNavBtn.click();
    const branchPanelOpen = await page.locator('#nav-branches').isVisible();
    await page.keyboard.press('Escape');
    const branchPanelClosed = await page.locator('#nav-branches').isHidden();
    record('interaction', 'branch header dropdown toggle & Escape', branchPanelOpen && branchPanelClosed,
      `open=${branchPanelOpen} closed=${branchPanelClosed}`);
  }

  // Search overlay
  await page.locator('#open-search').click();
  const searchOpen = await page.locator('#header-search').isVisible();
  await page.locator('#query').fill('Sepatu');
  await page.keyboard.press('Escape');
  await page.locator('#header-search').waitFor({ state: 'hidden' });
  record('interaction', 'search overlay open/type/Escape', searchOpen, `searchOpen=${searchOpen}`);

  // Language switcher ID <-> EN
  const langBtn = page.locator('#language-toggle');
  if (await langBtn.isVisible().catch(() => false)) {
    const beforeLang = (await page.locator('#language-code').textContent()).trim();
    await langBtn.click();
    await page.waitForFunction(code => document.querySelector('#language-code').textContent.trim() !== code, beforeLang);
    const afterLang = (await page.locator('#language-code').textContent()).trim();
    await langBtn.click();
    await page.waitForFunction(code => document.querySelector('#language-code').textContent.trim() === code, beforeLang);
    const backLang = (await page.locator('#language-code').textContent()).trim();
    record('interaction', 'desktop language toggle ID<->EN', beforeLang !== afterLang && backLang === beforeLang, `flow=${beforeLang}->${afterLang}->${backLang}`);
  }

  // Homepage category filter pills
  await go(page, '/');
  const filterBtns = page.locator('[data-page="home"] .filters button');
  const filterCount = await filterBtns.count();
  let filterSwitched = false;
  if (filterCount > 1) {
    await filterBtns.nth(1).click();
    await page.waitForTimeout(250);
    const pressed = await filterBtns.nth(1).getAttribute('aria-pressed');
    const active = await filterBtns.nth(1).evaluate(el => el.classList.contains('is-active') || el.classList.contains('active'));
    filterSwitched = pressed === 'true' || active;
    await filterBtns.nth(0).click();
    await page.waitForTimeout(150);
  }
  record('interaction', 'homepage category filter pills', filterCount > 1 && filterSwitched, `count=${filterCount} switched=${filterSwitched}`);

  // Category & brand scrollbars (PR #40)
  await go(page, '/');
  const catRail = page.locator('#category-grid');
  const catBar = page.locator('#category-scrollbar');
  let catScrollOk = false;
  if (await catBar.isVisible().catch(() => false)) {
    await catBar.scrollIntoViewIfNeeded();
    const bounds = await catBar.boundingBox();
    if (bounds) {
      await catBar.click({ position: { x: bounds.width - 4, y: bounds.height / 2 } });
      await page.waitForFunction(() => document.querySelector('#category-grid').scrollLeft > 0, null, { timeout: 3000 }).catch(() => {});
      const afterClick = await catRail.evaluate(el => el.scrollLeft);
      await catBar.press('Home');
      await page.waitForFunction(() => document.querySelector('#category-grid').scrollLeft < 2, null, { timeout: 3000 }).catch(() => {});
      const afterHome = await catRail.evaluate(el => el.scrollLeft);
      catScrollOk = afterClick > 0 && afterHome < 2;
      await catBar.evaluate(el => el.blur());
    }
  }
  record('interaction', 'desktop category rail scrollbar click & Home', catScrollOk, `visible=${await catBar.isVisible().catch(() => false)}`);

  // Product quick-view photo dialog (PR #40)
  const quickViewBtn = page.locator('#product-grid .product-open').first();
  if (await quickViewBtn.isVisible().catch(() => false)) {
    await quickViewBtn.scrollIntoViewIfNeeded();
    await quickViewBtn.click();
    const photoDlg = page.locator('#photo-dialog[open]');
    const photoOpen = await photoDlg.isVisible().catch(() => false);
    await page.keyboard.press('Escape');
    await photoDlg.waitFor({ state: 'hidden' }).catch(() => {});
    const photoClosed = (await page.locator('#photo-dialog[open]').count()) === 0;
    record('interaction', 'homepage quick-view photo dialog open & Escape', photoOpen && photoClosed, `open=${photoOpen} closed=${photoClosed}`);
  }

  // Hitbox sweep on homepage
  await auditHitboxesAndLinks(page, '/', 'storefront-desktop');

  // Catalog desktop interactions & hitbox
  await go(page, '/katalog');
  const sortSelect = page.locator('#catalog-sort, select[name="sort"]').first();
  if (await sortSelect.isVisible().catch(() => false)) {
    await sortSelect.selectOption({ index: 1 });
    await page.waitForTimeout(300);
    const sortVal = await sortSelect.inputValue();
    record('interaction', 'catalog sort select', Boolean(sortVal), `val=${sortVal}`);
  }
  const resetBtn = page.locator('#reset-filters, [data-reset-filters]').first();
  if (await resetBtn.isVisible().catch(() => false)) {
    await resetBtn.click();
    await page.waitForTimeout(250);
    record('interaction', 'catalog reset filters', true);
  }
  await auditHitboxesAndLinks(page, '/katalog', 'storefront-desktop');

  // Brand page
  await go(page, '/brand?brand=Nike');
  await auditHitboxesAndLinks(page, '/brand?brand=Nike', 'storefront-desktop');

  // Product detail interactions + add to cart + cart badge animation
  await go(page, `/produk/${productSlug}`);
  const sizeLabels = page.locator('#detail-form .size-buttons label:not(.is-unavailable)');
  const sizeCount = await sizeLabels.count();
  if (sizeCount > 0) {
    await sizeLabels.first().click();
  }
  const checkedSize = await page.locator('#detail-form input[name="size"]:checked').inputValue().catch(() => '');
  const qtyPlus = page.locator('#detail-form [data-quantity-step="1"]');
  const qtyMinus = page.locator('#detail-form [data-quantity-step="-1"]');
  const qtyInput = page.locator('#detail-quantity');
  const initialQty = await qtyInput.inputValue().catch(() => '1');
  if (await qtyPlus.isEnabled().catch(() => false)) {
    await qtyPlus.click();
  }
  const afterPlusQty = await qtyInput.inputValue().catch(() => '1');
  if (await qtyMinus.isEnabled().catch(() => false)) {
    await qtyMinus.click();
  }
  const afterMinusQty = await qtyInput.inputValue().catch(() => '1');
  record('interaction', 'product detail size & qty +/-',
    sizeCount > 0 && Boolean(checkedSize) && Number(afterPlusQty) === Number(initialQty) + 1 && afterMinusQty === initialQty,
    `sizes=${sizeCount} checked=${checkedSize} qty=${initialQty}->${afterPlusQty}->${afterMinusQty}`);

  // 3 info tabs
  const tabs = page.locator('[role="tab"]');
  const tabCount = await tabs.count();
  let tabOk = tabCount === 0;
  if (tabCount >= 2) {
    tabOk = true;
    for (let i = 0; i < tabCount; i++) {
      await tabs.nth(i).click();
      const sel = await tabs.nth(i).getAttribute('aria-selected');
      if (sel !== 'true') tabOk = false;
    }
  }
  record('interaction', 'product detail info tabs', tabOk, `tabCount=${tabCount}`);

  // Size guide dialog open & Escape
  const guideBtn = page.locator('[data-size-guide]').first();
  if (await guideBtn.isVisible().catch(() => false)) {
    await guideBtn.click();
    const dlgOpen = await page.locator('#size-guide-dialog[open], dialog[open]').first().isVisible();
    await page.keyboard.press('Escape');
    await page.waitForTimeout(150);
    const dlgClosed = (await page.locator('dialog[open]').count()) === 0;
    record('interaction', 'size guide dialog open & Escape', dlgOpen && dlgClosed, `open=${dlgOpen} closed=${dlgClosed}`);
  }

  await auditHitboxesAndLinks(page, `/produk/${productSlug}`, 'storefront-desktop');

  // Add to cart -> waits for POST /keranjang/items & checks #cart-count badge settles
  const addBtn = page.locator('[data-action="add-to-cart"]');
  await addBtn.click();
  await page.waitForURL(url => url.pathname === '/keranjang', { timeout: 15000 }).catch(() => {});
  await page.waitForLoadState('load', { timeout: 10000 }).catch(() => {});
  await page.waitForLoadState('networkidle', { timeout: 5000 }).catch(() => {});
  await page.waitForTimeout(450);
  const badgeState = await page.evaluate(() => {
    const el = document.getElementById('cart-count');
    if (!el) return null;
    const cs = getComputedStyle(el);
    return { text: el.textContent.trim(), transform: cs.transform, anims: el.getAnimations ? el.getAnimations().length : 0 };
  });
  record('animation', 'add-to-cart badge updates & settles',
    Boolean(badgeState) && Number(badgeState.text) >= 1 && badgeState.anims === 0,
    JSON.stringify(badgeState));

  // SSR-hydrated Cart (/keranjang) — PR #34 regression check
  await go(page, '/keranjang');
  const cartItemsBefore = await page.locator('#page-cart-items .cart-item').count();
  const cartCountBefore = await page.locator('#cart-page-count').textContent().catch(() => '');
  await auditHitboxesAndLinks(page, '/keranjang', 'storefront-desktop');

  // Click + on cart item
  const cartPlus = page.locator('#page-cart-items [data-change="1"]').first();
  if (await cartPlus.isEnabled().catch(() => false)) {
    await Promise.all([
      page.waitForResponse(r => r.url().includes('/keranjang/items/') && r.request().method() === 'POST', { timeout: 15000 }).catch(() => {}),
      cartPlus.click(),
    ]);
    await page.waitForLoadState('load', { timeout: 10000 }).catch(() => {});
    await page.waitForFunction(prev => {
      const el = document.getElementById('cart-page-count');
      return el && el.textContent !== prev;
    }, cartCountBefore, { timeout: 8000 }).catch(() => {});
    await page.waitForLoadState('networkidle', { timeout: 5000 }).catch(() => {});
    await page.waitForTimeout(200);
  }
  const cartCountAfterPlus = await page.locator('#cart-page-count').textContent().catch(() => '');
  record('interaction', 'SSR cart + button persists', cartItemsBefore >= 1 && cartCountAfterPlus !== cartCountBefore,
    `before="${cartCountBefore}" after="${cartCountAfterPlus}"`);

  // Click size guide button on cart page
  const cartGuide = page.locator('#cart-page [data-size-guide]').first();
  if (await cartGuide.isVisible().catch(() => false)) {
    await cartGuide.click();
    const gOpen = await page.locator('dialog[open]').count();
    await page.keyboard.press('Escape');
    await page.waitForTimeout(100);
    const gClosed = await page.locator('dialog[open]').count();
    record('interaction', 'SSR cart size guide button', gOpen >= 1 && gClosed === 0, `open=${gOpen} closed=${gClosed}`);
  }

  // Click - back down
  const cartMinus = page.locator('#page-cart-items [data-change="-1"]').first();
  if (await cartMinus.isEnabled().catch(() => false)) {
    await Promise.all([
      page.waitForResponse(r => r.url().includes('/keranjang/items/') && r.request().method() === 'POST', { timeout: 15000 }).catch(() => {}),
      cartMinus.click(),
    ]);
    await page.waitForLoadState('load', { timeout: 10000 }).catch(() => {});
    await page.waitForFunction(prev => {
      const el = document.getElementById('cart-page-count');
      return el && el.textContent !== prev;
    }, cartCountAfterPlus, { timeout: 8000 }).catch(() => {});
    await page.waitForLoadState('networkidle', { timeout: 5000 }).catch(() => {});
    await page.waitForTimeout(200);
  }

  // Visit Checkout with item in cart & verify voucher preview, policy checkbox & hitbox (do NOT submit real order)
  await go(page, '/checkout');
  const promoInput = page.locator('#promotion-code');
  const promoBtn = page.locator('#apply-promotion');
  if (await promoInput.isVisible().catch(() => false) && await promoBtn.isVisible().catch(() => false)) {
    await promoInput.fill('CONTOH10');
    await promoBtn.click();
    await page.waitForFunction(() => (document.querySelector('#promotion-message')?.textContent || '').includes('diterapkan'), null, { timeout: 5000 }).catch(() => {});
    const appliedText = (await page.locator('#checkout-voucher-total').textContent().catch(() => '')).trim();
    await promoInput.fill('INVALID');
    const resetText = (await page.locator('#checkout-voucher-total').textContent().catch(() => '')).trim();
    page._ignoreConsoleError = true;
    await promoBtn.click();
    await page.waitForFunction(() => (document.querySelector('#promotion-message')?.textContent || '').includes('tidak ditemukan'), null, { timeout: 5000 }).catch(() => {});
    page._ignoreConsoleError = false;
    record('interaction', 'checkout voucher preview & invalidation', appliedText !== '−Rp 0' && resetText === '−Rp 0', `applied="${appliedText}" reset="${resetText}"`);
  }
  const checkoutTerms = page.locator('#checkout-form input[name="terms"]');
  if (await checkoutTerms.isVisible().catch(() => false)) {
    await checkoutTerms.check();
    const checked = await checkoutTerms.isChecked();
    await checkoutTerms.uncheck();
    record('interaction', 'checkout policy acceptance checkbox toggleable', checked && !(await checkoutTerms.isChecked()), `checked=${checked}`);
  }
  await auditHitboxesAndLinks(page, '/checkout', 'storefront-desktop');

  // Now remove cart item to verify Hapus button + empty state CTA
  await go(page, '/keranjang');
  const removeBtn = page.locator('#page-cart-items [data-remove]').first();
  if (await removeBtn.isVisible().catch(() => false)) {
    await Promise.all([
      page.waitForResponse(r => r.url().includes('/keranjang/items/') && r.request().method() === 'POST', { timeout: 15000 }).catch(() => {}),
      removeBtn.click(),
    ]);
    await page.waitForLoadState('load', { timeout: 10000 }).catch(() => {});
    await page.locator('.cart-empty-cta').waitFor({ state: 'visible', timeout: 8000 }).catch(() => {});
    await page.waitForLoadState('networkidle', { timeout: 5000 }).catch(() => {});
    await page.waitForTimeout(200);
  }
  const emptyCtaVisible = await page.locator('.cart-empty-cta').isVisible().catch(() => false);
  record('interaction', 'SSR cart remove shows empty CTA', emptyCtaVisible, `emptyCtaVisible=${emptyCtaVisible}`);

  // Seeded order tracking page & Salin resi
  await go(page, `/pesanan/${fixtureToken('paid')}?lacak=1`);
  const copyBtn = page.locator('[data-copy-target]').first();
  if (await copyBtn.isVisible().catch(() => false)) {
    await copyBtn.click();
    await page.waitForTimeout(150);
    record('interaction', 'order tracking copy button clicked', true);
  }
  await auditHitboxesAndLinks(page, '/pesanan/{paid}?lacak=1', 'storefront-desktop');

  // Static, service & additional storefront pages (audit /checkout/masuk after /masuk login so url.intended doesn't hijack customer login redirect)
  for (const r of ['/kategori', '/cabang', '/tentang', '/kontak', '/pengaduan', '/kegiatan', '/kegiatan/sunday-5k-run', '/kegiatan/qa-audit-event', '/panduan-ukuran', '/akun/lupa-kata-sandi']) {
    await go(page, r);
    await auditHitboxesAndLinks(page, r, 'storefront-desktop');
  }

  // Order status variants (pending & detail)
  await go(page, `/pesanan/${fixtureToken('pending')}`);
  await auditHitboxesAndLinks(page, '/pesanan/{pending}', 'storefront-desktop');
  await go(page, `/pesanan/${fixtureToken('paid')}?detail=1`);
  await auditHitboxesAndLinks(page, '/pesanan/{paid}?detail=1', 'storefront-desktop');

  // All 6 public policy pages (PR #41)
  for (const r of ['/kebijakan-privasi', '/syarat-dan-ketentuan', '/kebijakan-retur', '/kebijakan-pengiriman', '/kebijakan-cookie', '/kebijakan-garansi']) {
    await go(page, r);
    const activeCount = await page.locator('.policy-navigation [aria-current="page"]').count();
    const footerPolicyLinks = await page.locator('.footer-policies a').count();
    record('interaction', `${r} active nav & 6 footer policy links`, activeCount === 1 && footerPolicyLinks === 6, `active=${activeCount} footerLinks=${footerPolicyLinks}`);
    await auditHitboxesAndLinks(page, r, 'storefront-desktop');
  }

  // Auth password toggle on /masuk & /daftar
  await go(page, '/masuk');
  const pwInput = page.locator('#account-password');
  const pwToggle = page.locator('[data-password-toggle]').first();
  await pwToggle.click();
  const typeText = await pwInput.getAttribute('type');
  const pressedTrue = await pwToggle.getAttribute('aria-pressed');
  await pwToggle.click();
  const typePass = await pwInput.getAttribute('type');
  record('interaction', 'login password toggle flips type & aria-pressed',
    typeText === 'text' && pressedTrue === 'true' && typePass === 'password',
    `type=${typeText}->${typePass} pressed=${pressedTrue}`);
  await auditHitboxesAndLinks(page, '/masuk', 'storefront-desktop');

  await go(page, '/daftar');
  const regToggles = page.locator('[data-password-toggle]');
  const regToggleCount = await regToggles.count();
  if (regToggleCount > 0) {
    await regToggles.first().click();
    await regToggles.first().click();
  }
  record('interaction', 'register password toggles present', regToggleCount >= 2, `count=${regToggleCount}`);

  // Customer login & account hub (desktop) — check lazy #alamat init (PR #34 regression)
  await go(page, '/masuk');
  // Earlier guest redirects set url.intended. Start login with a fresh customer context.
  const profileContext = await browser.newContext({ viewport: { width: 1280, height: 800 } });
  const profile = await profileContext.newPage();
  attachErrorListeners(profile, 'customer-profile');
  await go(profile, '/masuk');
  await profile.locator('#account-email').fill(customerEmail);
  await profile.locator('#account-password').fill(customerPassword);
  await profile.getByRole('button', { name: 'Masuk', exact: true }).click();
  await profile.waitForURL(url => url.pathname.startsWith('/akun'), { timeout: 10000 });
  await profile.waitForLoadState('networkidle').catch(() => {});

  const accountKeys = ['profil', 'pesanan', 'alamat', 'member', 'hadiah', 'pengaduan', 'pengaturan', 'keluar'];
  let allAccountTabsOk = true;
  for (const key of accountKeys) {
    const btn = profile.locator(`.account-hub-nav [data-account-nav="${key}"]`);
    if (await btn.isVisible().catch(() => false)) {
      await btn.click();
      await profile.waitForTimeout(150);
      const visible = await profile.locator(`[data-account-panel="${key}"]`).isVisible().catch(() => false);
      if (!visible) allAccountTabsOk = false;
    }
  }
  record('interaction', 'desktop account hub 8 tabs switch', allAccountTabsOk, accountKeys.join(','));

  // Lazy address province options check
  await profile.locator('.account-hub-nav [data-account-nav="alamat"]').click();
  await profile.waitForTimeout(700);
  const provCount = await profile.locator('#address-province option, select[name="province_id"] option, select[data-region-province] option').count();
  record('interaction', 'account #alamat lazy region init', provCount >= 1, `provinceOptions=${provCount}`);
  await auditHitboxesAndLinks(profile, '/akun#alamat', 'storefront-desktop');

  // Account settings cookie preferences trigger (PR #41)
  await profile.locator('.account-hub-nav [data-account-nav="pengaturan"]').click();
  await profile.waitForTimeout(150);
  const acctCookieBtn = profile.locator('[data-account-panel="pengaturan"] [data-cookie-settings]').first();
  if (await acctCookieBtn.isVisible().catch(() => false)) {
    await acctCookieBtn.click();
    const acctCookieOpen = await profile.locator('#cookie-dialog[open]').isVisible().catch(() => false);
    await profile.keyboard.press('Escape');
    await profile.waitForTimeout(100);
    const acctCookieClosed = (await profile.locator('#cookie-dialog[open]').count()) === 0;
    record('interaction', 'account settings cookie preferences dialog', acctCookieOpen && acctCookieClosed, `open=${acctCookieOpen} closed=${acctCookieClosed}`);
  }

  await profileContext.close();
  // Audit /checkout/masuk in its own guest context so url.intended doesn't affect customer login flow above.
  const checkoutLoginCtx = await browser.newContext({ viewport: { width: 1280, height: 800 }, reducedMotion: 'no-preference' });
  const clPage = await checkoutLoginCtx.newPage();
  attachErrorListeners(clPage, 'storefront-desktop');
  await go(clPage, '/');
  const clCookie = clPage.locator('#cookie-banner [data-cookie-choice="reject"]');
  if (await clCookie.isVisible().catch(() => false)) {
    await clCookie.click();
    await clPage.locator('#cookie-banner').waitFor({ state: 'hidden' });
  }
  await go(clPage, '/checkout/masuk');
  await auditHitboxesAndLinks(clPage, '/checkout/masuk', 'storefront-desktop');
  await checkoutLoginCtx.close();

  await sfCtx.close();

  // =========================================================================
  // 2. STOREFRONT MOBILE 390px (NORMAL MOTION)
  // =========================================================================
  // Firefox exposes touch and viewport emulation but has no Playwright isMobile mode.
  const mobCtx = await browser.newContext({ viewport: { width: 390, height: 844 }, reducedMotion: 'no-preference', isMobile: engineName !== 'firefox', hasTouch: true });
  const mPage = await mobCtx.newPage();
  attachErrorListeners(mPage, 'storefront-mobile');

  // Mobile cookie consent banner check & dismissal before mobile hitbox sweeps
  await go(mPage, '/');
  const cookieBannerMob = mPage.locator('#cookie-banner');
  const mobBannerVisible = await cookieBannerMob.isVisible().catch(() => false);
  let mobCookieOk = false;
  if (mobBannerVisible) {
    await cookieBannerMob.locator('[data-cookie-choice="reject"]').click();
    await cookieBannerMob.waitFor({ state: 'hidden' });
    mobCookieOk = await cookieBannerMob.isHidden().catch(() => false);
  }
  record('interaction', 'mobile cookie consent banner visible & dismissible', mobBannerVisible && mobCookieOk, `visible=${mobBannerVisible} hidden=${mobCookieOk}`);

  await checkHeroCarousel(mPage, 'mobile-390');
  // The mobile hero opens the branch section, whose change button opens the picker.
  const heroMobCta = mPage.locator('[data-hero-branch-link]');
  if (await heroMobCta.isVisible().catch(() => false)) {
    await heroMobCta.click();
    const branchGroup = mPage.locator('#mobile-nav-dialog[open] .mobile-nav-branch-block');
    await branchGroup.waitFor({ state: 'visible' });
    await branchGroup.locator('[data-branch-open]').click();
    const picker = mPage.locator('#branch-dialog[open]');
    await picker.waitFor({ state: 'visible' });
    const branchOpenMob = await picker.locator('[data-branch-select="purwokerto"]').isVisible()
      && await picker.locator('[data-branch-select="purbalingga"]').isVisible();
    await mPage.keyboard.press('Escape');
    assert.equal(await picker.isVisible(), true, 'Branch choice is mandatory even after Escape');
    await picker.locator('[data-branch-select=purwokerto]').click();
    await picker.waitFor({ state: 'hidden' });
    assert.equal(await mPage.locator('html').getAttribute('data-preferred-branch'), 'purwokerto');
    if (await mPage.locator('#mobile-nav-dialog[open]').isVisible()) {
      await mPage.keyboard.press('Escape');
      await mPage.locator('#mobile-nav-dialog[open]').waitFor({ state: 'hidden' });
    }
    record('interaction', 'mobile hero branch CTA opens branch drawer', branchOpenMob, `branchOpen=${branchOpenMob}`);
  }
  await auditHitboxesAndLinks(mPage, '/', 'storefront-mobile');

  // Mobile navigation drawer open, submenu expand, language toggle, close
  const mobMenuBtn = mPage.locator('.navigation > summary').first();
  if (await mobMenuBtn.isVisible().catch(() => false)) {
    await mobMenuBtn.click();
    await mPage.waitForTimeout(250);
    const drawerOpen = await mPage.locator('#mobile-nav-dialog[open]').isVisible().catch(() => false);
    if (drawerOpen) {
      const category = mPage.locator('#mobile-shopping-categories details').first();
      await category.locator('summary').click();
      assert.equal(await category.evaluate(el => el.open), true);
      await mPage.locator('#mobile-nav-dialog [data-mobile-language="en"]').click();
      await mPage.waitForFunction(() => document.documentElement.lang === 'en');
      const enPressed = await mPage.locator('#mobile-nav-dialog [data-mobile-language="en"]').getAttribute('aria-pressed');
      await mPage.locator('#mobile-nav-dialog [data-mobile-language="id"]').click();
      await mPage.waitForFunction(() => document.documentElement.lang === 'id');
      await mPage.keyboard.press('Escape');
      await mPage.waitForTimeout(200);
      const drawerClosed = !(await mPage.locator('#mobile-nav-dialog[open]').isVisible().catch(() => false));
      record('interaction', 'mobile menu drawer open, submenu, ID<->EN & Escape', drawerOpen && enPressed === 'true' && drawerClosed,
        `drawerOpen=${drawerOpen} enPressed=${enPressed} closed=${drawerClosed}`);
    } else {
      record('interaction', 'mobile menu drawer open & Escape', false, 'mobile-nav-dialog did not open');
    }
  } else {
    record('interaction', 'mobile menu trigger visible', false, 'no mobile menu trigger found');
  }

  // Mobile catalog filter drawer open & close
  await go(mPage, '/katalog');
  const filterOpenBtn = mPage.locator('#open-filters, [data-filter-open], button:has-text("Filter")').first();
  if (await filterOpenBtn.isVisible().catch(() => false)) {
    await filterOpenBtn.click();
    await mPage.waitForTimeout(250);
    const sidebarOpen = await mPage.evaluate(() => {
      const sb = document.querySelector('.catalog-sidebar');
      return Boolean(sb && (sb.hasAttribute('open') || sb.classList.contains('is-open') || getComputedStyle(sb).display !== 'none'));
    });
    const filterCloseBtn = mPage.locator('.section-six-drawer-close, #close-filters, .catalog-sidebar [aria-label*="Tutup"]').first();
    if (await filterCloseBtn.isVisible().catch(() => false)) {
      await filterCloseBtn.click();
    } else {
      await mPage.keyboard.press('Escape');
    }
    await mPage.waitForTimeout(250);
    record('interaction', 'mobile catalog filter drawer open & close', sidebarOpen, `sidebarOpen=${sidebarOpen}`);
  }
  await auditHitboxesAndLinks(mPage, '/katalog', 'storefront-mobile');

  // Mobile product detail & policy page hitbox
  await go(mPage, `/produk/${productSlug}`);
  await auditHitboxesAndLinks(mPage, `/produk/${productSlug}`, 'storefront-mobile');
  await go(mPage, '/kebijakan-privasi');
  await auditHitboxesAndLinks(mPage, '/kebijakan-privasi', 'storefront-mobile');

  await mobCtx.close();

  // =========================================================================
  // 3. REDUCED MOTION STOREFRONT CHECK
  // =========================================================================
  const rmCtx = await browser.newContext({ viewport: { width: 1280, height: 800 }, reducedMotion: 'reduce' });
  const rmPage = await rmCtx.newPage();
  attachErrorListeners(rmPage, 'storefront-reduced-motion');
  await go(rmPage, '/');
  await rmPage.locator('[data-hero-next]').click();
  const rmAnims = await rmPage.evaluate(() =>
    [...document.querySelectorAll('[data-hero-slide]')].reduce((sum, s) => sum + (s.getAnimations ? s.getAnimations().length : 0), 0)
  );
  const rmScrollBehavior = await rmPage.evaluate(() => getComputedStyle(document.documentElement).scrollBehavior);
  record('animation', 'reduced-motion disables hero WAAPI & smooth scroll',
    rmAnims === 0 && rmScrollBehavior === 'auto',
    `heroAnims=${rmAnims} scrollBehavior=${rmScrollBehavior}`);
  await rmCtx.close();

  // =========================================================================
  // 4. ADMIN FULL CLICKABILITY, MODAL, MOBILE MENU & ANIMATION SWEEP
  // =========================================================================
  const adminCtx = await browser.newContext({ viewport: { width: 1200, height: 800 }, reducedMotion: 'no-preference' });
  const aPage = await adminCtx.newPage();
  attachErrorListeners(aPage, 'admin-desktop');

  await go(aPage, '/admin/login');
  const forgotSummary = aPage.locator('.admin-login-options summary');
  await forgotSummary.click();
  const forgotOpened = await aPage.locator('.admin-login-options details').evaluate(el => el.open);
  await forgotSummary.press('Enter');
  const forgotClosed = await aPage.locator('.admin-login-options details').evaluate(el => !el.open);
  record('admin', 'login forgot-password details click + Enter', forgotOpened && forgotClosed, `opened=${forgotOpened} closed=${forgotClosed}`);
  await auditHitboxesAndLinks(aPage, '/admin/login', 'admin-desktop');

  await aPage.locator('#email').fill(adminEmail);
  await aPage.locator('#password').fill(adminPassword);
  await aPage.getByRole('button', { name: 'Masuk sebagai admin' }).click();
  await aPage.waitForURL(url => url.pathname.startsWith('/admin') && url.pathname !== '/admin/login');
  await aPage.waitForLoadState('networkidle').catch(() => {});

  // Sweep key routes across every admin section
  const adminRoutes = [
    '/admin',
    '/admin/products',
    '/admin/products/create',
    '/admin/products/1/edit',
    '/admin/categories',
    '/admin/brands',
    '/admin/brands/1/edit',
    '/admin/inventory',
    '/admin/inventory/1/adjust',
    '/admin/orders',
    `/admin/orders/${adminOrderToken}`,
    '/admin/payments',
    '/admin/customers',
    '/admin/customers/1',
    '/admin/events',
    '/admin/events/editor',
    '/admin/complaints',
    '/admin/complaints/1',
    '/admin/promotions',
    '/admin/promotions/create',
    '/admin/promotions/1/edit',
    '/admin/content',
    '/admin/reports',
    '/admin/settings',
    '/admin/settings/integrations',
    '/admin/settings/roles',
    '/admin/settings/activity',
    '/admin/banners',
    '/admin/branches',
    '/admin/reviews',
    '/admin/members',
    '/admin/members/discount',
    '/admin/members/accessories',
  ];
  for (const r of adminRoutes) {
    await go(aPage, r);
    await auditHitboxesAndLinks(aPage, r, 'admin-desktop');
  }

  // /admin/products bulk bar + modal (normal motion opacity, cancel, backdrop, Escape, focus restore) + inline delete cancel
  await go(aPage, '/admin/products');
  const bulkAll = aPage.locator('[data-bulk-all]:visible');
  const bulkCount = aPage.locator('[data-bulk-count]');
  const bulkAction = aPage.locator('[data-bulk-action]');
  const initHiddenOk = await bulkAction.isHidden() && await bulkCount.isHidden();
  await bulkAll.click();
  const bulkVisibleAfterAll = await bulkAction.isVisible() && await bulkCount.isVisible();
  await bulkAll.click();
  const bulkHiddenAfterUncheck = await bulkAction.isHidden() && await bulkCount.isHidden();
  const firstRowCb = aPage.locator('[data-bulk-item]:visible').first();
  await firstRowCb.click();
  await bulkAction.click();
  const modal = aPage.locator('#admin-confirm-modal[open]');
  await modal.waitFor({ state: 'visible' });
  await aPage.waitForTimeout(300);
  const modalOpacity = await modal.locator('.admin-modal-content').evaluate(el => parseFloat(getComputedStyle(el).opacity));
  await modal.locator('[data-action="cancel"]').click();
  await modal.waitFor({ state: 'hidden' });
  const focusRestored = await aPage.evaluate(() => document.activeElement?.matches('[data-bulk-action]') || false);

  // Open again & dismiss with Escape
  await bulkAction.click();
  await modal.waitFor({ state: 'visible' });
  await aPage.keyboard.press('Escape');
  await modal.waitFor({ state: 'hidden' });

  // Open inline form[data-confirm] & cancel without mutating DB
  const inlineDeleteBtn = aPage.locator('form[data-confirm] button[type="submit"]:visible').first();
  let inlineCancelOk = true;
  if (await inlineDeleteBtn.isVisible().catch(() => false)) {
    await inlineDeleteBtn.click();
    await modal.waitFor({ state: 'visible' });
    await modal.locator('[data-action="cancel"]').click();
    await modal.waitFor({ state: 'hidden' });
    inlineCancelOk = aPage.url().includes('/admin/products');
  }
  record('admin', 'products bulk bar, modal opacity, cancel, Escape & focus restore',
    initHiddenOk && bulkVisibleAfterAll && bulkHiddenAfterUncheck && modalOpacity >= 0.99 && focusRestored && inlineCancelOk,
    `initHidden=${initHiddenOk} visible=${bulkVisibleAfterAll} hidden=${bulkHiddenAfterUncheck} op=${modalOpacity} focus=${focusRestored} inlineCancel=${inlineCancelOk}`);

  // /admin/promotions/create voucher type toggle
  await go(aPage, '/admin/promotions/create');
  const vSelect = aPage.locator('select[data-voucher-type]');
  if (await vSelect.isVisible().catch(() => false)) {
    await vSelect.selectOption('percent');
    const pSuffix = await aPage.locator('[data-voucher-suffix]').isVisible();
    const pPrefixHidden = await aPage.locator('[data-voucher-prefix]').isHidden();
    await vSelect.selectOption('fixed');
    const fPrefix = await aPage.locator('[data-voucher-prefix]').isVisible();
    const fSuffixHidden = await aPage.locator('[data-voucher-suffix]').isHidden();
    record('admin', 'voucher type toggle swaps Rp/% affordance',
      pSuffix && pPrefixHidden && fPrefix && fSuffixHidden,
      `percent=(suffix:${pSuffix},noPrefix:${pPrefixHidden}) fixed=(prefix:${fPrefix},noSuffix:${fSuffixHidden})`);
  }

  // /admin/inventory/1/adjust live estimate script
  await go(aPage, '/admin/inventory/1/adjust');
  const currentStock = Number(await aPage.locator('#adjust-estimate').getAttribute('data-current'));
  await aPage.locator('#adjust-direction').selectOption('in');
  await aPage.locator('#adjust-quantity').fill('5');
  const estIn = (await aPage.locator('#adjust-estimate').textContent()).trim();
  await aPage.locator('#adjust-direction').selectOption('out');
  await aPage.locator('#adjust-quantity').fill(String(currentStock + 10));
  const estOut = (await aPage.locator('#adjust-estimate').textContent()).trim();
  record('admin', 'inventory adjust live estimate updates',
    estIn === String(currentStock + 5) && estOut === 'Stok tidak mencukupi',
    `cur=${currentStock} in=${estIn} out=${estOut}`);

  // /admin/members filter & #id search (PR #40)
  await go(aPage, '/admin/members');
  const memberForm = aPage.locator('main form.admin-filters');
  const memberStatus = memberForm.locator('select[name="status"]');
  const memberSearch = memberForm.locator('input[name="q"]');
  if (await memberStatus.isVisible().catch(() => false) && await memberSearch.isVisible().catch(() => false)) {
    await memberStatus.selectOption('all');
    await memberSearch.fill('#1');
    await memberForm.getByRole('button', { name: 'Cari' }).click();
    await aPage.waitForURL(url => url.pathname === '/admin/members' && url.searchParams.get('status') === 'all');
    const bodyText = await aPage.locator('main').textContent().catch(() => '');
    record('admin', 'members filter & #id search', bodyText.includes('#1') || bodyText.includes('Pelanggan QA'), `url=${aPage.url()}`);
  }

  // /admin/orders filter submit
  await go(aPage, '/admin/orders');
  await aPage.locator('.admin-orders-filters input[name="q"]').fill('QA-SWEEP');
  await aPage.locator('.admin-orders-filters select[name="status"]').selectOption('shipped');
  await aPage.locator('.admin-orders-filters button[type="submit"]').click();
  await aPage.waitForURL(url => url.pathname === '/admin/orders' && url.searchParams.get('q') === 'QA-SWEEP');
  record('admin', 'orders filter submit updates URL', true);

  // Mobile admin menu toggle & resize syncMenu() — PR #35 regression check
  await aPage.setViewportSize({ width: 390, height: 844 });
  await go(aPage, '/admin');
  const initClosedMob = await aPage.locator('.admin-mobile-nav').evaluate(el => !el.open);
  await aPage.locator('.admin-mobile-nav > summary').click();
  const openedMob = await aPage.locator('.admin-mobile-nav').evaluate(el => el.open);
  const navLinkVisibleMob = await aPage.locator('.admin-nav-link').first().isVisible();
  await aPage.locator('.admin-mobile-nav > summary').click();
  const closedMobAgain = await aPage.locator('.admin-mobile-nav').evaluate(el => !el.open);
  await aPage.setViewportSize({ width: 1200, height: 800 });
  await aPage.waitForTimeout(150);
  const autoOpenDesk = await aPage.locator('.admin-mobile-nav').evaluate(el => el.open);
  await aPage.setViewportSize({ width: 390, height: 844 });
  await aPage.waitForTimeout(150);
  const autoCloseMob = await aPage.locator('.admin-mobile-nav').evaluate(el => !el.open);
  record('admin', 'mobile admin menu toggle & resize syncMenu()',
    initClosedMob && openedMob && navLinkVisibleMob && closedMobAgain && autoOpenDesk && autoCloseMob,
    `initClosed=${initClosedMob} opened=${openedMob} linkVis=${navLinkVisibleMob} closedAgain=${closedMobAgain} desk=${autoOpenDesk} mob=${autoCloseMob}`);

  await adminCtx.close();

  // Admin reduced-motion modal check
  const adminRmCtx = await browser.newContext({ viewport: { width: 1200, height: 800 }, reducedMotion: 'reduce' });
  const aRmPage = await adminRmCtx.newPage();
  attachErrorListeners(aRmPage, 'admin-reduced-motion');
  await go(aRmPage, '/admin/login');
  await aRmPage.locator('#email').fill(adminEmail);
  await aRmPage.locator('#password').fill(adminPassword);
  await aRmPage.getByRole('button', { name: 'Masuk sebagai admin' }).click();
  await aRmPage.waitForURL(url => url.pathname.startsWith('/admin') && url.pathname !== '/admin/login');
  await go(aRmPage, '/admin/products');
  await aRmPage.locator('[data-bulk-item]:visible').first().click();
  await aRmPage.locator('[data-bulk-action]').click();
  await aRmPage.locator('#admin-confirm-modal[open]').waitFor({ state: 'visible' });
  const rmModalAnim = await aRmPage.locator('#admin-confirm-modal .admin-modal-content').evaluate(el => getComputedStyle(el).animationName);
  await aRmPage.keyboard.press('Escape');
  record('animation', 'admin modal respects prefers-reduced-motion', rmModalAnim === 'none', `animationName=${rmModalAnim}`);
  await adminRmCtx.close();

  report.finishedAt = new Date().toISOString();
  await writeFile(path.join(output, `sweep-${engineName}.json`), JSON.stringify(report, null, 2));
  console.log(JSON.stringify({
    engine: engineName,
    checks: report.checks.length,
    passed: report.checks.filter(c => c.passed).length,
    findings: report.findings.length,
    consoleErrors: report.consoleErrors.length,
    pageErrors: report.pageErrors.length,
    deadLinks: report.deadLinks.length,
    hitboxIssues: report.hitboxIssues.length,
    overflowIssues: report.overflowIssues.length,
  }, null, 2));
  if (report.findings.length) console.log('FINDINGS:', JSON.stringify(report.findings, null, 2));
  if (report.consoleErrors.length) console.log('CONSOLE_ERRORS:', JSON.stringify(report.consoleErrors, null, 2));
  if (report.pageErrors.length) console.log('PAGE_ERRORS:', JSON.stringify(report.pageErrors, null, 2));
  if (report.overflowIssues.length) console.log('OVERFLOW_ISSUES:', JSON.stringify(report.overflowIssues, null, 2));

  if (process.env.SWEEP_ASSERT === '1') {
    assert.equal(report.pageErrors.length, 0, `Page errors: ${JSON.stringify(report.pageErrors)}`);
    assert.equal(report.consoleErrors.length, 0, `Console errors: ${JSON.stringify(report.consoleErrors)}`);
    assert.equal(report.overflowIssues.length, 0, `Overflow issues: ${JSON.stringify(report.overflowIssues)}`);
    assert.equal(report.findings.length, 0, `Findings: ${JSON.stringify(report.findings)}`);
  }
} finally {
  report.finishedAt = new Date().toISOString();
  await writeFile(path.join(output, `sweep-${engineName}.json`), JSON.stringify(report, null, 2)).catch(() => {});
  await browser.close();
}
