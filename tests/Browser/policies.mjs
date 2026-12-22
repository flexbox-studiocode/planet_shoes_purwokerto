import test from 'node:test';
import assert from 'node:assert/strict';
import http from 'node:http';
import { chromium } from 'playwright';
import { handlePreviewRequest } from '../../scripts/preview.mjs';

test('policy pages and cookie choices work across public navigation', { timeout: 60_000 }, async () => {
  const server = http.createServer((req, res) => handlePreviewRequest(req, res, {
    canonicalUrl: 'https://planetshoes.example.id',
    appEnv: 'production',
    indexable: true,
    ga4Id: 'G-TEST1234',
  }));
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  const origin = 'http://127.0.0.1:' + server.address().port;
  const browser = await chromium.launch({ headless: true });
  try {
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
    await page.addInitScript(() => localStorage.setItem('planet_shoes_preferred_branch', 'purwokerto'));
    let requests = 0;
    await page.route('https://www.googletagmanager.com/**', route => {
      requests++;
      return route.fulfill({ contentType: 'text/javascript', body: '' });
    });
    const paths = [
      '/kebijakan-privasi', '/syarat-dan-ketentuan', '/kebijakan-retur',
      '/kebijakan-pengiriman', '/kebijakan-cookie', '/kebijakan-garansi',
    ];
    for (const path of paths) {
      const response = await page.goto(origin + path);
      assert.equal(response.status(), 200, path);
      await page.locator('.policy-content h1').waitFor();
      assert.equal(await page.locator('.footer-policies a').count(), 6);
      assert.equal(await page.locator('.policy-navigation [aria-current="page"]').count(), 1);
      assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), path);
    }
    await page.locator('#cookie-banner').waitFor({ state: 'visible' });
    assert.equal(requests, 0);
    await page.locator('#cookie-banner [data-cookie-choice="reject"]').click();
    await page.reload();
    await page.locator('#cookie-banner').waitFor({ state: 'hidden' });
    assert.equal(requests, 0);
    await page.locator('.footer-policies [data-cookie-settings]').click();
    await page.locator('#cookie-dialog').waitFor({ state: 'visible' });
    await page.locator('#cookie-analytics').check();
    await Promise.all([
      page.waitForRequest(request => request.url().includes('googletagmanager.com')),
      page.locator('[data-cookie-choice="custom"]').click(),
    ]);
    await page.waitForFunction(() => window.dataLayer?.length > 0);
    assert.equal(requests, 1);
    await page.locator('.footer-policies [data-cookie-settings]').click();
    await page.locator('#cookie-dialog [data-cookie-choice="reject"]').click();
    assert.equal(await page.evaluate(() => window['ga-disable-G-TEST1234']), true);
    await page.reload();
    await page.locator('#cookie-banner').waitFor({ state: 'hidden' });
    assert.equal(requests, 1);
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.evaluate(() => localStorage.setItem('planet-shoes:cookie-consent', JSON.stringify({ version: 1, analytics: true, savedAt: Date.now() - 181 * 24 * 60 * 60 * 1000 })));
    await page.reload();
    await page.locator('#cookie-banner').waitFor({ state: 'visible' });
    assert.equal(requests, 1);
    await Promise.all([
      page.waitForRequest(request => request.url().includes('googletagmanager.com')),
      page.locator('#cookie-banner [data-cookie-choice="accept"]').click(),
    ]);
    assert.equal(requests, 2);
  } finally {
    await browser.close();
    await new Promise(resolve => server.close(resolve));
  }
});
