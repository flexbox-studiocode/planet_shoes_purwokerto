import http from 'node:http';
import test from 'node:test';
import assert from 'node:assert/strict';
import { once } from 'node:events';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium, firefox, webkit } from 'playwright';
import { createPreviewServer } from '../../scripts/preview.mjs';

const repoRoot = fileURLToPath(new URL('../../', import.meta.url));

const VIEWPORTS = [
  { width: 320, height: 568, label: '320x568' },
  { width: 360, height: 800, label: '360x800' },
  { width: 390, height: 844, label: '390x844' },
  { width: 651, height: 800, label: '651x800' },
  { width: 768, height: 1024, label: '768x1024' },
  { width: 941, height: 900, label: '941x900' },
  { width: 1101, height: 900, label: '1101x900' },
  { width: 1180, height: 820, label: '1180x820' },
  { width: 1279, height: 800, label: '1279x800' },
  { width: 1280, height: 800, label: '1280x800' },
  { width: 1440, height: 900, label: '1440x900' },
];

const ROUTES = ['/', '/katalog', '/brand', '/kategori'];

const STRESS_PRODUCTS = [
  {
    id: 'qa-standard',
    slug: 'qa-sepatu-running-test',
    brand: 'NIKE',
    category: 'SEPATU VOLI',
    name: 'QA Sepatu Running Test (Staging)',
    price: 550000,
    oldPrice: 650000,
    discount: '-15%',
    soldUnits: 0,
    swatches: ['#171717'],
    sizes: ['40', '41', '42'],
    soldOut: false,
    imageUrl: '',
  },
  {
    id: 'qa-long-price',
    slug: 'ortuseight-catalyst-liberte-v3',
    brand: 'ORTUSEIGHT',
    category: 'SEPATU FUTSAL',
    name: 'Ortuseight Catalyst Liberte V3 Special Edition FG Pro Performance Ultra',
    price: 12950000,
    oldPrice: 14500000,
    discount: '-11%',
    soldUnits: 1240,
    rating: 4.9,
    swatches: ['#171717', '#ffea00', '#0a66c2', '#cc0000', '#ffffff'],
    sizes: ['38', '39', '40', '41', '42', '43', '44'],
    soldOut: false,
    imageUrl: '',
  },
  {
    id: 'qa-short',
    slug: 'specs-lightspeed',
    brand: 'SPECS',
    category: 'SEPATU FUTSAL',
    name: 'Specs Lightspeed',
    price: 349000,
    oldPrice: 399000,
    discount: '-12%',
    soldUnits: 0,
    swatches: ['#171717'],
    sizes: ['39', '40'],
    soldOut: false,
    imageUrl: '',
  },
  {
    id: 'qa-sold-out',
    slug: 'qa-sepatu-habis',
    brand: 'YONEX',
    category: 'SEPATU BADMINTON',
    name: 'Contoh Sepatu Badminton Smash',
    price: 449000,
    oldPrice: 499000,
    discount: '-10%',
    soldUnits: 0,
    swatches: ['#171717'],
    sizes: [],
    soldOut: true,
    imageUrl: '',
  },
];

async function launchChromium() {
  try {
    return await chromium.launch({ headless: true });
  } catch {
    return chromium.launch({ channel: 'chrome', headless: true });
  }
}

async function mountStressCards(page, routePath) {
  if (!['/', '/katalog', '/brand'].includes(routePath)) return;
  await page.evaluate(async ({ items, route }) => {
    const { createProductCard } = await import('/resources/js/components/product/ProductCard.js');
    const mountInto = (gridId, emptyId, opts = {}) => {
      const grid = document.getElementById(gridId);
      if (!grid) return;
      const empty = emptyId ? document.getElementById(emptyId) : null;
      if (empty) empty.hidden = true;
      grid.hidden = false;
      grid.replaceChildren(...items.map(item => createProductCard(item, opts)));
    };
    if (route === '/') {
      mountInto('product-grid', 'product-empty');
      mountInto('home-bestsellers', 'home-bestsellers-empty');
      mountInto('home-discounts', 'home-discounts-empty');
    } else if (route === '/katalog') {
      mountInto('catalog-grid', 'catalog-empty', { detailed: true });
    } else if (route === '/brand') {
      const section = document.getElementById('brand-products');
      if (section) section.hidden = false;
      mountInto('brand-product-grid', 'brand-products-empty', { detailed: true });
    }
  }, { items: STRESS_PRODUCTS, route: routePath });
}

async function checkLayout(page) {
  return page.evaluate(() => {
    const vw = window.innerWidth;
    const isVisible = el => {
      if (!el || el.hidden) return false;
      const s = getComputedStyle(el);
      if (s.display === 'none' || s.visibility === 'hidden' || Number(s.opacity) === 0) return false;
      const r = el.getBoundingClientRect();
      return r.width > 0.5 && r.height > 0.5;
    };

    const failures = [];
    if (document.documentElement.scrollWidth > vw + 1) {
      failures.push(`horizontal overflow: scrollWidth=${document.documentElement.scrollWidth} > ${vw}`);
    }

    const header = document.querySelector('.site-header');
    if (header && isVisible(header)) {
      const hr = header.getBoundingClientRect();
      const cart = document.getElementById('open-cart');
      if (cart && isVisible(cart)) {
        const cr = cart.getBoundingClientRect();
        if (cr.right > hr.right + 1.5 || cr.right > vw + 1.5) {
          failures.push(`header cart clipped: right=${Math.round(cr.right)} > headerRight=${Math.round(hr.right)}`);
        }
      }
    }

    for (const card of document.querySelectorAll('.product-card')) {
      if (!isVisible(card)) continue;
      const body = card.querySelector('.product-body') || card;
      const br = body.getBoundingClientRect();
      const padR = parseFloat(getComputedStyle(body).paddingRight) || 0;
      const btns = [...card.querySelectorAll('.product-actions .button')].filter(isVisible);
      for (const btn of btns) {
        const r = btn.getBoundingClientRect();
        if (r.right > br.right - padR + 1.5) {
          failures.push(`card ${card.dataset.product} btn overflow: right=${Math.round(r.right)} > innerRight=${Math.round(br.right - padR)}`);
        }
        if (btn.scrollWidth > btn.clientWidth + 1.5) {
          failures.push(`card ${card.dataset.product} btn clip: scrollW=${btn.scrollWidth} > clientW=${btn.clientWidth}`);
        }
      }
      if (btns.length === 2) {
        const a = btns[0].getBoundingClientRect();
        const b = btns[1].getBoundingClientRect();
        const ox = Math.min(a.right, b.right) - Math.max(a.left, b.left);
        const oy = Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top);
        if (ox > 1 && oy > 1) failures.push(`card ${card.dataset.product} buttons overlap (${Math.round(ox)}x${Math.round(oy)})`);
      }
    }
    return failures;
  });
}

test('responsive layout prevents overflow and button clipping across Chromium, Firefox, and WebKit', { timeout: 180_000 }, async t => {
  const chatbotCss = await readFile(path.join(repoRoot, 'resources', 'css', 'ai-chatbot.css'), 'utf8');
  const server = createPreviewServer();
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  t.after(() => new Promise(resolve => { server.close(resolve); server.closeAllConnections(); }));
  const base = `http://127.0.0.1:${server.address().port}`;

  const engines = [
    ['chromium', launchChromium],
    ['firefox', () => firefox.launch({ headless: true })],
    ['webkit', () => webkit.launch({ headless: true })],
  ];

  for (const [name, start] of engines) {
    let browser;
    try {
      browser = await start();
    } catch (err) {
      t.diagnostic(`Skipping ${name}: ${err.message.split('\n')[0]}`);
      continue;
    }
    try {
      const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
      await ctx.addInitScript(() => {
        localStorage.setItem('planet_shoes_preferred_branch', 'purwokerto');
        localStorage.setItem('planet-shoes-cookie-consent', JSON.stringify({ essential: true, analytics: false, timestamp: Date.now() }));
      });
      const page = await ctx.newPage();

      for (const route of ROUTES) {
        await page.goto(`${base}${route}`, { waitUntil: 'networkidle' });
        await page.evaluate(() => document.fonts?.ready);
        await mountStressCards(page, route);
        for (const vp of VIEWPORTS) {
          await page.setViewportSize({ width: vp.width, height: vp.height });
          await page.waitForTimeout(35);
          const failures = await checkLayout(page);
          assert.deepEqual(failures, [], `${name} ${route} @ ${vp.label}: ${failures.join('; ')}`);
        }
      }

      // Selectable cart item grid across desktop, tablet, and mobile
      await page.goto(`${base}/keranjang`, { waitUntil: 'networkidle' });
      await page.evaluate(() => document.fonts?.ready);
      await page.evaluate(async () => {
        const { createCartItemRow } = await import('/resources/js/components/cart/CartItem.js');
        const cartPage = document.getElementById('cart-page');
        if (!cartPage) return;
        const layout = document.createElement('div');
        layout.className = 'cart-layout';
        const listCol = document.createElement('section');
        const itemsWrap = document.createElement('div');
        itemsWrap.id = 'page-cart-items';
        const row = createCartItemRow({
          id: 'qa-item',
          key: 'qa-item:42',
          name: 'Ortuseight Catalyst Liberte V3 Special Edition FG Pro',
          brand: 'Ortuseight',
          color: 'Solar Yellow',
          size: '42',
          price: 1299000,
          oldPrice: 1499000,
          quantity: 1,
        }, {
          productUrl: '/produk/ortuseight-catalyst-liberte-v3',
          selectable: true,
          selected: true,
        });
        itemsWrap.append(row);
        listCol.append(itemsWrap);
        const summary = document.createElement('aside');
        summary.className = 'cart-summary';
        summary.innerHTML = '<h2>Ringkasan belanja</h2>';
        layout.append(listCol, summary);
        cartPage.replaceChildren(layout);
      });
      for (const vp of [
        { width: 320, height: 568, label: '320x568' },
        { width: 390, height: 844, label: '390x844' },
        { width: 768, height: 1024, label: '768x1024' },
        { width: 1024, height: 768, label: '1024x768' },
        { width: 1280, height: 800, label: '1280x800' },
      ]) {
        await page.setViewportSize({ width: vp.width, height: vp.height });
        await page.waitForTimeout(35);
        const cartFailures = await page.evaluate(() => {
          const out = [];
          const ci = document.querySelector('.cart-item');
          if (!ci) return ['missing .cart-item'];
          const sel = ci.querySelector('.cart-item-select')?.getBoundingClientRect();
          const info = ci.querySelector('.cart-item-info')?.getBoundingClientRect();
          const price = ci.querySelector('.cart-item-price')?.getBoundingClientRect();
          if (info && info.width < 140) out.push(`.cart-item-info too narrow: ${Math.round(info.width)}px`);
          if (sel && price && Math.abs(price.left - sel.left) < 10 && price.top > sel.bottom) {
            out.push('.cart-item-price wrapped under .cart-item-select');
          }
          const kids = [...ci.children].filter(el => {
            const r = el.getBoundingClientRect();
            return r.width > 0.5 && r.height > 0.5;
          });
          for (let i = 0; i < kids.length; i++) {
            const a = kids[i].getBoundingClientRect();
            for (let j = i + 1; j < kids.length; j++) {
              const b = kids[j].getBoundingClientRect();
              const ox = Math.min(a.right, b.right) - Math.max(a.left, b.left);
              const oy = Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top);
              if (ox > 2 && oy > 2) out.push(`cart-item siblings overlap (${Math.round(ox)}x${Math.round(oy)})`);
            }
          }
          return out;
        });
        assert.deepEqual(cartFailures, [], `${name} /keranjang @ ${vp.label}: ${cartFailures.join('; ')}`);
      }

      // Brand mega-panel stays strictly within viewport bounds at 941x800
      await page.setViewportSize({ width: 941, height: 800 });
      await page.goto(`${base}/`, { waitUntil: 'networkidle' });
      await page.evaluate(() => {
        document.fonts?.ready;
        const bd = document.getElementById('branch-dialog');
        if (bd?.open) bd.close();
      });
      await page.locator('.brand-dropdown > button').first().click();
      await page.waitForTimeout(180);
      const brandRect = await page.evaluate(() => {
        const p = document.getElementById('nav-brands');
        if (!p || p.hidden) return null;
        const r = p.getBoundingClientRect();
        return { left: Math.round(r.left), right: Math.round(r.right), vw: window.innerWidth };
      });
      assert.ok(brandRect, `${name} #nav-brands should open at 941x800`);
      assert.ok(brandRect.left >= 0 && brandRect.right <= brandRect.vw, `${name} #nav-brands clipped @ 941x800: ${JSON.stringify(brandRect)}`);
      await page.keyboard.press('Escape');

      // Cookie banner & chatbot widget collision / panel header clearance checks
      await page.evaluate((css) => {
        const style = document.createElement('style');
        style.textContent = css;
        document.head.append(style);
        const cb = document.getElementById('cookie-banner');
        if (cb) cb.hidden = false;
        const wrap = document.createElement('div');
        wrap.innerHTML = `<div class="chatbot-widget" data-chatbot-widget>
          <section class="chatbot-panel" id="chatbot-panel" role="dialog" hidden>
            <header class="chatbot-panel-head"><strong>Planet AI</strong></header>
            <div class="chatbot-panel-messages"><div class="chatbot-bubble chatbot-bubble-bot">Halo!</div></div>
            <form class="chatbot-panel-form"><input type="text"><button type="submit" class="chatbot-panel-send">➤</button></form>
          </section>
          <div class="chatbot-launcher-row">
            <div class="chatbot-launcher-bubble"><button type="button" class="chatbot-launcher-trigger">Tanya Planet AI!</button></div>
            <button type="button" class="chatbot-fab">AI</button>
          </div>
        </div>`;
        document.body.append(wrap.firstElementChild);
      }, chatbotCss);

      await page.setViewportSize({ width: 1280, height: 800 });
      await page.waitForTimeout(60);
      const desktopOverlap = await page.evaluate(() => {
        const a = document.getElementById('cookie-banner')?.getBoundingClientRect();
        const b = document.querySelector('[data-chatbot-widget]')?.getBoundingClientRect();
        if (!a || !b) return null;
        const ox = Math.min(a.right, b.right) - Math.max(a.left, b.left);
        const oy = Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top);
        return ox > 1 && oy > 1 ? { ox: Math.round(ox), oy: Math.round(oy) } : null;
      });
      assert.equal(desktopOverlap, null, `${name} cookie-banner overlaps chatbot-widget @ 1280x800: ${JSON.stringify(desktopOverlap)}`);

      await page.evaluate(() => {
        const cb = document.getElementById('cookie-banner');
        if (cb) cb.hidden = true;
        const p = document.getElementById('chatbot-panel');
        if (p) p.hidden = false;
      });
      for (const vp of [
        { width: 320, height: 568, label: '320x568' },
        { width: 844, height: 390, label: '844x390' },
      ]) {
        await page.setViewportSize({ width: vp.width, height: vp.height });
        await page.waitForTimeout(60);
        const panelCheck = await page.evaluate(() => {
          const panel = document.getElementById('chatbot-panel')?.getBoundingClientRect();
          const header = document.querySelector('.site-header')?.getBoundingClientRect();
          return {
            top: panel ? Math.round(panel.top) : -1,
            bottom: panel ? Math.round(panel.bottom) : -1,
            headerBottom: header ? Math.round(header.bottom) : -1,
            vh: window.innerHeight,
          };
        });
        assert.ok(panelCheck.top >= 0 && panelCheck.bottom <= panelCheck.vh, `${name} #chatbot-panel out of viewport @ ${vp.label}: ${JSON.stringify(panelCheck)}`);
        assert.ok(panelCheck.top >= panelCheck.headerBottom, `${name} #chatbot-panel overlaps header @ ${vp.label}: ${JSON.stringify(panelCheck)}`);
      }

      await ctx.close();
    } finally {
      await browser.close();
    }
  }
});

test('remaining customer-facing Blade fixtures prevent overflow and clipping across Chromium, Firefox, and WebKit', { timeout: 180_000 }, async t => {
  const manifest = JSON.parse(await readFile(path.join(repoRoot, 'public/build/manifest.json'), 'utf8'));
  const appCss = '/build/' + manifest['resources/css/app.css'].file;
  const profileCss = '/build/' + manifest['resources/css/profile.css'].file;
  const LONG_EMAIL = 'rainer.christian.simanjuntak.purwokerto@planetshoes-indonesia.co.id';
  const LONG_ORDER = 'PS-20261226-SUPERLONGORDER9988';
  const LONG_RESI = 'JP998877665544332211009988';
  const wrap = (bodyAttrs, mainHtml, css = appCss, pre = '') =>
    `<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="${css}"></head><body ${bodyAttrs}>${pre}${mainHtml}</body></html>`;
  const stepper = `<div class="section-one-stepper"><nav class="checkout-stepper"><a class="checkout-step" href="#"><span class="checkout-step-circle">1</span>Keranjang</a><span class="checkout-step-line"></span><span class="checkout-step is-active"><span class="checkout-step-circle">2</span>Pengiriman</span><span class="checkout-step-line"></span><span class="checkout-step"><span class="checkout-step-circle">3</span>Pembayaran</span></nav></div>`;
  const raw404 = (await readFile(path.join(repoRoot, 'resources/views/errors/404.blade.php'), 'utf8')).replace(/@vite\([^)]+\)/g, '');

  const fixtures = {
    '/checkout': wrap('data-page="checkout" class="customer-section-one"', `<main id="main" class="wrap inner-page checkout-page section-one-page"><div class="checkout-layout section-one-checkout-grid"><form class="checkout-form section-one-fields"><input value="Rainer"></form><aside class="cart-summary section-one-checkout-summary"><h2>Pesananmu</h2><div class="checkout-promo-box"><label class="checkout-promo-title">Kode voucher</label><div class="checkout-promo-row"><input value="PLANETSHOES2026DISKON"><button type="button" class="button">Terapkan</button></div></div></aside></div></main>`, appCss, stepper),
    '/checkout-login': wrap('data-page="checkout-login" class="customer-section-one"', `<main id="main" class="section-one-login">${stepper}<section class="wrap checkout-status-card"><h1>Masuk untuk checkout</h1></section></main>`),
    '/order-pending': wrap('data-page="order-status" class="customer-section-one"', `<main id="main" class="wrap inner-page order-status-page section-one-page"><details class="section-one-order-details" open><summary>Detail pesanan ${LONG_ORDER}</summary><section class="order-items"><h2>Produk</h2><div class="order-table-scroll"><table class="admin-table"><thead><tr><th>Produk</th><th>SKU</th><th>Ukuran</th><th>Qty</th><th>Harga</th><th>Total</th></tr></thead><tbody><tr><td>Sepatu Lari Carbon Plate</td><td>MZN-WRP2-BLK-43</td><td>43</td><td>2</td><td>Rp 3.499.000</td><td>Rp 6.998.000</td></tr></tbody></table></div></section></details></main>`),
    '/order-tracking': wrap('data-page="order-status" class="customer-section-one"', `<main id="main" class="wrap inner-page order-status-page section-one-page"><section class="section-one-panel order-tracking-progress"><div class="status-box-head"><div><p class="muted">PESANAN</p><h2>${LONG_ORDER}</h2></div><span class="section-one-badge section-one-badge-accent">Dalam Pengiriman</span></div><div class="order-tracking-notice"><strong>Dalam Pengiriman</strong><br>Pantau riwayat pengiriman untuk informasi terbaru.</div></section></main>`),
    '/verify-email': wrap('class="antialiased account-page" data-page="verify-email"', `<main id="main" class="account-layout"><aside class="account-art"><h2>Akun</h2></aside><section class="account-content"><div class="account-form-shell"><h1>Verifikasi email</h1><p class="account-intro">Kode dikirim ke <strong>${LONG_EMAIL}</strong>.</p><div class="otp-inputs"><input class="otp-digit" value="1"><input class="otp-digit" value="2"><input class="otp-digit" value="3"><input class="otp-digit" value="4"><input class="otp-digit" value="5"><input class="otp-digit" value="6"></div></div></section></main>`),
    '/akun-pesanan': wrap('class="antialiased account-page customer-section-one customer-section-two" data-page="profile"', `<main id="main" class="account-hub"><div class="account-hub-grid"><div class="account-hub-content"><article class="account-order-card"><div class="account-order-head"><div><p class="account-order-number">${LONG_ORDER}</p></div><span class="account-soft-badge">Menunggu Pembayaran</span></div></article></div></div></main>`, profileCss),
    '/akun-alamat': wrap('class="antialiased account-page customer-section-one customer-section-two" data-page="profile"', `<main id="main" class="account-hub"><div class="account-hub-grid"><div class="account-hub-content"><article class="account-address-card"><div class="account-address-head"><h2>Rumah Purwokerto Timur Sangat Panjang Sekali</h2><span class="account-soft-badge">Utama</span></div></article></div></div></main>`, profileCss),
    '/akun-pengaduan': wrap('class="antialiased account-page customer-section-one customer-section-two" data-page="profile"', `<main id="main" class="account-hub"><div class="account-hub-grid"><div class="account-hub-content"><article class="account-ticket-card"><p class="account-ticket-message">Resi JNT9988776655443322110099887766554433221100 belum sampai.</p></article><dialog class="account-ticket-dialog" open><div class="account-ticket-dialog-body"><div class="account-ticket-dialog-head"><div><h2>Salah ukuran</h2></div><span class="account-soft-badge">Draf lokal</span></div><p class="account-ticket-dialog-message">Resi ${LONG_RESI}998877665544</p><div class="account-ticket-dialog-actions"><a href="#" class="account-btn account-btn-outline account-btn-sm">Hubungi via WhatsApp</a><button type="button" class="account-btn account-btn-primary account-btn-sm">Tutup</button></div></div></dialog></div></div></main>`, profileCss),
    '/akun-keluar': wrap('class="antialiased account-page customer-section-one customer-section-two" data-page="profile"', `<main id="main" class="account-hub"><div class="account-hub-grid"><div class="account-hub-content"><div class="account-card account-logout-card"><div class="account-logout-identity"><p class="account-logout-identity-email">${LONG_EMAIL}</p></div></div></div></div></main>`, profileCss),
    '/product': wrap('data-page="product" class="customer-section-one"', `<main id="main" class="wrap inner-page section-one-page"><div class="product-detail-layout"><section class="detail-info"><h1>Mizuno Wave Rebellion Pro 2 Carbon Plate Superlong Edition 2026</h1></section></div></main>`),
    '/ai-chat': wrap('data-page="ai-chat" class="customer-section-one"', `<main id="main" class="wrap inner-page ai-chat-page"><div class="ai-chat-shell"><section class="ai-chat-card"><div class="ai-chat-messages"><article class="ai-chat-msg is-bot"><div class="ai-chat-msg-bubble">https://planetshoes.id/katalog?brand=mizuno&category=sepatu-lari-marathon-carbon-plate-2026</div></article></div></section></div></main>`),
    '/managed-event-fallback': wrap('data-page="event" class="customer-section-one customer-section-two"', `<main id="main" class="wrap inner-page section-two-page editorial-page event-page"><div class="event-detail-layout"><div class="event-visual event-visual-fallback"><h2 class="event-poster-title">Sunday 5K Run Purwokerto 2026</h2></div></div></main>`),
    '/404': raw404,
  };

  const server = http.createServer(async (req, res) => {
    const urlPath = new URL(req.url, 'http://127.0.0.1').pathname;
    if (fixtures[urlPath]) {
      res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
      res.end(fixtures[urlPath]);
      return;
    }
    try {
      const data = await readFile(path.join(repoRoot, 'public', urlPath.replace(/^\/+/, '')));
      res.writeHead(200, { 'Content-Type': urlPath.endsWith('.css') ? 'text/css' : 'application/octet-stream' });
      res.end(data);
    } catch {
      res.writeHead(404);
      res.end('Not found');
    }
  });
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  t.after(() => new Promise(resolve => { server.close(resolve); server.closeAllConnections(); }));
  const base = `http://127.0.0.1:${server.address().port}`;

  const vps = [
    [320, 568], [360, 800], [390, 844], [430, 932],
    [768, 1024], [820, 1180], [941, 800], [1024, 768],
    [1280, 800], [1440, 900], [844, 390],
  ];

  const engines = [
    ['chromium', launchChromium],
    ['firefox', () => firefox.launch({ headless: true })],
    ['webkit', () => webkit.launch({ headless: true })],
  ];

  for (const [name, start] of engines) {
    let browser;
    try { browser = await start(); }
    catch (err) { t.diagnostic(`Skipping ${name}: ${err.message.split('\n')[0]}`); continue; }
    try {
      const page = await browser.newPage();
      for (const route of Object.keys(fixtures)) {
        await page.setViewportSize({ width: 1280, height: 800 });
        await page.goto(`${base}${route}`, { waitUntil: 'load' });
        for (const [w, h] of vps) {
          await page.setViewportSize({ width: w, height: h });
          await page.waitForTimeout(15);
          const fails = await page.evaluate(() => {
            const vw = window.innerWidth;
            const out = [];
            if (document.documentElement.scrollWidth > vw + 1) {
              out.push(`doc overflow: ${document.documentElement.scrollWidth} > ${vw}`);
            }
            for (const el of document.querySelectorAll('main .checkout-promo-box, main .checkout-promo-row, main .checkout-stepper, main .order-tracking-progress, main .account-order-card, main .account-address-card, main .account-ticket-card, main .account-ticket-dialog, main .account-logout-card, main .account-intro, main .event-poster-title')) {
              const s = getComputedStyle(el);
              if (s.display === 'none' || s.visibility === 'hidden') continue;
              if (el.scrollWidth > el.clientWidth + 3 && s.overflowX !== 'auto' && s.overflowX !== 'scroll') {
                out.push(`clip ${el.className}: ${el.scrollWidth} > ${el.clientWidth}`);
              }
            }
            return out;
          });
          assert.deepEqual(fails, [], `${name} fixture ${route} @ ${w}x${h}: ${fails.join('; ')}`);
        }
      }
      await page.close();
    } finally {
      await browser.close();
    }
  }
});
