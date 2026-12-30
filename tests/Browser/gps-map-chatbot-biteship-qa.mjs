import http from 'node:http';
import { chromium } from 'playwright';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
const outDir = path.join(root, 'docs/QA/gps-chatbot-biteship-evidence');
const BASE = process.env.QA_BASE_URL || 'http://feature-brand-address-map-instant-delivery.planet_shoes_purwokerto.test';
const EMAIL = process.env.QA_CUSTOMER_EMAIL || 'qa-browser-map@planet-shoes.test';
const PASSWORD = process.env.QA_CUSTOMER_PASSWORD || 'Password!123';

await mkdir(outDir, { recursive: true });

const results = [];
function record(name, ok, detail = '') {
  results.push({ name, ok, detail });
  console.log(`${ok ? 'PASS' : 'FAIL'} | ${name}${detail ? ' — ' + detail : ''}`);
}

/**
 * Tiny loopback proxy to the Lerd worktree host so Chromium treats the origin
 * as a native W3C secure context (127.0.0.1) without disabling any browser
 * security flags.
 */
function startLoopbackProxy(targetBaseUrl) {
  const target = new URL(targetBaseUrl);
  return new Promise((resolve, reject) => {
    const server = http.createServer((req, res) => {
      const headers = { ...req.headers, host: target.host };
      const localOrigin = `http://127.0.0.1:${server.address().port}`;
      if (headers.origin) headers.origin = headers.origin.replace(localOrigin, target.origin);
      if (headers.referer) headers.referer = headers.referer.replace(localOrigin, target.origin);
      delete headers['accept-encoding'];
      const proxyReq = http.request(
        {
          hostname: target.hostname,
          port: target.port || 80,
          path: req.url,
          method: req.method,
          headers,
        },
        proxyRes => {
          const outHeaders = { ...proxyRes.headers };
          if (outHeaders.location) {
            outHeaders.location = outHeaders.location.replace(target.origin, localOrigin);
          }
          if (Array.isArray(outHeaders['set-cookie'])) {
            outHeaders['set-cookie'] = outHeaders['set-cookie'].map(c => c.replace(/;\s*Domain=[^;]+/ig, ''));
          }
          const ct = String(outHeaders['content-type'] || '');
          if (ct.includes('text/html') || ct.includes('application/json')) {
            const chunks = [];
            proxyRes.on('data', chunk => chunks.push(chunk));
            proxyRes.on('end', () => {
              const body = Buffer.concat(chunks)
                .toString('utf8')
                .replaceAll(target.origin, localOrigin)
                .replaceAll(target.origin.replaceAll('/', '\\/'), localOrigin.replaceAll('/', '\\/'));
              delete outHeaders['content-length'];
              res.writeHead(proxyRes.statusCode || 502, outHeaders);
              res.end(body);
            });
            return;
          }
          res.writeHead(proxyRes.statusCode || 502, outHeaders);
          proxyRes.pipe(res);
        },
      );
      proxyReq.on('error', err => {
        res.writeHead(502);
        res.end(String(err));
      });
      req.pipe(proxyReq);
    });
    server.on('error', reject);
    server.listen(0, '127.0.0.1', () => {
      resolve({ server, url: `http://127.0.0.1:${server.address().port}` });
    });
  });
}

async function loginCustomer(page, baseUrl) {
  await page.goto(`${baseUrl}/masuk`, { waitUntil: 'networkidle' });
  await page.evaluate(() => localStorage.setItem('planet_shoes_preferred_branch', 'purwokerto'));
  await page.reload({ waitUntil: 'networkidle' });
  await page.fill('[data-account-form="login"] input[name="email"]', EMAIL);
  await page.fill('[data-account-form="login"] input[name="password"]', PASSWORD);
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.click('[data-account-form="login"] button[type="submit"]'),
  ]);
  await page.goto(`${baseUrl}/akun#alamat`, { waitUntil: 'networkidle' });
  await page.waitForSelector('[data-account-panel="alamat"]:not([hidden])');
  await page.waitForSelector('[data-address-list-state="ready"]');
  const addBtn = page.locator('[data-address-add]');
  if (await addBtn.isVisible()) {
    await addBtn.click();
  }
  await page.waitForSelector('#addr-map-btn', { state: 'visible' });
}

const proxy = await startLoopbackProxy(BASE);
const browser = await chromium.launch({ headless: true });

try {
  // 1. Desktop matrix directly on Lerd .test domain: 4 viewports + 100/125/150% zoom
  const desktopCases = [
    { width: 1280, height: 720, scale: 1, shot: 'desktop-map-1280x720.png' },
    { width: 1366, height: 768, scale: 1.25, shot: null },
    { width: 1440, height: 900, scale: 1.5, shot: null },
    { width: 1920, height: 1080, scale: 1, shot: null },
  ];

  for (const spec of desktopCases) {
    const ctx = await browser.newContext({
      viewport: { width: spec.width, height: spec.height },
      deviceScaleFactor: spec.scale,
    });
    const page = await ctx.newPage();

    const tileResponses = [];
    const osmRequests = [];
    const consoleErrors = [];
    const pageErrors = [];

    page.on('request', req => {
      if (req.url().includes('tile.openstreetmap.org')) osmRequests.push(req.url());
    });
    page.on('response', res => {
      const url = res.url();
      if (url.includes('arcgisonline.com') || url.includes('/peta/tile/')) {
        tileResponses.push({ url, status: res.status() });
      }
    });
    page.on('console', msg => {
      if (msg.type() === 'error') consoleErrors.push(msg.text());
    });
    page.on('pageerror', err => pageErrors.push(err.message));

    await loginCustomer(page, BASE);
    await page.click('#addr-map-btn');
    await page.waitForSelector('#ps-map-picker-dialog[open]');
    await page.waitForSelector('#ps-map-picker-dialog .leaflet-container');
    await page.waitForFunction(
      () => document.querySelectorAll('#ps-map-picker-dialog img.leaflet-tile-loaded').length >= 1,
      null,
      { timeout: 15000 },
    );
    await page.waitForTimeout(500);

    const metrics = await page.evaluate(() => {
      const container = document.querySelector('#ps-map-picker-dialog .leaflet-container');
      const tiles = [...document.querySelectorAll('#ps-map-picker-dialog img.leaflet-tile-loaded')];
      const loadedReal = tiles.filter(img => img.complete && img.naturalWidth > 0).length;
      const rect = container ? container.getBoundingClientRect() : { width: 0, height: 0 };
      return {
        width: Math.round(rect.width),
        height: Math.round(rect.height),
        loadedReal,
        overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth,
      };
    });

    const has403 = tileResponses.some(t => t.status === 403);
    const okTiles = tileResponses.filter(t => t.status === 200).length;

    if (spec.shot) {
      await page.screenshot({ path: path.join(outDir, spec.shot) });
    }

    // Close & reopen modal to verify zero "Map container is already initialized" errors
    await page.click('#ps-map-picker-dialog [data-map-cancel]');
    await page.waitForTimeout(150);
    await page.click('#addr-map-btn');
    await page.waitForSelector('#ps-map-picker-dialog[open]');
    await page.waitForTimeout(300);
    await page.click('#ps-map-picker-dialog [data-map-cancel]');

    const initErrors = [...consoleErrors, ...pageErrors].filter(e => /already initialized/i.test(e));

    record(
      `Desktop ${spec.width}x${spec.height} (${Math.round(spec.scale * 100)}% zoom) Leaflet tiles & lifecycle`,
      okTiles > 0 && metrics.loadedReal > 0 && !has403 && osmRequests.length === 0 && initErrors.length === 0 && metrics.height >= 240 && !metrics.overflow,
      `200-tiles=${okTiles}, rendered=${metrics.loadedReal}, 403=${has403}, osm=${osmRequests.length}, size=${metrics.width}x${metrics.height}, initErr=${initErrors.length}`,
    );

    if (spec.shot) {
      // Verify insecure HTTP .test domain shows clear HTTPS guidance after consent
      await page.click('#addr-gps-btn');
      await page.waitForSelector('#ps-gps-permission-dialog[open]');
      await page.click('#ps-gps-permission-dialog [data-gps-allow]');
      await page.waitForSelector('#addr-gps-status:not([hidden])');
      const insecureMsg = await page.textContent('#addr-gps-status');
      record(
        'HTTP .test domain surfaces explicit HTTPS requirement without breaking form',
        Boolean(insecureMsg && insecureMsg.includes('HTTPS')),
        insecureMsg || '',
      );
    }

    await ctx.close();
  }

  // 2. Secure-context (127.0.0.1 loopback proxy) GPS Permission Explainer + Geolocation + Confirmation + Tile 403 Fallback
  const secCtx = await browser.newContext({
    viewport: { width: 1280, height: 720 },
    permissions: ['geolocation'],
    geolocation: { latitude: -7.42012, longitude: 109.24512, accuracy: 22 },
  });
  const secPage = await secCtx.newPage();
  await loginCustomer(secPage, proxy.url);

  // 2a. Explainer & Cancel
  await secPage.click('#addr-gps-btn');
  await secPage.waitForSelector('#ps-gps-permission-dialog[open]');
  await secPage.waitForTimeout(350);
  const explainerText = await secPage.textContent('#ps-gps-consent-desc');
  await secPage.screenshot({ path: path.join(outDir, 'gps-permission-explainer.png') });
  await secPage.click('#ps-gps-permission-dialog [data-gps-cancel]');
  const latAfterCancel = await secPage.inputValue('#addr-latitude');
  record(
    'GPS permission explainer displays required Indonesian text & Cancel skips write',
    Boolean(explainerText?.includes('Planet Shoes meminta izin lokasi')) && latAfterCancel === '',
    `latAfterCancel="${latAfterCancel}"`,
  );

  // 2b. Approve consent → GPS locates → Map opens → coords NOT written until Konfirmasi Lokasi
  await secPage.click('#addr-gps-btn');
  await secPage.waitForSelector('#ps-gps-permission-dialog[open]');
  await secPage.click('#ps-gps-permission-dialog [data-gps-allow]');
  await secPage.waitForSelector('#ps-map-picker-dialog[open]');
  const latBeforeConfirm = await secPage.inputValue('#addr-latitude');
  const modalLat = await secPage.inputValue('#ps-map-lat');
  await secPage.click('#ps-map-picker-dialog [data-map-confirm]');
  const latAfterConfirm = await secPage.inputValue('#addr-latitude');
  const lngAfterConfirm = await secPage.inputValue('#addr-longitude');
  record(
    'Secure-context GPS requires Konfirmasi Lokasi before updating form inputs',
    latBeforeConfirm === '' && modalLat.startsWith('-7.4201') && latAfterConfirm.startsWith('-7.4201') && lngAfterConfirm.startsWith('109.2451'),
    `before="${latBeforeConfirm}", modal="${modalLat}", after="${latAfterConfirm},${lngAfterConfirm}"`,
  );
  await secCtx.close();

  // 2c. Tile 403 error fallback UI keeps manual coordinate input working
  const failCtx = await browser.newContext({ viewport: { width: 1280, height: 720 } });
  const failPage = await failCtx.newPage();
  await failPage.route('**/*arcgisonline.com*/**', route => route.fulfill({ status: 403, body: 'Forbidden' }));
  await loginCustomer(failPage, BASE);
  await failPage.click('#addr-map-btn');
  await failPage.waitForSelector('#ps-map-picker-dialog[open]');
  await failPage.waitForSelector('#ps-map-picker-dialog [data-map-tile-fallback]:not([hidden])', { timeout: 10000 });
  await failPage.fill('#ps-map-lat', '-7.41700');
  await failPage.fill('#ps-map-lng', '109.24400');
  await failPage.click('#ps-map-picker-dialog [data-map-confirm]');
  const manualLat = await failPage.inputValue('#addr-latitude');
  record(
    'Tile 403 failure shows informative fallback UI while manual coordinate entry still works',
    manualLat.startsWith('-7.417'),
    `manualLat="${manualLat}"`,
  );
  await failCtx.close();

  // 3. Mobile viewport (390x844) QA on Lerd .test domain
  const mobCtx = await browser.newContext({
    viewport: { width: 390, height: 844 },
    isMobile: true,
    hasTouch: true,
  });
  const mobPage = await mobCtx.newPage();
  const mobTiles = [];
  const mobOsm = [];
  mobPage.on('request', req => {
    if (req.url().includes('tile.openstreetmap.org')) mobOsm.push(req.url());
  });
  mobPage.on('response', res => {
    if (res.url().includes('arcgisonline.com') || res.url().includes('/peta/tile/')) {
      mobTiles.push(res.status());
    }
  });

  await loginCustomer(mobPage, BASE);
  await mobPage.click('#addr-map-btn');
  await mobPage.waitForSelector('#ps-map-picker-dialog[open]');
  await mobPage.waitForFunction(
    () => document.querySelectorAll('#ps-map-picker-dialog img.leaflet-tile-loaded').length >= 1,
    null,
    { timeout: 15000 },
  );
  await mobPage.waitForTimeout(500);
  await mobPage.screenshot({ path: path.join(outDir, 'mobile-map-390x844.png') });

  const mobMetrics = await mobPage.evaluate(() => ({
    loadedReal: [...document.querySelectorAll('#ps-map-picker-dialog img.leaflet-tile-loaded')]
      .filter(img => img.complete && img.naturalWidth > 0).length,
    overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth,
  }));

  record(
    'Mobile 390x844 Leaflet map loads tiles cleanly without 403 or horizontal overflow',
    mobTiles.filter(s => s === 200).length > 0 && !mobTiles.includes(403) && mobOsm.length === 0 && mobMetrics.loadedReal > 0 && !mobMetrics.overflow,
    `200-tiles=${mobTiles.filter(s => s === 200).length}, rendered=${mobMetrics.loadedReal}, overflow=${mobMetrics.overflow}`,
  );
  await mobCtx.close();
} finally {
  await browser.close();
  proxy.server.close();
}

const failed = results.filter(r => !r.ok);
console.log(`\nSummary: ${results.length - failed.length}/${results.length} passed.`);
if (failed.length > 0) {
  process.exit(1);
}
