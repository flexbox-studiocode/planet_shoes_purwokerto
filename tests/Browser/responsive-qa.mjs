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
