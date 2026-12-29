import test from 'node:test';
import assert from 'node:assert/strict';
import { chromium, firefox, webkit } from 'playwright';

const base = process.env.GALLERY_QA_URL || 'http://127.0.0.1:8828';
const multiSlug = process.env.GALLERY_MULTI_SLUG || 'contoh-sepatu-voli-pro';
const singleSlug = process.env.GALLERY_SINGLE_SLUG || 'contoh-sepatu-basket-air';

const VIEWPORTS = [
  [360, 800],
  [390, 844],
  [430, 932],
  [768, 1024],
  [1024, 768],
  [1280, 800],
  [1440, 900],
];

for (const engine of [chromium, firefox, webkit]) {
  test(`${engine.name()}: multi-photo gallery slides, swipes, zooms and stays responsive`, { timeout: 120_000 }, async t => {
    const browser = await engine.launch({ headless: true });
    t.after(() => browser.close());
    const context = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    await context.addInitScript(() => {
      localStorage.setItem('planet_shoes_preferred_branch', 'purwokerto');
      localStorage.setItem('planet-shoes:cookie-consent', JSON.stringify({ version: 1, analytics: false, savedAt: Date.now() }));
    });
    const page = await context.newPage();
    const pageErrors = [];
    page.on('pageerror', err => pageErrors.push(err.message));

    await page.goto(`${base}/produk/${multiSlug}`, { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts?.ready);
    await page.locator('.detail-gallery.is-carousel').waitFor({ state: 'visible' });

    // Responsive zero horizontal overflow check across mobile, tablet and desktop
    for (const [width, height] of VIEWPORTS) {
      await page.setViewportSize({ width, height });
      await page.evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))));
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      assert.ok(overflow <= 0, `${engine.name()} overflows by ${overflow}px at ${width}x${height}`);
      if (width <= 760) {
        assert.equal(await page.locator('.detail-gallery-dots').isVisible(), true, `Dots visible at ${width}px`);
      }
    }

    await page.setViewportSize({ width: 1280, height: 800 });
    const counter = page.locator('[data-gallery-counter]');
    assert.equal(await counter.textContent(), '1 / 4');
    assert.equal(await page.locator('[data-gallery-index="0"]').getAttribute('aria-pressed'), 'true');

    // Next & Prev arrow navigation
    await page.locator('[data-gallery-next]').click();
    assert.equal(await counter.textContent(), '2 / 4');
    assert.equal(await page.locator('[data-gallery-index="1"]').getAttribute('aria-pressed'), 'true');
    await page.locator('[data-gallery-prev]').click();
    assert.equal(await counter.textContent(), '1 / 4');

    // Thumbnail click
    await page.locator('[data-gallery-index="2"]').click();
    assert.equal(await counter.textContent(), '3 / 4');
    assert.equal(await page.locator('[data-gallery-index="2"]').getAttribute('aria-pressed'), 'true');

    // Keyboard navigation
    await page.locator('.detail-gallery.is-carousel').focus();
    await page.keyboard.press('ArrowRight');
    assert.equal(await counter.textContent(), '4 / 4');
    await page.keyboard.press('ArrowLeft');
    assert.equal(await counter.textContent(), '3 / 4');
    await page.keyboard.press('Home');
    assert.equal(await counter.textContent(), '1 / 4');
    await page.keyboard.press('End');
    assert.equal(await counter.textContent(), '4 / 4');
    await page.keyboard.press('Home');
    assert.equal(await counter.textContent(), '1 / 4');

    // Pointer drag / swipe gesture on main stage
    const box = await page.locator('.detail-gallery.is-carousel').boundingBox();
    await page.mouse.move(box.x + box.width * 0.72, box.y + box.height * 0.5);
    await page.mouse.down();
    await page.mouse.move(box.x + box.width * 0.28, box.y + box.height * 0.5, { steps: 6 });
    await page.mouse.up();
    assert.equal(await counter.textContent(), '2 / 4');

    // Lightbox zoom opens active photo, navigates, closes with Escape
    await page.locator('[data-gallery-view="zoom"]').click();
    await page.locator('#photo-dialog[open]').waitFor({ state: 'visible' });
    assert.equal(await page.locator('.photo-lightbox-counter').textContent(), '2 / 4');
    await page.locator('.photo-lightbox-nav.is-next').click();
    assert.equal(await page.locator('.photo-lightbox-counter').textContent(), '3 / 4');
    await page.keyboard.press('Escape');
    assert.equal(await page.locator('#photo-dialog[open]').count(), 0);

    // Single-photo fallback hides arrows & counter
    await page.goto(`${base}/produk/${singleSlug}`, { waitUntil: 'networkidle' });
    await page.locator('.detail-gallery').waitFor({ state: 'visible' });
    assert.equal(await page.locator('[data-gallery-prev]').count(), 0);
    assert.equal(await page.locator('[data-gallery-next]').count(), 0);
    assert.equal(await page.locator('[data-gallery-counter]').count(), 0);
    assert.equal(await page.locator('[data-gallery-view="front"]').count(), 1);

    assert.deepEqual(pageErrors, []);
    await context.close();
  });
}
