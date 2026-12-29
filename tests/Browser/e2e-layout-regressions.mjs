import assert from 'node:assert/strict';
import test from 'node:test';
import { chromium, firefox, webkit } from 'playwright';

const base = process.env.ADMIN_QA_URL;
const email = process.env.ADMIN_QA_EMAIL;
const password = process.env.ADMIN_QA_PASSWORD;
const local = base && ['127.0.0.1', 'localhost'].includes(new URL(base).hostname);
assert.ok(local && email && password, 'Use the local admin-sidebar QA environment and isolated fixtures.');

async function checkWidths(page, widths) {
  for (const width of widths) {
    for (const ratio of [1.6, 0.625]) {
      const height = Math.round(width * ratio);
      await page.setViewportSize({ width, height });
      const overflow = await page.evaluate(async () => {
        await document.fonts.ready;
        await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        return document.documentElement.scrollWidth - window.innerWidth;
      });
      assert.ok(overflow <= 0, `${page.url()} at ${width}x${height} overflows by ${overflow}px`);
    }
  }
}

for (const engine of [chromium, firefox, webkit]) {
  test(`${engine.name()} storefront and admin layout regressions`, { timeout: 120_000 }, async t => {
    const browser = await engine.launch();
    t.after(() => browser.close());
    const page = await browser.newPage({ reducedMotion: 'reduce', viewport: { width: 360, height: 576 } });
    await page.addInitScript(() => {
      localStorage.setItem('planet_shoes_preferred_branch', 'purwokerto');
      localStorage.setItem('planet-shoes:cookie-consent', JSON.stringify({ version: 1, analytics: false, savedAt: Date.now() }));
    });

    // A failed webfont must not push the quote outside the document.
    const noFonts = route => route.abort();
    const fonts = /\.(woff2?|ttf)$/;
    await page.route(fonts, noFonts);
    await page.goto(base + '/tentang');
    await page.locator('.about-statement-row').first().scrollIntoViewIfNeeded();
    await checkWidths(page, [360, 390, 430]);
    await page.unroute(fonts, noFonts);

    // Only mock availability. Opening the panel must not contact an external AI provider.
    await page.route('**/chatbot/status', route => route.fulfill({ json: { enabled: true, popup_enabled: true } }));
    await page.setViewportSize({ width: 320, height: 568 });
    const ready = page.waitForResponse(response => new URL(response.url()).pathname === '/chatbot/status');
    await page.goto(base + '/');
    await ready;
    await page.locator('[data-chatbot-toggle]').click();
    const panel = page.locator('#chatbot-panel');
    await panel.waitFor({ state: 'visible' });
    await page.locator('#chatbot-panel:not(.is-offline)').waitFor();
    for (const [width, height] of [[320, 568], [360, 576], [390, 624], [768, 480], [844, 390], [1280, 800]]) {
      await page.setViewportSize({ width, height });
      await panel.evaluate(el => Promise.all(el.getAnimations().map(animation => animation.finished)));
      const header = await page.locator('.site-header').boundingBox();
      const box = await panel.boundingBox();
      assert.ok(box.y >= header.y + header.height, `Panel covers header at ${width}x${height}`);
      assert.ok(box.y + box.height <= height && box.x >= 0 && box.x + box.width <= width);
    }
    await page.keyboard.press('Escape');
    await panel.waitFor({ state: 'hidden' });

    await page.goto(base + '/admin/login');
    await page.fill('#email', email);
    await page.fill('#password', password);
    await page.getByRole('button', { name: 'Masuk sebagai admin' }).click();
    await page.waitForURL(base + '/admin');
    await page.goto(base + '/admin/complaints');
    await page.locator('.admin-table-scroll .admin-table').waitFor();
    await checkWidths(page, [360, 390, 430, 768, 1024, 1280, 1440, 1920]);
    const reviewsLink = page.locator('main a[href$="/admin/reviews"]');
    await reviewsLink.waitFor();
    await reviewsLink.click();
    await page.waitForURL(base + '/admin/reviews');
    await checkWidths(page, [360, 390, 430, 768, 1024, 1280, 1440, 1920]);
    await page.goto(base + '/admin/members');
    const gift = page.locator('main a[href$="/admin/members/accessories"]');
    await gift.waitFor();
    await checkWidths(page, [360, 390, 430, 768, 1024, 1280, 1440, 1920]);
    await gift.click();
    await page.waitForURL(base + '/admin/members/accessories');
    await page.getByRole('heading', { name: 'Hadiah aksesoris member' }).waitFor();
  });
}
