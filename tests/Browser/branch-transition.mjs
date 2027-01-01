import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright';

const base = new URL(process.env.BRANCH_QA_URL || 'http://127.0.0.1:49325');
assert.ok(['127.0.0.1', 'localhost'].includes(base.hostname), 'Use an isolated Laravel fixture');
const output = process.env.BRANCH_QA_OUT;
if (output) await mkdir(output, { recursive: true });
const browser = await chromium.launch();
const pur = 'purwokerto';
const pbg = 'purbalingga';
const modal = '#branch-transition-overlay[open]';
const button = '[data-branch-transition-skip]';
const chat = '[data-chatbot-widget]';
const notice = '.branch-notice[data-placed] .branch-notice-text';

async function fixture(viewport, options = {}) {
  const mobile = viewport.width <= 760 || viewport.height < 500;
  const context = await browser.newContext({
    viewport, isMobile: mobile, hasTouch: mobile, reducedMotion: 'reduce', ...options,
  });
  await context.addInitScript(() => {
    localStorage.setItem('planet-shoes:cookie-consent', JSON.stringify({ version: 1, analytics: false, savedAt: Date.now() }));
  });
  await context.addInitScript(branch => {
    if (!localStorage.getItem('planet_shoes_preferred_branch')) localStorage.setItem('planet_shoes_preferred_branch', branch);
  }, pur);
  return context;
}

async function visit(page, route = '/') {
  const response = await page.goto(new URL(route, base).href);
  assert.equal(response.status(), 200);
  await page.waitForFunction(() => document.documentElement.dataset.preferredBranch);
  await page.evaluate(() => document.fonts.ready);
}

async function select(page, branch) {
  const mobileTrigger = page.locator('.mobile-header-branch-btn');
  if (await mobileTrigger.isVisible()) {
    await mobileTrigger.click();
    await page.locator(`#branch-dialog[open] [data-branch-select="${branch}"]`).click();
  } else {
    const desktopTrigger = page.locator('.nav-branch-trigger');
    if (!(await desktopTrigger.isVisible())) await page.locator('.navigation summary').click();
    await desktopTrigger.click();
    await page.locator(`#nav-branches [data-branch-link="${branch}"]`).click();
  }
}

async function expectBranch(page, branch) {
  await page.waitForURL(url => url.searchParams.get('cabang') === branch, { waitUntil: 'domcontentloaded' });
  await page.waitForFunction(expected => document.documentElement.dataset.serverBranch === expected
    && document.documentElement.dataset.preferredBranch === expected, branch);
  assert.equal(await page.locator(modal).count(), 0);
  assert.equal(await page.locator('#branch-dialog[open]').count(), 0);
}

async function expectNotice(page, text) {
  const toast = page.locator(notice);
  await toast.waitFor({ timeout: 6500 }).catch(async error => {
    const evidence = await page.evaluate(() => ({
      url: location.href,
      pendingNotice: sessionStorage.getItem('planet_shoes_branch_switched_notice'),
      status: document.querySelector('.branch-notice')?.outerHTML,
      overlays: [...document.querySelectorAll('dialog[open], .header-search:not([hidden])')].map(el => el.id),
      viewport: [innerWidth, innerHeight, visualViewport.width, visualViewport.height],
    }));
    throw new Error(JSON.stringify(evidence), { cause: error });
  });
  assert.match(await toast.textContent(), text);
  const layout = await toast.evaluate(el => {
    const r = el.getBoundingClientRect();
    const obstacles = [...document.querySelectorAll('.site-header, .nav-panel, .chatbot-widget, .chatbot-panel, .chatbot-launcher-bubble, .ps-notif-toast')];
    return {
      top: r.top, bottom: r.bottom,
      gap: obstacles.filter(node => node.getClientRects().length && getComputedStyle(node).visibility === 'visible')
        .filter(node => {
          const obstacle = node.getBoundingClientRect();
          return r.left < obstacle.right && r.right > obstacle.left && r.top < obstacle.bottom && r.bottom > obstacle.top;
        }).map(node => node.className),
      viewport: document.documentElement.clientHeight,
      overflow: document.documentElement.scrollWidth > innerWidth,
      clickThrough: getComputedStyle(el).pointerEvents === 'none',
    };
  });
  assert.deepEqual(layout.gap, []);
  assert.ok(layout.top >= 0 && layout.bottom <= layout.viewport, JSON.stringify(layout));
  assert.equal(layout.overflow, false);
  assert.equal(layout.clickThrough, true);
  return layout;
}

async function capture(page, file) {
  if (output) await page.screenshot({ path: path.join(output, file) });
}

async function selectWithJourney(page, branch) {
  // Hold only the test request so fast local responses cannot hide the route before inspection.
  let release;
  const gate = new Promise(resolve => { release = resolve; });
  await page.route('**/pilih-cabang', async route => {
    await gate;
    await route.continue();
  }, { times: 1 });
  try {
    await select(page, branch);
    const overlay = page.locator(modal);
    await overlay.waitFor();
    assert.equal(await overlay.getAttribute('data-destination'), branch);
    assert.equal((await overlay.locator('h2').textContent()).toLowerCase(), branch);
    const geometry = await overlay.evaluate(dialog => {
      const rect = selector => dialog.querySelector(selector).getBoundingClientRect();
      const marker = dialog.querySelector('.branch-marker');
      const run = marker.getAnimations().find(animation => animation.animationName === 'branch-run');
      run.pause();
      run.currentTime = 0;
      const start = rect('.branch-marker').x;
      run.currentTime = 740;
      const delta = rect('.branch-marker').x - start;
      return {
        delta,
        fits: dialog.scrollWidth <= dialog.clientWidth && dialog.scrollHeight <= dialog.clientHeight,
        spaced: rect('.branch-east').top > rect('.branch-journey-head').bottom
          && rect('.branch-west').bottom < rect('.branch-destination').top
          && rect('h2').bottom < rect('.branch-journey-foot').top,
      };
    });
    assert.ok(branch === pbg ? geometry.delta > 0 : geometry.delta < 0, JSON.stringify(geometry));
    assert.ok(geometry.fits && geometry.spaced, JSON.stringify(geometry));
  } finally {
    release();
  }
}

async function matrix(viewport) {
  const context = await fixture(viewport, { reducedMotion: 'no-preference' });
  try {
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await visit(page, '/?cabang=purwokerto');
    await page.locator(`${chat} [data-chatbot-toggle]`).waitFor();
    await selectWithJourney(page, pbg);
    await expectBranch(page, pbg);
    await expectNotice(page, /Purbalingga/);

    await page.locator('[data-chatbot-toggle]').click();
    await page.locator('#chatbot-panel').waitFor();
    await selectWithJourney(page, pur);
    await expectBranch(page, pur);
    await page.locator('#chatbot-panel').waitFor();
    await expectNotice(page, /Purwokerto/);
    assert.equal(await page.locator('[data-chatbot-toggle]').getAttribute('aria-expanded'), 'true');
    if (viewport.width === 390 || viewport.width === 1920) await capture(page, `after-open-${viewport.width}.png`);
    await page.locator('[data-chatbot-close]').click();
    await page.locator('#chatbot-panel').waitFor({ state: 'hidden' });

    if (viewport.width === 390 || viewport.width === 1920) {
      await visit(page, '/?cabang=purbalingga');
      if (await page.locator('[data-chatbot-dismiss]').isVisible()) await page.locator('[data-chatbot-dismiss]').click();
      await select(page, pur);
      await expectBranch(page, pur);
      await expectNotice(page, /Purwokerto/);
      await capture(page, `after-${viewport.width}.png`);
    }
    await page.reload();
    await expectBranch(page, pur);
    assert.equal(await page.locator(notice).count(), 0, 'A success notice is consumed once');
    await page.goBack();
    await expectBranch(page, pbg);
    await page.goForward();
    await expectBranch(page, pur);
    assert.deepEqual(errors, []);
    console.log(`PASS ${viewport.width}×${viewport.height} · two directions, open/closed chat, responsive position, refresh and history`);
  } finally {
    await context.close();
  }
}

async function network() {
  const dimensions = { width: 1280, height: 820 };
  const context = await fixture(dimensions, {
    reducedMotion: 'no-preference',
    ...(process.env.BRANCH_QA_RECORD && output ? { recordVideo: { dir: output, size: dimensions } } : {}),
  });
  try {
    const page = await context.newPage();
    const video = page.video();
    await visit(page, '/?cabang=purwokerto');
    const panel = page.locator('#chatbot-panel');
    await page.locator('[data-chatbot-toggle]').click();
    await panel.waitFor();
    const headerBefore = await page.locator('.site-header').boundingBox();
    let requests = 0;
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    const slow = async route => {
      requests += 1;
      await gate;
      await route.continue();
    };
    await page.route('**/pilih-cabang', slow);
    await select(page, pbg);
    await page.locator(modal).waitFor();
    await panel.waitFor({ state: 'hidden' });
    assert.deepEqual(await page.locator('.site-header').boundingBox(), headerBefore);
    assert.equal(await page.locator(modal).evaluate(el => getComputedStyle(el).animationName), 'none');
    assert.equal(await page.locator('[role="progressbar"]').count(), 0);
    assert.equal(await page.evaluate(() => document.documentElement.dataset.serverBranch), pur);
    await page.locator('[data-branch-link="purwokerto"]').first().evaluate(link => link.click());
    await page.locator('.branch-transition-logo').evaluate(img => img.decode());
    if (video) await page.waitForTimeout(750);
    await capture(page, 'after-loading.png');
    if (video) {
      await page.waitForTimeout(1200);
      await page.locator(button).click();
    } else await page.keyboard.press('Escape');
    assert.equal(await page.locator(modal).getAttribute('data-motion'), 'off');
    assert.equal(await page.locator(button).isVisible(), false);
    assert.equal(await page.locator(modal).evaluate(el => el.getAnimations({ subtree: true }).length), 0);
    assert.equal(requests, 1);
    assert.equal(new URL(page.url()).searchParams.get('cabang'), pur);
    if (video) await page.waitForTimeout(900);
    release();
    await expectBranch(page, pbg);
    await expectNotice(page, /Purbalingga/);
    await panel.waitFor();
    if (video) await page.waitForTimeout(1200);
    await page.unroute('**/pilih-cabang', slow);

    const fail = route => route.fulfill({ status: 422, json: { message: 'Cabang sementara tidak tersedia.' } });
    await page.route('**/pilih-cabang', fail);
    await select(page, pur);
    await expectNotice(page, /sementara tidak tersedia/);
    await expectBranch(page, pbg);
    await panel.waitFor();
    await page.unroute('**/pilih-cabang', fail);

    if (video) {
      await page.close();
      await video.saveAs(path.join(output, 'branch-transition.webm'));
      await video.delete();
    }
    console.log('PASS slow server, visual skip, duplicate click, stable header, confirmed response, 422 and chat restoration');
  } finally {
    await context.close();
  }
}

async function timeoutAndReconcile() {
  const context = await fixture({ width: 430, height: 932 });
  try {
    const page = await context.newPage();
    await page.clock.install();
    await visit(page, '/?cabang=purwokerto');
    const hang = async () => {};
    await page.route('**/pilih-cabang', hang);
    await select(page, pbg);
    await page.locator(modal).waitFor();
    assert.equal(await page.locator(button).isVisible(), false);
    await page.clock.fastForward(15100);
    await expectNotice(page, /belum terkonfirmasi/);
    await expectBranch(page, pur);
    assert.equal(await page.evaluate(() => getComputedStyle(document.documentElement).overflow), 'visible');
    await page.unroute('**/pilih-cabang', hang);

    const lostResponse = async route => {
      assert.equal((await route.fetch()).status(), 200);
      await route.abort('failed');
    };
    await page.route('**/pilih-cabang', lostResponse);
    await select(page, pbg);
    await expectBranch(page, pbg);
    await expectNotice(page, /Purbalingga/);
    console.log('PASS request deadline, unlock, reduced motion and branch reconciliation after a lost POST response');
  } finally {
    await context.close();
  }
}

async function chatHistory() {
  const context = await fixture({ width: 390, height: 844 });
  try {
    const page = await context.newPage();
    // Enable the browser controls while retaining Laravel's real offline response and storage.
    await page.route('**/chatbot/status', route => route.fulfill({ json: { enabled: true, popup_enabled: true } }));
    await visit(page, '/?cabang=purwokerto');
    await page.locator('[data-chatbot-toggle]').click();
    const input = page.locator('[data-chatbot-input]');
    const question = 'Ada sepatu running?';
    await input.fill(question);
    const reply = page.waitForResponse(response => response.url().endsWith('/chatbot/message'));
    await input.press('Enter');
    const first = await reply;
    assert.equal(first.status(), 200);
    const original = await first.json();
    assert.equal(original.branch.slug, pur);
    await page.locator('.chatbot-bubble-bot').filter({ hasText: original.text }).waitFor();
    await input.fill('Draf pertanyaan berikutnya');
    await select(page, pbg);
    await expectBranch(page, pbg);
    await page.locator('#chatbot-panel').waitFor();
    await page.locator('.chatbot-bubble-user').filter({ hasText: question }).waitFor();
    assert.equal(await input.inputValue(), 'Draf pertanyaan berikutnya');
    assert.equal(await page.locator('.chatbot-message-origin').textContent(), 'Purwokerto');
    assert.equal(await page.locator('.chatbot-product-cards').count(), 0);

    const nextReply = page.waitForResponse(response => response.url().endsWith('/chatbot/message'));
    await input.press('Enter');
    const next = await (await nextReply).json();
    assert.equal(next.branch.slug, pbg);
    assert.equal(next.conversation_id, original.conversation_id);
    await page.reload();
    await page.locator('#chatbot-panel').waitFor();
    await page.getByText('Draf pertanyaan berikutnya', { exact: true }).waitFor();
    console.log('PASS live Laravel chatbot conversation, draft, historical branch labels and refresh');
  } finally {
    await context.close();
  }
}

try {
  const cases = [
    [360, 800], [390, 844], [430, 932], [768, 1024], [1024, 768],
    [1280, 820], [1440, 900], [1920, 1066], [844, 390], [740, 360],
  ];
  const widths = process.env.BRANCH_QA_WIDTHS?.split(',').map(Number);
  if (!process.env.BRANCH_QA_NETWORK_ONLY && !process.env.BRANCH_QA_CHAT_ONLY) {
    for (const [width, height] of cases) {
      if (!widths || widths.includes(width)) await matrix({ width, height });
    }
  }
  if (!widths && !process.env.BRANCH_QA_CHAT_ONLY) {
    await network();
    await timeoutAndReconcile();
  }
  if (!widths && !process.env.BRANCH_QA_NETWORK_ONLY) await chatHistory();
} finally {
  await browser.close();
}
