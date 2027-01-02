import assert from 'node:assert/strict';
import test from 'node:test';
import { chromium } from 'playwright';

const base = new URL(process.env.BRANCH_QA_URL || 'http://127.0.0.1:49325');
assert.ok(['127.0.0.1', 'localhost'].includes(base.hostname), 'Use an isolated Laravel fixture');

test('opening different branches stays stable and a confirmed switch syncs the other tab', { timeout: 60_000 }, async () => {
  const browser = await chromium.launch();
  try {
    const context = await browser.newContext({ viewport: { width: 390, height: 844 }, reducedMotion: 'reduce' });
    await context.route(url => url.origin !== base.origin, route => route.abort());
    await context.addInitScript(() => {
      const storageKey = 'planet_shoes_preferred_branch';
      if (!localStorage.getItem(storageKey)) localStorage.setItem(storageKey, 'purbalingga');
      localStorage.setItem('planet-shoes:cookie-consent', JSON.stringify({ version: 1, analytics: false, savedAt: Date.now() }));
    });

    async function expectBranch(page, branch) {
      await page.waitForFunction(slug => document.documentElement.dataset.serverBranch === slug
        && document.documentElement.dataset.preferredBranch === slug, branch);
    }

    async function openBranch(page, route, branch) {
      const response = await page.goto(new URL(route, base).href);
      assert.equal(response.status(), 200);
      await expectBranch(page, branch);
    }

    const first = await context.newPage();
    await openBranch(first, '/?cabang=purbalingga', 'purbalingga');
    const loads = [];
    first.on('framenavigated', frame => {
      if (frame === first.mainFrame()) loads.push(frame.url());
    });

    const second = await context.newPage();
    await openBranch(second, '/?cabang=purwokerto', 'purwokerto');
    assert.equal(await second.evaluate(() => localStorage.getItem('planet_shoes_preferred_branch')), 'purbalingga');
    assert.deepEqual(loads, []);

    await openBranch(first, '/?cabang=purwokerto&sort=price#main', 'purwokerto');
    loads.length = 0;
    // The selected branch already matches the saved preference. Switching still has to notify other tabs.
    await second.locator('.mobile-header-branch-btn').click();
    await second.locator('#branch-dialog [data-branch-select="purbalingga"]').click();
    await expectBranch(second, 'purbalingga');
    await expectBranch(first, 'purbalingga');
    assert.deepEqual(loads, [new URL('/?cabang=purbalingga&sort=price#main', base).href]);
  } finally {
    await browser.close();
  }
});
