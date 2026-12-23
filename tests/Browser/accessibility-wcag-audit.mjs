import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright';

const base = process.env.A11Y_QA_URL || process.env.STOREFRONT_QA_URL || 'http://127.0.0.1:8797';
const output = process.env.A11Y_QA_OUTPUT;
const productSlug = process.env.A11Y_QA_PRODUCT || 'contoh-sepatu-running-lite';
const customerEmail = process.env.A11Y_CUSTOMER_EMAIL || 'qa-a11y@qa.test';
const customerPassword = process.env.A11Y_CUSTOMER_PASSWORD || 'qa-password';
const adminEmail = process.env.ADMIN_QA_EMAIL || 'admin@planet-shoes.test';
const adminPassword = process.env.ADMIN_QA_PASSWORD || 'password';
const paidToken = createHash('sha256').update('a11y-qa-paid').digest('hex');

assert(['127.0.0.1', 'localhost'].includes(new URL(base).hostname), 'Use local isolated QA server only.');
assert(output, 'Set A11Y_QA_OUTPUT to output directory.');
await mkdir(output, { recursive: true });

const report = {
  startedAt: new Date().toISOString(),
  routesAudited: [],
  violations: [],
  keyboardChecks: [],
  contrastSampleCount: 0,
};

function addViolation(scope, route, rule, wcag, detail, sample = '') {
  report.violations.push({ scope, route, rule, wcag, detail, sample });
}

function addKeyboardCheck(name, passed, detail = '') {
  report.keyboardChecks.push({ name, passed, detail });
  if (!passed) {
    report.violations.push({ scope: 'keyboard', route: name, rule: 'keyboard-focus', wcag: '2.1.1 / 2.4.3 / 2.4.7', detail, sample: '' });
  }
}

async function dismissInitialDialogs(page) {
  const branch = page.locator('#branch-dialog[open]');
  if (await branch.isVisible().catch(() => false)) {
    await branch.locator('[data-branch-select="purwokerto"]').first().click();
    await branch.waitFor({ state: 'hidden' }).catch(() => {});
  }
  const cookie = page.locator('#cookie-banner [data-cookie-choice="reject"]');
  if (await cookie.isVisible().catch(() => false)) {
    await cookie.click();
    await page.locator('#cookie-banner').waitFor({ state: 'hidden' }).catch(() => {});
  }
}

async function go(page, route, keepOverlays = false) {
  const resp = await page.goto(base + route, { waitUntil: 'domcontentloaded' });
  assert.ok(resp && resp.status() === 200, `${route} returned HTTP ${resp?.status()}`);
  await page.waitForLoadState('networkidle').catch(() => {});
  await page.evaluate(() => document.fonts?.ready).catch(() => {});
  if (!keepOverlays && !route.startsWith('/admin')) {
    await dismissInitialDialogs(page);
  }
  await page.evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))));
}

async function auditPage(page, scope, route, isMobile = false) {
  const result = await page.evaluate(({ isMobile }) => {
    const violations = [];
    const push = (rule, wcag, detail, sample = '') => violations.push({ rule, wcag, detail, sample });

    // 1. Document language, title, main landmark, skip link
    const lang = (document.documentElement.getAttribute('lang') || '').trim();
    if (!lang) push('html-has-lang', '3.1.1', '<html> missing lang attribute');
    if (!document.title.trim()) push('document-title', '2.4.2', '<title> is empty');
    const main = document.querySelector('main#main, main');
    if (!main) push('landmark-main', '1.3.1', 'Missing <main> landmark');
    const skip = document.querySelector('a.skip, a.admin-skip');
    if (!skip) {
      push('skip-link', '2.4.1', 'Missing skip-to-content link');
    } else {
      const target = (skip.getAttribute('href') || '').replace(/^#/, '');
      if (!target || !document.getElementById(target)) {
        push('skip-link-target', '2.4.1', `Skip link target "#${target}" does not exist`);
      }
    }

    const isVisible = el => {
      if (!el || el.closest('[hidden], .sr-only, dialog:not([open]), template, script, style')) return false;
      let parent = el.parentElement?.closest('details');
      while (parent) {
        if (!parent.open) {
          const ownSummary = parent.querySelector(':scope > summary');
          if (ownSummary !== el && !ownSummary?.contains(el)) return false;
        }
        parent = parent.parentElement?.closest('details');
      }
      const cs = getComputedStyle(el);
      if (cs.display === 'none' || cs.visibility === 'hidden' || parseFloat(cs.opacity) < 0.05) return false;
      if (cs.clipPath === 'inset(50%)' || cs.clip === 'rect(0px, 0px, 0px, 0px)') return false;
      const r = el.getBoundingClientRect();
      return r.width > 0 && r.height > 0;
    };

    const getAccessibleName = el => {
      const ariaLabel = (el.getAttribute('aria-label') || '').trim();
      if (ariaLabel) return ariaLabel;
      const labelledBy = (el.getAttribute('aria-labelledby') || '').trim();
      if (labelledBy) {
        const text = labelledBy.split(/\s+/).map(id => document.getElementById(id)?.textContent || '').join(' ').trim();
        if (text) return text;
      }
      const imgAlt = [...el.querySelectorAll('img[alt]')].map(img => img.getAttribute('alt').trim()).filter(Boolean).join(' ');
      const text = (el.textContent || '').replace(/\s+/g, ' ').trim();
      if (text) return text;
      if (imgAlt) return imgAlt;
      const title = (el.getAttribute('title') || '').trim();
      return title;
    };

    // 2. Headings: single visible h1, non-empty, no skipped levels (include .sr-only headings since screen readers announce them)
    const isExposedToAT = el => {
      if (!el || el.closest('[hidden], dialog:not([open]), template, script, style, [aria-hidden="true"]')) return false;
      const cs = getComputedStyle(el);
      if (cs.display === 'none' || cs.visibility === 'hidden') return false;
      if (el.classList.contains('sr-only')) return true;
      return isVisible(el);
    };
    const headings = [...document.querySelectorAll('h1, h2, h3, h4, h5, h6')].filter(isExposedToAT);
    const h1s = headings.filter(h => h.tagName === 'H1');
    if (h1s.length !== 1) push('page-has-heading-one', '1.3.1', `Expected 1 visible <h1>, found ${h1s.length}`, h1s.map(h => h.textContent.trim()).join(' | '));
    let prevLevel = 0;
    for (const h of headings) {
      const level = Number(h.tagName[1]);
      const text = (h.textContent || '').trim();
      if (!text) push('empty-heading', '1.3.1', `Empty <${h.tagName.toLowerCase()}>`);
      if (prevLevel > 0 && level > prevLevel + 1) {
        push('heading-order', '1.3.1', `Skipped heading level h${prevLevel} -> h${level}`, text.slice(0, 60));
      }
      prevLevel = level;
    }

    // 3. Duplicate IDs
    const seenIds = new Map();
    for (const el of document.querySelectorAll('[id]')) {
      const id = el.id;
      if (!id) continue;
      seenIds.set(id, (seenIds.get(id) || 0) + 1);
    }
    for (const [id, count] of seenIds.entries()) {
      if (count > 1) push('duplicate-id', '4.1.1', `Duplicate id="${id}" (${count} occurrences)`);
    }

    // 4. Images missing alt
    for (const img of document.querySelectorAll('img')) {
      if (!isVisible(img)) continue;
      if (!img.hasAttribute('alt')) {
        push('image-alt', '1.1.1', 'Visible <img> missing alt attribute', img.getAttribute('src') || '');
      }
    }

    // 5. Buttons & links accessible names
    for (const el of document.querySelectorAll('button, a[href]')) {
      if (!isVisible(el)) continue;
      if (el.getAttribute('aria-hidden') === 'true') continue;
      const name = getAccessibleName(el);
      if (!name) {
        push(el.tagName === 'BUTTON' ? 'button-name' : 'link-name', '4.1.2', `Visible <${el.tagName.toLowerCase()}> has empty accessible name`, el.outerHTML.slice(0, 140));
      }
    }

    // 6. Form controls have labels
    for (const field of document.querySelectorAll('input, select, textarea')) {
      if (!isVisible(field)) continue;
      const type = (field.getAttribute('type') || '').toLowerCase();
      if (['hidden', 'submit', 'button', 'reset', 'image'].includes(type)) continue;
      const id = field.id;
      const hasFor = id && Boolean(document.querySelector(`label[for="${CSS.escape(id)}"]`));
      const wrapped = Boolean(field.closest('label'));
      const aria = Boolean((field.getAttribute('aria-label') || '').trim() || (field.getAttribute('aria-labelledby') || '').trim());
      if (!hasFor && !wrapped && !aria) {
        push('label', '1.3.1 / 3.3.2', `Form control <${field.tagName.toLowerCase()}> missing label`, field.outerHTML.slice(0, 140));
      }
    }

    // 7. ARIA ID references
    for (const attr of ['aria-labelledby', 'aria-describedby', 'aria-controls']) {
      for (const el of document.querySelectorAll(`[${attr}]`)) {
        if (el.closest('template')) continue;
        const val = (el.getAttribute(attr) || '').trim();
        if (!val) continue;
        for (const ref of val.split(/\s+/)) {
          if (!document.getElementById(ref)) {
            push('aria-valid-attr-value', '4.1.2', `${attr} references missing id="${ref}"`, el.outerHTML.slice(0, 120));
          }
        }
      }
    }

    // 8. Target size on mobile standalone buttons (WCAG 2.5.8 >= 24x24)
    if (isMobile) {
      for (const el of document.querySelectorAll('button, [role="button"], .policy-navigation a, .footer-policies a, .footer-policies button')) {
        if (!isVisible(el)) continue;
        if (el.disabled) continue;
        const r = el.getBoundingClientRect();
        if (r.width < 24 || r.height < 24) {
          push('target-size', '2.5.8', `Control smaller than 24x24 (${Math.round(r.width)}x${Math.round(r.height)})`, (el.textContent || el.getAttribute('aria-label') || '').trim().slice(0, 50));
        }
      }
    }

    // 9. Color contrast (WCAG 1.4.3 AA) with alpha compositing
    const parseColor = str => {
      if (!str || str === 'transparent') return [0, 0, 0, 0];
      const m = str.match(/rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)(?:[,/\s]+([\d.]+))?\s*\)/i);
      if (!m) return null;
      return [Number(m[1]), Number(m[2]), Number(m[3]), m[4] === undefined ? 1 : Number(m[4])];
    };
    const composite = (fg, bg) => {
      const a = fg[3] + bg[3] * (1 - fg[3]);
      if (a === 0) return [0, 0, 0, 0];
      return [
        (fg[0] * fg[3] + bg[0] * bg[3] * (1 - fg[3])) / a,
        (fg[1] * fg[3] + bg[1] * bg[3] * (1 - fg[3])) / a,
        (fg[2] * fg[3] + bg[2] * bg[3] * (1 - fg[3])) / a,
        a,
      ];
    };
    const luminance = ([r, g, b]) => {
      const chan = v => {
        const s = v / 255;
        return s <= 0.03928 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4);
      };
      return 0.2126 * chan(r) + 0.7152 * chan(g) + 0.0722 * chan(b);
    };
    const ratio = (c1, c2) => {
      const l1 = luminance(c1);
      const l2 = luminance(c2);
      return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
    };
    const effectiveBg = el => {
      let cur = el;
      const layers = [];
      let overImage = false;
      while (cur && cur.nodeType === 1) {
        const cs = getComputedStyle(cur);
        if (cs.backgroundImage && cs.backgroundImage !== 'none' && /url\(/i.test(cs.backgroundImage)) {
          overImage = true;
        }
        const bg = parseColor(cs.backgroundColor);
        if (bg && bg[3] > 0) {
          layers.push(bg);
          if (bg[3] >= 0.99) break;
        }
        cur = cur.parentElement;
      }
      if (overImage && (layers.length === 0 || layers[0][3] < 0.85)) return null;
      let acc = [255, 255, 255, 1];
      for (let i = layers.length - 1; i >= 0; i--) {
        acc = composite(layers[i], acc);
      }
      return acc;
    };

    const reportedContrast = new Set();
    let contrastChecks = 0;
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, {
      acceptNode(node) {
        if (!node.nodeValue || !node.nodeValue.trim()) return NodeFilter.FILTER_REJECT;
        const el = node.parentElement;
        if (!el || !isVisible(el)) return NodeFilter.FILTER_REJECT;
        if (el.closest('[aria-hidden="true"], .footer-wordmark, .brand-tile, .category-image, .hero-slide, .community-banner, .run-club, .social-grid, .social-tile, .social-card, .event-hero, .event-card-image, .product-badge, .product-thumb, .admin-published-banner')) return NodeFilter.FILTER_REJECT;
        if (el.disabled || el.getAttribute('aria-disabled') === 'true') return NodeFilter.FILTER_REJECT;
        return NodeFilter.FILTER_ACCEPT;
      },
    });
    let textNode;
    while ((textNode = walker.nextNode())) {
      const el = textNode.parentElement;
      const cs = getComputedStyle(el);
      const fgRaw = parseColor(cs.color);
      const bg = effectiveBg(el);
      if (!fgRaw || !bg) continue;
      // Ignore pseudo-gradient/masked text or invisible text
      if (fgRaw[3] < 0.1) continue;
      const fg = composite(fgRaw, bg);
      const r = ratio(fg, bg);
      const fontSize = parseFloat(cs.fontSize);
      const fontWeight = parseInt(cs.fontWeight, 10) || 400;
      const isLarge = fontSize >= 24 || (fontSize >= 18.66 && fontWeight >= 700);
      const minRatio = isLarge ? 3.0 : 4.5;
      contrastChecks++;
      if (r < minRatio) {
        const key = `${el.tagName}.${el.className}|${cs.color}|${bg.map(Math.round).join(',')}`;
        if (!reportedContrast.has(key)) {
          reportedContrast.add(key);
          push('color-contrast', '1.4.3', `Contrast ${r.toFixed(2)}:1 < ${minRatio}:1 (fg=${cs.color}, bg=rgb(${bg.slice(0, 3).map(Math.round).join(',')}), ${Math.round(fontSize)}px/w${fontWeight})`, `${el.tagName.toLowerCase()}.${(el.className || '').toString().slice(0, 40)}: "${textNode.nodeValue.trim().slice(0, 45)}"`);
        }
      }
    }

    return { violations, contrastChecks };
  }, { isMobile });

  report.routesAudited.push({ scope, route, violations: result.violations.length, contrastChecks: result.contrastChecks });
  report.contrastSampleCount += result.contrastChecks;
  for (const v of result.violations) {
    addViolation(scope, route, v.rule, v.wcag, v.detail, v.sample);
  }
}

const browser = await chromium.launch({ headless: true });

try {
  // 1. Desktop storefront & policies
  const dCtx = await browser.newContext({ viewport: { width: 1280, height: 800 }, reducedMotion: 'reduce' });
  const page = await dCtx.newPage();

  // Keyboard & dialog checks first on fresh load
  await go(page, '/', true);
  // Check required branch selection, then scroll lock cleanup
  const branchDlg = page.locator('#branch-dialog[open]');
  if (await branchDlg.isVisible().catch(() => false)) {
    await page.keyboard.press('Escape');
    const remainsOpen = await branchDlg.isVisible();
    await branchDlg.locator('[data-branch-select="purwokerto"]').focus();
    await page.keyboard.press('Enter');
    await branchDlg.waitFor({ state: 'hidden' }).catch(() => {});
    const branchClean = await page.evaluate(() => !document.querySelector('#branch-dialog[open]') && !document.documentElement.classList.contains('has-modal-open'));
    addKeyboardCheck('#branch-dialog requires a keyboard selection and clears modal lock', remainsOpen && branchClean, `escapeBlocked=${remainsOpen} clean=${branchClean}`);
  }

  // Check #cookie-banner & #cookie-dialog focus restore & scroll lock cleanup
  const bannerSettings = page.locator('#cookie-banner [data-cookie-settings]');
  if (await bannerSettings.isVisible().catch(() => false)) {
    await bannerSettings.focus();
    await bannerSettings.click();
    await page.locator('#cookie-dialog[open]').waitFor({ state: 'visible' });
    await page.keyboard.press('Escape');
    await page.locator('#cookie-dialog[open]').waitFor({ state: 'hidden' }).catch(() => {});
    const cookieBannerState = await page.evaluate(() => ({
      closed: !document.querySelector('#cookie-dialog[open]'),
      noModalLock: !document.documentElement.classList.contains('has-modal-open'),
      focusBack: Boolean(document.activeElement?.matches('#cookie-banner [data-cookie-settings]')),
      activeTag: document.activeElement?.tagName + '.' + (document.activeElement?.className || ''),
    }));
    addKeyboardCheck('#cookie-dialog (from banner) Escape, scroll-lock cleanup & focus restore',
      cookieBannerState.closed && cookieBannerState.noModalLock && cookieBannerState.focusBack,
      JSON.stringify(cookieBannerState));
  }

  // Audit #cookie-banner visible contrast & labels
  await go(page, '/', true);
  await dismissInitialDialogs(page);

  // Skip link test on / (fresh navigation so Tab starts from document top, not the dismissed cookie banner)
  await go(page, '/', false);
  await page.evaluate(() => window.scrollTo(0, 0));
  await page.keyboard.press('Tab');
  const firstFocusClass = await page.evaluate(() => document.activeElement?.className || '');
  if (firstFocusClass.includes('skip')) {
    await page.keyboard.press('Enter');
    const focusedMain = await page.evaluate(() => document.activeElement?.id === 'main');
    addKeyboardCheck('storefront skip link focuses #main', focusedMain, `activeId=${await page.evaluate(() => document.activeElement?.id)}`);
  } else {
    addKeyboardCheck('storefront first Tab hits skip link', false, `firstFocus=${firstFocusClass}`);
  }

  // Focus-visible indicator check
  await page.locator('#open-search').focus();
  const focusVisibleOk = await page.locator('#open-search').evaluate(el => {
    const cs = getComputedStyle(el);
    return cs.outlineStyle !== 'none' || cs.boxShadow !== 'none';
  });
  addKeyboardCheck('storefront :focus-visible indicator on interactive button', focusVisibleOk, `ok=${focusVisibleOk}`);

  // Footer [data-cookie-settings] -> #cookie-dialog Escape + focus restore + scroll lock cleanup
  const footerCookieBtn = page.locator('.footer-policies [data-cookie-settings]');
  await footerCookieBtn.scrollIntoViewIfNeeded();
  await footerCookieBtn.click();
  await page.locator('#cookie-dialog[open]').waitFor({ state: 'visible' });
  await page.keyboard.press('Escape');
  await page.locator('#cookie-dialog[open]').waitFor({ state: 'hidden' }).catch(() => {});
  const footerCookieState = await page.evaluate(() => ({
    closed: !document.querySelector('#cookie-dialog[open]'),
    noModalLock: !document.documentElement.classList.contains('has-modal-open'),
    focusBack: Boolean(document.activeElement?.matches('.footer-policies [data-cookie-settings]')),
    active: document.activeElement?.tagName + ' ' + (document.activeElement?.textContent || '').trim().slice(0, 30),
  }));
  addKeyboardCheck('#cookie-dialog (from footer) Escape, scroll-lock cleanup & focus restore',
    footerCookieState.closed && footerCookieState.noModalLock && footerCookieState.focusBack,
    JSON.stringify(footerCookieState));

  // #photo-dialog Escape & focus restore
  const quickBtn = page.locator('#product-grid .product-open').first();
  if (await quickBtn.isVisible().catch(() => false)) {
    await quickBtn.scrollIntoViewIfNeeded();
    await quickBtn.click();
    await page.locator('#photo-dialog[open]').waitFor({ state: 'visible' });
    await page.keyboard.press('Escape');
    await page.locator('#photo-dialog[open]').waitFor({ state: 'hidden' }).catch(() => {});
    const photoState = await page.evaluate(() => ({
      closed: !document.querySelector('#photo-dialog[open]'),
      noModalLock: !document.documentElement.classList.contains('has-modal-open'),
      focusBack: Boolean(document.activeElement?.matches('#product-grid .product-open')),
    }));
    addKeyboardCheck('#photo-dialog Escape, scroll-lock cleanup & focus restore',
      photoState.closed && photoState.noModalLock && photoState.focusBack,
      JSON.stringify(photoState));
  }

  // #category-scrollbar slider semantics (accept native <input type="range"> or explicit role="slider")
  const sliderAria = await page.locator('#category-scrollbar').evaluate(el => ({
    tag: el.tagName.toLowerCase(),
    type: el.getAttribute('type'),
    role: el.getAttribute('role'),
    min: el.getAttribute('aria-valuemin') ?? el.getAttribute('min'),
    max: el.getAttribute('aria-valuemax') ?? el.getAttribute('max'),
    now: el.getAttribute('aria-valuenow') ?? el.value,
    label: el.getAttribute('aria-label'),
  })).catch(() => null);
  addKeyboardCheck('#category-scrollbar ARIA slider attributes',
    Boolean(sliderAria && ((sliderAria.tag === 'input' && sliderAria.type === 'range') || sliderAria.role === 'slider') && sliderAria.min !== null && sliderAria.max !== null && sliderAria.now !== null && sliderAria.label),
    JSON.stringify(sliderAria));

  // Toast live region check
  const toastRole = await page.locator('#toast').getAttribute('role').catch(() => null);
  addKeyboardCheck('#toast exposes role="status"', toastRole === 'status', `role=${toastRole}`);

  // Add item to cart so /keranjang and /checkout are populated
  await go(page, `/produk/${productSlug}`);
  // #size-dialog Escape & focus restore
  const sizeGuideBtn = page.locator('[data-size-guide]').first();
  if (await sizeGuideBtn.isVisible().catch(() => false)) {
    await sizeGuideBtn.click();
    await page.locator('#size-dialog[open]').waitFor({ state: 'visible' });
    await page.keyboard.press('Escape');
    await page.locator('#size-dialog[open]').waitFor({ state: 'hidden' }).catch(() => {});
    await page.waitForFunction(() => !document.documentElement.classList.contains('has-modal-open'), null, { timeout: 2000 }).catch(() => {});
    const sizeState = await page.evaluate(() => ({
      closed: !document.querySelector('#size-dialog[open]'),
      noModalLock: !document.documentElement.classList.contains('has-modal-open'),
      focusBack: Boolean(document.activeElement?.matches('[data-size-guide]')),
    }));
    addKeyboardCheck('#size-dialog Escape, scroll-lock cleanup & focus restore',
      sizeState.closed && sizeState.noModalLock && sizeState.focusBack,
      JSON.stringify(sizeState));
  }
  await auditPage(page, 'storefront-desktop', `/produk/${productSlug}`);

  await page.locator('#detail-form .size-buttons label:not(.is-unavailable)').first().click();
  await page.getByRole('button', { name: 'Tambah ke keranjang' }).click();
  await page.waitForURL('**/keranjang').catch(() => {});
  await page.waitForLoadState('networkidle').catch(() => {});
  await auditPage(page, 'storefront-desktop', '/keranjang');

  await go(page, '/checkout');
  const promoLive = await page.locator('#promotion-message').getAttribute('aria-live').catch(() => null);
  addKeyboardCheck('#promotion-message exposes aria-live="polite"', promoLive === 'polite', `aria-live=${promoLive}`);
  await auditPage(page, 'storefront-desktop', '/checkout');

  const desktopRoutes = [
    '/', '/katalog', '/brand?brand=Nike', `/pesanan/${paidToken}?lacak=1`,
    '/kategori', '/cabang', '/tentang', '/kontak', '/pengaduan', '/kegiatan', '/panduan-ukuran',
    '/kebijakan-privasi', '/syarat-dan-ketentuan', '/kebijakan-retur', '/kebijakan-pengiriman', '/kebijakan-cookie', '/kebijakan-garansi',
    '/masuk', '/daftar', '/akun/lupa-kata-sandi',
  ];
  for (const r of desktopRoutes) {
    await go(page, r);
    await auditPage(page, 'storefront-desktop', r);
  }

  // Customer login & account hub
  await go(page, '/masuk');
  await page.locator('#account-email').fill(customerEmail);
  await page.locator('#account-password').fill(customerPassword);
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await page.waitForURL('**/akun');
  await page.waitForLoadState('networkidle').catch(() => {});
  await auditPage(page, 'storefront-desktop', '/akun#profil');
  await page.locator('.account-hub-nav [data-account-nav="pengaturan"]').click();
  await page.waitForTimeout(150);
  await auditPage(page, 'storefront-desktop', '/akun#pengaturan');
  await dCtx.close();

  // 2. Mobile storefront (390x844)
  const mCtx = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, reducedMotion: 'reduce' });
  const mPage = await mCtx.newPage();
  await go(mPage, '/');
  // #mobile-nav-dialog Escape & focus restore
  const mobSummary = mPage.locator('.navigation > summary').first();
  if (await mobSummary.isVisible().catch(() => false)) {
    await mobSummary.click();
    await mPage.locator('#mobile-nav-dialog[open]').waitFor({ state: 'visible' });
    await mPage.keyboard.press('Escape');
    await mPage.locator('#mobile-nav-dialog[open]').waitFor({ state: 'hidden' }).catch(() => {});
    const mobState = await mPage.evaluate(() => ({
      closed: !document.querySelector('#mobile-nav-dialog[open]'),
      noModalLock: !document.documentElement.classList.contains('has-modal-open'),
      focusBack: Boolean(document.activeElement?.matches('.navigation > summary')),
    }));
    addKeyboardCheck('#mobile-nav-dialog Escape, scroll-lock cleanup & focus restore',
      mobState.closed && mobState.noModalLock && mobState.focusBack,
      JSON.stringify(mobState));
  }
  for (const r of ['/', '/katalog', `/produk/${productSlug}`, '/kebijakan-privasi', '/masuk']) {
    await go(mPage, r);
    await auditPage(mPage, 'storefront-mobile', r, true);
  }
  await mCtx.close();

  // 3. Admin desktop (1200x800)
  const aCtx = await browser.newContext({ viewport: { width: 1200, height: 800 }, reducedMotion: 'reduce' });
  const aPage = await aCtx.newPage();
  await go(aPage, '/admin/login');
  await auditPage(aPage, 'admin-desktop', '/admin/login');

  await aPage.locator('#email').fill(adminEmail);
  await aPage.locator('#password').fill(adminPassword);
  await aPage.getByRole('button', { name: 'Masuk sebagai admin' }).click();
  await aPage.waitForURL(url => url.pathname.startsWith('/admin') && url.pathname !== '/admin/login');
  await aPage.waitForLoadState('networkidle').catch(() => {});

  // Admin skip link test
  await aPage.keyboard.press('Tab');
  const adminSkip = await aPage.evaluate(() => document.activeElement?.className || '');
  if (adminSkip.includes('admin-skip')) {
    await aPage.keyboard.press('Enter');
    const focusedAdminMain = await aPage.evaluate(() => document.activeElement?.id === 'main');
    addKeyboardCheck('admin skip link focuses #main', focusedAdminMain, `activeId=${await aPage.evaluate(() => document.activeElement?.id)}`);
  }

  for (const r of ['/admin', '/admin/products', '/admin/products/create', '/admin/orders', '/admin/payments', '/admin/customers', '/admin/members', '/admin/promotions', '/admin/settings']) {
    await go(aPage, r);
    await auditPage(aPage, 'admin-desktop', r);
  }

  // #admin-confirm-modal Escape & focus restore
  await go(aPage, '/admin/products');
  await aPage.locator('[data-bulk-item]').first().click();
  await aPage.locator('[data-bulk-action]').click();
  await aPage.locator('#admin-confirm-modal[open]').waitFor({ state: 'visible' });
  await aPage.keyboard.press('Escape');
  await aPage.locator('#admin-confirm-modal[open]').waitFor({ state: 'hidden' }).catch(() => {});
  const adminModalFocus = await aPage.evaluate(() => Boolean(document.activeElement?.matches('[data-bulk-action]')));
  addKeyboardCheck('#admin-confirm-modal Escape & focus restore', adminModalFocus, `focusBack=${adminModalFocus}`);

  await aCtx.close();
} finally {
  report.finishedAt = new Date().toISOString();
  await writeFile(path.join(output, 'wcag-report.json'), JSON.stringify(report, null, 2));
  await browser.close();
}

const byRule = {};
for (const v of report.violations) {
  byRule[v.rule] = (byRule[v.rule] || 0) + 1;
}
console.log(JSON.stringify({
  routesAudited: report.routesAudited.length,
  contrastSampleCount: report.contrastSampleCount,
  keyboardChecks: report.keyboardChecks.length,
  keyboardPassed: report.keyboardChecks.filter(c => c.passed).length,
  totalViolations: report.violations.length,
  byRule,
}, null, 2));

if (process.env.A11Y_ASSERT === '1') {
  assert.equal(report.violations.length, 0, `WCAG 2.1 AA violations found: ${JSON.stringify(byRule)}`);
}
