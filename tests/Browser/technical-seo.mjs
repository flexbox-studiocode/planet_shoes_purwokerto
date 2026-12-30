import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import http from 'node:http';

const { chromium, firefox, webkit } = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');
const base = process.env.STOREFRONT_QA_URL;
const product = process.env.STOREFRONT_QA_PRODUCT;
const output = process.env.STOREFRONT_QA_OUTPUT;
assert(base && product && output, 'Set STOREFRONT_QA_URL, STOREFRONT_QA_PRODUCT and STOREFRONT_QA_OUTPUT.');
assert(['127.0.0.1', 'localhost'].includes(new URL(base).hostname), 'Use an isolated local QA instance.');
await mkdir(output, { recursive: true });
const official = 'https://planetshoes.id';
const fetchLocal = route => new Promise((resolve, reject) => {
  const request = http.get(base + route, { headers: { Host: 'planetshoes.id' } }, response => {
    const chunks = [];
    response.on('data', chunk => chunks.push(chunk));
    response.on('end', () => resolve({ status: response.statusCode, headers: new Headers(response.headers), text: async () => Buffer.concat(chunks).toString('utf8') }));
    response.on('error', reject);
  });
  request.on('error', reject);
});
const report = { crawl: [], browser: [] };
const sitemap = await fetchLocal('/sitemap.xml');
assert.equal(sitemap.status, 200);
assert.equal(sitemap.headers.has('set-cookie'), false, 'Sitemap must be stateless');
const urls = Array.from((await sitemap.text()).matchAll(/<loc>([^<]+)<\/loc>/g), match => match[1].replaceAll('&amp;', '&'));
assert(urls.length > 0);
assert.equal(new Set(urls).size, urls.length);
for (const url of urls) {
  assert(url.startsWith(official + '/'));
  const response = await fetchLocal(url.slice(official.length));
  assert.equal(response.status, 200, url);
  assert(!response.headers.get('x-robots-tag')?.includes('noindex'), url);
  const body = await response.text();
  assert(body.includes(`rel="canonical" href="${url.replaceAll('&', '&amp;')}"`), url);
  assert.match(body, /<meta name="robots" content="index, follow, max-image-preview:large">/, url);
  report.crawl.push({ url, status: response.status, canonical: true });
}
const preview = await fetch(base + '/robots.txt');
assert.match(await preview.text(), /Disallow: \/\n/);
assert.equal(preview.headers.get('x-robots-tag'), 'noindex, nofollow');
for (const [route, status] of [['/masuk', 200], ['/keranjang', 200], ['/katalog?q=sepatu', 200], ['/produk/tidak-ada-seo-qa', 404]]) {
  const response = await fetchLocal(route);
  assert.equal(response.status, status, route);
  assert.match(response.headers.get('x-robots-tag') ?? '', /noindex/, route);
}

const engines = { chromium, firefox, webkit };
for (const name of (process.env.STOREFRONT_QA_ENGINES || 'chromium,firefox,webkit').split(',')) {
  const executablePath = process.env[name.toUpperCase() + '_EXE'];
  const browser = await engines[name].launch({ headless: true, ...(executablePath ? { executablePath } : {}) });
  try {
    // Initial HTML remains useful when JavaScript is unavailable.
    const noJs = await browser.newContext({ javaScriptEnabled: false });
    const coldPage = await noJs.newPage();
    await coldPage.goto(base + '/katalog');
    const productLink = coldPage.locator(`#catalog-grid a[href$="/produk/${product}"]`).first();
    assert(await productLink.isVisible(), 'Catalog product link without JS');
    await coldPage.goto(base + '/produk/' + product);
    assert(await coldPage.locator('#product-page h1').isVisible());
    assert(await coldPage.locator('#product-page .detail-main-image').isVisible());
    const serverProductTitle = await coldPage.title();
    await coldPage.goto(base + '/katalog?category=Sepatu%20Running&utm_source=seo_qa');
    const serverCatalogTitle = await coldPage.title();
    await noJs.close();

    const context = await browser.newContext({ viewport: { width: 390, height: 844 }, reducedMotion: 'reduce' });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.addInitScript(() => {
      window.seoLab = { lcp: null, cls: null };
      if (PerformanceObserver.supportedEntryTypes.includes('largest-contentful-paint')) {
        new PerformanceObserver(list => { window.seoLab.lcp = list.getEntries().at(-1).startTime; }).observe({ type: 'largest-contentful-paint', buffered: true });
      }
      if (PerformanceObserver.supportedEntryTypes.includes('layout-shift')) {
        window.seoLab.cls = 0;
        new PerformanceObserver(list => { for (const entry of list.getEntries()) if (!entry.hadRecentInput) window.seoLab.cls += entry.value; }).observe({ type: 'layout-shift', buffered: true });
      }
    });
    async function go(route) {
      const response = await page.goto(base + route, { waitUntil: 'domcontentloaded' });
      assert.equal(response.status(), 200, route);
      await page.waitForLoadState('networkidle');
      const dialog = page.locator('#branch-dialog');
      await page.waitForFunction(() => Boolean(document.documentElement.dataset.preferredBranch || document.querySelector('#branch-dialog[open]')));
      if (await dialog.isVisible()) {
        await dialog.locator('[data-branch-select="purwokerto"]').first().click();
        await dialog.waitFor({ state: 'hidden' });
      }
      await page.waitForFunction(() => Boolean(document.documentElement.dataset.preferredBranch));
      await page.locator('main').waitFor();
    }
    const widths = (process.env.STOREFRONT_QA_WIDTHS || '320,360,390,430,768,1024,1200,1280,1440,1920').split(',').map(Number);
    for (const width of widths) {
      await page.setViewportSize({ width, height: 844 });
      for (const route of ['/', '/katalog', '/produk/' + product, '/cabang']) {
        await go(route);
        const metrics = await page.evaluate(() => ({ title: document.querySelector('main h1')?.textContent.trim(), width: innerWidth, scrollWidth: document.documentElement.scrollWidth, ...window.seoLab }));
        assert(metrics.scrollWidth <= width + 1, `${name} ${width} ${route} horizontal overflow`);
        if (route.startsWith('/produk/')) {
          assert(await page.locator('#detail-form').isVisible());
          assert.equal(await page.title(), serverProductTitle, 'Product preserves server SEO title');
          assert.equal(await page.locator('.detail-main-image').getAttribute('loading'), 'eager');
        }
        report.browser.push({ engine: name, width, route, ...metrics });
        if (width === 390 || width === 1200) await page.screenshot({ path: path.join(output, `${name}-${width}-${route === '/' ? 'home' : route.split('/')[1]}.png`) });
      }
    }
    await go('/katalog?category=Sepatu%20Running&utm_source=seo_qa');
    assert.equal(await page.title(), serverCatalogTitle, 'Catalog preserves server SEO title');
    assert.equal(new URL(page.url()).searchParams.get('utm_source'), 'seo_qa');
    await page.locator('#catalog-sort').selectOption('low');
    assert.equal(new URL(page.url()).searchParams.get('utm_source'), 'seo_qa');
    assert.equal(new URL(page.url()).searchParams.get('sort'), 'low');
    report.browser.push({ engine: name, interaction: 'preserve SEO title and attribution when sorting', passed: true });
    await page.setViewportSize({ width: 390, height: 844 });
    await go('/katalog');
    await page.locator('#mobile-catalog-filter').click();
    assert(await page.locator('#mobile-filter-dialog #catalog-filters').isVisible());
    await page.locator('#mobile-filter-dialog .section-six-drawer-close').click();
    assert(!await page.locator('#mobile-filter-dialog').isVisible());
    report.browser.push({ engine: name, interaction: 'mobile filter drawer opens and closes', passed: true });
    await page.setViewportSize({ width: 1200, height: 900 });
    await go('/katalog');
    await page.locator(`#catalog-grid a[href$="/produk/${product}"]`).first().press('Enter');
    await page.waitForURL('**/produk/' + product);
    await page.waitForFunction(() => Boolean(document.documentElement.dataset.preferredBranch));
    await page.locator('#detail-form').waitFor();
    const size = page.locator('.size-buttons label').filter({ has: page.locator('input:not([disabled])') }).first();
    if (await size.count()) await size.click();
    const add = page.locator('[data-action="add-to-cart"]');
    assert(await add.isEnabled(), 'Supported variant selected');
    await add.click();
    await page.locator('[data-success-cart-link]').click();
    await page.waitForURL('**/keranjang');
    assert(await page.locator('.cart-item').first().isVisible());
    await page.waitForFunction(() => Boolean(document.documentElement.dataset.preferredBranch));
    await page.reload({ waitUntil: 'networkidle' });
    assert(await page.locator('.cart-item').first().isVisible(), 'Cart persists after reload');
    assert.deepEqual(errors, []);
    report.browser.push({ engine: name, interaction: 'catalog → detail → size → cart → reload', passed: true });
    await context.close();
  } finally {
    await browser.close();
    await writeFile(path.join(output, 'technical-seo-results.json'), JSON.stringify(report, null, 2));
  }
}
console.log(`Verified ${report.crawl.length} sitemap URLs and ${report.browser.length} browser checks.`);
