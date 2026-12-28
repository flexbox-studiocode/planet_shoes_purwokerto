import test from 'node:test';
import assert from 'node:assert/strict';
import { once } from 'node:events';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';
import { chromium, firefox, webkit } from 'playwright';
import { createPreviewServer } from '../../scripts/preview.mjs';

const storageKey = 'planet_shoes_preferred_branch';

test('sporty branch picker is mandatory, responsive, and persists both choices', { timeout: 60_000 }, async t => {
  const server = createPreviewServer();
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  t.after(() => new Promise(resolve => { server.close(resolve); server.closeAllConnections(); }));
  const base = `http://127.0.0.1:${server.address().port}`;
  const engine = process.env.BRANCH_PICKER_QA_ENGINE || 'chromium';
  const launcher = { chromium, firefox, webkit }[engine];
  assert.ok(launcher, `Unknown browser: ${engine}`);
  const browser = await launcher.launch();
  t.after(() => browser.close());
  const output = process.env.BRANCH_PICKER_QA_OUTPUT;
  if (output) await mkdir(output, { recursive: true });

  for (const width of [320, 390, 768, 1440]) {
    const mobile = width <= 390;
    const context = await browser.newContext({
      viewport: { width, height: mobile ? 640 : 900 },
      hasTouch: mobile,
      reducedMotion: width === 320 ? 'reduce' : 'no-preference',
    });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));

    // Old session dismissal must not bypass the required choice.
    await page.addInitScript(() => {
      sessionStorage.setItem('planet_shoes_branch_modal_dismissed', '1');
      if (innerWidth === 768) localStorage.setItem('planet-shoes:language', 'en');
    });
    await page.goto(base + (width === 768 ? '/katalog' : '/'));
    const dialog = page.locator('#branch-dialog');
    await dialog.waitFor({ state: 'visible' });
    await page.evaluate(() => document.fonts.ready);
    await dialog.evaluate(el => Promise.all(el.getAnimations({ subtree: true }).map(animation => animation.finished)));
    assert.equal(await dialog.locator('button').count(), 2);
    assert.equal(await dialog.locator('a').count(), 0);
    assert.equal(await page.locator('html').evaluate(el => el.classList.contains('has-modal-open')), true);
    const layout = await dialog.evaluate(el => {
      const frame = el.getBoundingClientRect();
      const options = [...el.querySelectorAll('button')].map(button => button.getBoundingClientRect());
      return {
        fits: frame.left >= 0 && frame.right <= innerWidth && frame.top >= 0 && frame.bottom <= innerHeight,
        columns: new Set(options.map(option => option.left)).size,
        optionsFit: options.every(option => option.left >= frame.left && option.right <= frame.right && option.bottom <= innerHeight && option.height >= 44),
        animation: getComputedStyle(el).animationName,
      };
    });
    await dialog.locator('.branch-dialog-shoe').evaluate(img => img.decode());
    assert.equal(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth), true);
    assert.equal(layout.fits, true, `frame at ${width}px`);
    assert.equal(layout.optionsFit, true, `options at ${width}px`);
    assert.equal(layout.columns, mobile ? 1 : 2);
    assert.equal(layout.animation, width === 320 ? 'none' : 'branch-frame-enter');

    if (width === 768) {
      assert.equal(await dialog.locator('h2').textContent(), 'Choose a store');
      assert.equal(await dialog.locator('.branch-option-area').first().textContent(), 'Banyumas Regency');
    }
    if (output) await page.screenshot({ path: path.join(output, `branch-picker-${width}.png`), animations: 'disabled' });
    await page.keyboard.press('Escape');
    assert.equal(await dialog.isVisible(), true, 'Escape must keep selection open');
    await page.mouse.click(4, 4);
    assert.equal(await dialog.isVisible(), true, 'Backdrop click must keep selection open');
    await page.keyboard.press('Tab');
    assert.equal(await dialog.evaluate(el => el.contains(document.activeElement)), true, 'Focus remains inside required dialog');

    const choice = width === 390 ? 'purbalingga' : 'purwokerto';
    const button = dialog.locator(`[data-branch-select="${choice}"]`);
    if (mobile) await button.tap();
    else {
      await button.focus();
      await page.keyboard.press('Enter');
    }
    await dialog.waitFor({ state: 'hidden' });
    await page.waitForFunction(() => !document.documentElement.classList.contains('has-modal-open'));
    assert.equal(await page.evaluate(key => localStorage.getItem(key), storageKey), choice);
    assert.equal(await page.locator('html').getAttribute('data-preferred-branch'), choice);
    await page.reload();
    await page.waitForLoadState('networkidle');
    assert.equal(await dialog.isVisible(), false, 'Saved branch bypasses initial picker');

    if (width === 390) {
      const mobileBranchBtn = page.locator('[data-mobile-header-branch] [data-branch-open]');
      await mobileBranchBtn.waitFor({ state: 'visible' });
      await mobileBranchBtn.tap();
      await dialog.waitFor({ state: 'visible' });
      assert.equal(await dialog.locator('[data-branch-select="purbalingga"]').getAttribute('aria-pressed'), 'true');
      await page.keyboard.press('Escape');
      assert.equal(await dialog.isVisible(), true);
      await dialog.locator('[data-branch-select="purwokerto"]').tap();
      await dialog.waitFor({ state: 'hidden' });
      assert.equal(await page.evaluate(key => localStorage.getItem(key), storageKey), 'purwokerto');
    }

    if (width === 1440) {
      await page.locator('[aria-controls="nav-branches"]').click();
      await page.locator('#nav-branches').waitFor({ state: 'visible' });
      assert.equal(await page.locator('#nav-branches [data-branch-open]').count(), 0);
      await Promise.all([
        page.waitForURL(/\/cabang#purbalingga$/),
        page.locator('#nav-branches [data-branch-link="purbalingga"]').click(),
      ]);
      await page.waitForLoadState('domcontentloaded');
      assert.equal(await page.evaluate(key => localStorage.getItem(key), storageKey), 'purbalingga');
    }
    assert.deepEqual(errors, []);
    await context.close();
  }
});
