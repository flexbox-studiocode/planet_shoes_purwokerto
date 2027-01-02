import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright';

const base = process.env.STOREFRONT_QA_URL || 'http://127.0.0.1:8794';
const output = process.env.AUDIT_OUT_DIR;
const product = process.env.STOREFRONT_QA_PRODUCT || 'contoh-sepatu-running-lite';
const voucher = process.env.STOREFRONT_QA_VOUCHER || 'CONTOH10';
assert(['localhost', '127.0.0.1'].includes(new URL(base).hostname));
assert(output, 'Set AUDIT_OUT_DIR to the local QA evidence directory.');
await mkdir(output, { recursive: true });

const browser = await chromium.launch();
const results = [];
const errors = [];

async function go(page, route) {
  const response = await page.goto(base + route, { waitUntil: 'networkidle' });
  assert.equal(response.status(), 200, route);
  const dialog = page.locator('#branch-dialog[open]');
  if (await dialog.isVisible()) await dialog.locator('[data-branch-select="purwokerto"]').first().click();
  await page.evaluate(() => document.fonts.ready);
}

try {
  for (const width of [320, 390, 430, 1280, 1440]) {
    const context = await browser.newContext({ viewport: { width, height: 844 }, reducedMotion: 'reduce' });
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    await go(page, '/');
    await page.locator('#product-grid .product-card').first().waitFor();
    const size = await page.evaluate(() => ({ scrollWidth: document.documentElement.scrollWidth, viewport: innerWidth }));
    assert.equal(size.scrollWidth, size.viewport, 'Viewport overflows');
    const rating = page.locator('#product-grid .product-rating').first();
    await rating.waitFor();
    await rating.scrollIntoViewIfNeeded();
    await rating.locator('img').evaluate(image => image.decode());
    assert.match(await rating.textContent(), /^[1-5]\.\d$/);
    assert.ok(await page.locator('#product-grid .product-sales').count());
    assert.ok(await page.locator('#product-grid .swatches span').count());
    const overlaps = await page.locator('#product-grid .product-card').evaluateAll(cards => cards.some(card => {
      const swatches = card.querySelector('.swatches')?.getBoundingClientRect();
      const metrics = card.querySelector('.product-metrics')?.getBoundingClientRect();
      return swatches && metrics && swatches.left < metrics.right && swatches.right > metrics.left
        && swatches.top < metrics.bottom && swatches.bottom > metrics.top;
    }));
    assert.equal(overlaps, false, 'Color swatches must not cover product metrics');

    const quick = page.locator('#product-grid .product-open').first();
    await quick.click();
    await page.locator('#photo-dialog[open] #photo-preview img').waitFor();
    await page.keyboard.press('Escape');
    assert.equal(await page.locator('#photo-dialog[open]').count(), 0);

    const rail = page.locator('#category-grid');
    const slider = page.locator('#category-scrollbar');
    await rail.scrollIntoViewIfNeeded();
    assert.equal(await rail.locator('a').count(), 23);
    if (width >= 1280) {
      await slider.waitFor({ state: 'visible' });
      const bounds = await slider.boundingBox();
      await slider.click({ position: { x: bounds.width - 4, y: bounds.height / 2 } });
      await page.waitForFunction(() => document.querySelector('#category-grid').scrollLeft > 0);
      await slider.press('Home');
      await page.waitForFunction(() => document.querySelector('#category-grid').scrollLeft < 2);
      await slider.evaluate(element => element.blur());
    } else {
      assert.equal(await slider.isVisible(), false);
      assert.equal(await rail.locator('a:visible').count(), 10);
      await page.locator('.category-directory-link').waitFor();
      await page.locator('[data-hero-branch-link]').click();
      await page.locator('#mobile-nav-dialog[open] [data-mobile-menu-branch-label]').waitFor();
      assert.equal(await page.locator('[data-mobile-menu-branch-label]').evaluate(el => el.closest('details').open), true);
      await page.keyboard.press('Escape');
    }
    await page.locator('#product-grid').scrollIntoViewIfNeeded();
    await page.locator('#product-grid .product-card').first().screenshot({ path: path.join(output, `product-${width}.png`) });
    await page.locator('#kategori').screenshot({ path: path.join(output, `category-${width}.png`) });
    results.push({ width, rating: await rating.textContent(), categoryCount: 23, overflow: 0 });
    await context.close();
  }

  const context = await browser.newContext({ viewport: { width: 390, height: 844 }, reducedMotion: 'reduce' });
  const page = await context.newPage();
  page.on('pageerror', error => errors.push(error.message));
  await go(page, `/produk/${product}`);
  await page.locator('.size-buttons label').filter({ has: page.locator('input:not([disabled])') }).first().click();
  await page.getByRole('button', { name: 'Tambah ke keranjang' }).click();
  await page.waitForURL('**/keranjang');
  await go(page, '/checkout');
  assert.match(await page.locator('.checkout-mode-banner').textContent(), /Belanja sebagai tamu/);
  await page.locator('#promotion-code').fill(voucher);
  await page.locator('#apply-promotion').click();
  await page.waitForFunction(() => document.querySelector('#promotion-message').textContent.includes('diterapkan'));
  assert.notEqual(await page.locator('#checkout-voucher-total').textContent(), '−Rp 0');
  await page.locator('#promotion-code').fill('INVALID');
  assert.equal(await page.locator('#checkout-voucher-total').textContent(), '−Rp 0');
  await page.locator('#apply-promotion').click();
  await page.waitForFunction(() => document.querySelector('#promotion-message').textContent.includes('tidak ditemukan'));
  await page.screenshot({ path: path.join(output, 'guest-checkout.png'), fullPage: true });
  await context.close();
  results.push({ checkout: 'guest voucher preview and invalidation passed' });
  assert.deepEqual(errors, []);
} finally {
  await browser.close();
  await writeFile(path.join(output, 'targeted-results.json'), JSON.stringify({ results, errors }, null, 2));
}
