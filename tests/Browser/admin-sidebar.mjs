import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium, firefox, webkit } from 'playwright';

const base = process.env.ADMIN_QA_URL;
const email = process.env.ADMIN_QA_EMAIL;
const password = process.env.ADMIN_QA_PASSWORD;
const output = process.env.ADMIN_QA_OUTPUT;
assert(base && email && password && output, 'Provide ADMIN_QA_URL, ADMIN_QA_EMAIL, ADMIN_QA_PASSWORD and ADMIN_QA_OUTPUT.');
assert(['localhost', '127.0.0.1'].includes(new URL(base).hostname), 'Use a local QA instance.');
await mkdir(output, { recursive: true });

const frames = [
  ['01', '/admin/login', 800], ['02', '/admin', 1081],
  ['03', '/admin/products', 995], ['04', '/admin/products/1/edit', 1538],
  ['05', '/admin/categories', 977], ['06', '/admin/brands', 977],
  ['07', '/admin/brands/1/edit', 977], ['08', '/admin/inventory', 977],
  ['09', '/admin/inventory/1/adjust', 977], ['10', '/admin/orders', 977],
  ['11', '/admin/orders/' + 'b'.repeat(64), 1207], ['12', '/admin/payments', 977],
  ['13', '/admin/customers', 977], ['14', '/admin/customers/1', 977],
  ['15', '/admin/events', 977], ['16', '/admin/events/editor', 1074],
  ['17', '/admin/complaints', 977], ['18', '/admin/complaints/editor', 977],
  ['19', '/admin/promotions', 977], ['20', '/admin/promotions/1/edit', 977],
  ['21', '/admin/content', 1242], ['22', '/admin/reports', 977],
  ['23', '/admin/settings', 977], ['24', '/admin/settings/integrations', 977],
  ['25', '/admin/settings/roles', 1042], ['26', '/admin/settings/activity', 977],
  ['27', '/admin/settings/roles', 977], ['28', '/admin/orders', 973, 1024],
  ['29', '/admin/members', 1259], ['30', '/admin/members/discount', 1347],
  ['31', '/admin/members/accessories', 1407],
];
const extra = [
  '/admin/products/create', '/admin/products/1', '/admin/categories/create',
  '/admin/categories/1/edit', '/admin/brands/create', '/admin/inventory/movements',
  '/admin/shipments', '/admin/promotions/create', '/admin/banners',
  '/admin/banners/create', '/admin/branches', '/admin/branches/create',
  '/admin/branches/1/edit', '/admin/reviews',
];

async function login(page, address = email, secret = password) {
  await page.goto(base + '/admin/login');
  await page.locator('#email').fill(address);
  await page.locator('#password').fill(secret);
  await page.getByRole('button', { name: 'Masuk sebagai admin' }).click();
  await page.waitForURL(url => url.pathname.startsWith('/admin') && url.pathname !== '/admin/login');
}
async function go(page, route, status = 200) {
  const response = await page.goto(base + route, { waitUntil: 'domcontentloaded' });
  assert.equal(response.status(), status, route);
  await page.evaluate(() => document.fonts.ready);
  await page.waitForFunction(() => [...document.images].every(image => image.loading === 'lazy' || image.complete));
}
async function assertLayout(page, width) {
  const state = await page.evaluate(() => {
    const aside = document.querySelector('.admin-sidebar');
    const sidebar = aside?.getBoundingClientRect();
    const workspace = document.querySelector('.admin-workspace')?.getBoundingClientRect();
    return {
      width: innerWidth, documentWidth: document.documentElement.scrollWidth,
      brokenImages: [...document.images].filter(i => i.complete && !i.naturalWidth).map(i => i.src),
      sidebar: sidebar?.toJSON(), workspace: workspace?.toJSON(),
      position: aside && getComputedStyle(aside).position,
      groups: [...document.querySelectorAll('.admin-parent-nav > summary')].map(el => getComputedStyle(el).display),
      outerDisplay: aside && getComputedStyle(aside.querySelector('.admin-mobile-nav > summary')).display,
    };
  });
  assert(state.documentWidth <= width + 1, 'Horizontal overflow: ' + JSON.stringify(state));
  assert.deepEqual(state.brokenImages, [], 'Broken image');
  if (state.sidebar) {
    assert(state.groups.every(display => display === 'flex'), 'A parent trigger is hidden');
    if (width > 760) {
      assert.equal(state.outerDisplay, 'none');
      assert.equal(state.position, 'sticky');
      assert(Math.abs(state.sidebar.top) < 2 && Math.abs(state.sidebar.bottom - page.viewportSize().height) < 2, 'Sidebar does not cover viewport');
      assert(state.workspace.x >= state.sidebar.right - 1, 'Sidebar overlaps workspace');
    } else {
      assert.equal(state.outerDisplay, 'block');
      assert.equal(state.position, 'static');
    }
  }
  return state;
}

async function runEngine(name, engine) {
  const results = { engine: name, frames: [], additional: [], checks: [], errors: [] };
  const executablePath = process.env['ADMIN_QA_' + name.toUpperCase() + '_EXE'];
  let browser;
  try {
    browser = await engine.launch(executablePath ? { executablePath } : {});
  } catch (error) {
    results.errors.push('Browser unavailable: ' + error.message);
    return results;
  }
  const context = await browser.newContext({ viewport: { width: 1200, height: 650 }, reducedMotion: 'reduce', acceptDownloads: true, ...(name === 'chromium' ? {recordVideo: {dir: output}} : {}) });
  if (name === 'chromium') await context.tracing.start({ screenshots: true, snapshots: true });
  const page = await context.newPage();
  page.setDefaultTimeout(30000);
  page.on('pageerror', error => results.errors.push(page.url() + ': ' + error.message));
  async function check(label, action) {
    try { await action(); results.checks.push({ label, passed: true }); }
    catch (error) { results.checks.push({ label, passed: false, error: error.message }); }
  }
  try {
    await go(page, '/admin/login');
    if (name === 'chromium') await page.screenshot({ path: path.join(output, '01.png') });
    results.frames.push({ id: '01', status: 200, layout: await assertLayout(page, 1200) });
    await check('Invalid login, then valid login', async () => {
      await page.locator('#email').fill(email);
      await page.locator('#password').fill('incorrect-test-password');
      await page.getByRole('button', { name: 'Masuk sebagai admin' }).click();
      await page.locator('[role=alert]').first().waitFor();
      await login(page);
    });
    await page.setViewportSize({ width: 1200, height: 650 });
    await go(page, '/admin');
    if (name === 'chromium') await page.screenshot({ path: path.join(output, 'after-dashboard.png') });
    await check('Every parent trigger, pointer and keyboard, rapid toggle', async () => {
      const parents = page.locator('.admin-parent-nav');
      assert.equal(await parents.count(), 11);
      for (const parent of await parents.all()) {
        const summary = parent.locator(':scope > summary');
        const initiallyOpen = await parent.evaluate(el => el.open);
        await summary.click();
        assert.notEqual(await parent.evaluate(el => el.open), initiallyOpen);
        await summary.press('Enter');
        assert.equal(await parent.evaluate(el => el.open), initiallyOpen);
        await summary.click();
        await summary.click();
        assert.equal(await parent.evaluate(el => el.open), initiallyOpen);
        if (!initiallyOpen) await summary.click();
      }
      // All groups open: scroll the sidebar using the pointer, then verify the logout button is reachable.
      await page.mouse.move(100, 500);
      await page.mouse.wheel(0, 3000);
      await page.waitForFunction(() => document.querySelector('.admin-sidebar').scrollTop > 0);
      await page.getByRole('button', { name: 'Keluar dari admin' }).hover();
      assert(await page.getByRole('button', { name: 'Keluar dari admin' }).isVisible());
    });
    for (const route of ['/admin', '/admin/products', '/admin/products/1/edit', '/admin/orders', '/admin/inventory', '/admin/settings']) {
      await check('Scroll viewport: ' + route, async () => {
        await go(page, route);
        await page.mouse.move(900, 500);
        await page.mouse.wheel(0, 2600);
        await page.waitForTimeout(250);
        await assertLayout(page, 1200);
        if (route.includes('/edit') && name === 'chromium') {
          assert(await page.evaluate(() => scrollY > 0));
          await page.screenshot({ path: path.join(output, 'after-white-gap.png') });
        }
        await page.mouse.wheel(0, -2600);
        await page.waitForTimeout(150);
        await assertLayout(page, 1200);
      });
    }
    await check('Each authorized sidebar link or CSV download', async () => {
      await go(page, '/admin');
      const links = await page.locator('.admin-parent-nav').evaluateAll(groups => groups.flatMap(group => [...group.querySelectorAll('a')].map(a => ({ group: group.querySelector('summary').textContent.trim(), label: a.textContent.trim(), href: a.href }))));
      for (const link of links) {
        const group = page.locator('.admin-parent-nav').filter({ has: page.locator('summary').filter({ hasText: link.group }) });
        const parent = group.first();
        if (!await parent.evaluate(el => el.open)) await parent.locator(':scope > summary').click();
        const target = parent.getByRole('link', { name: link.label, exact: true });
        if (link.href.endsWith('/export')) {
          const [download] = await Promise.all([page.waitForEvent('download'), target.click()]);
          assert.match(download.suggestedFilename(), /\.csv$/);
        } else {
          await target.click();
          await page.waitForURL(link.href);
          assert.equal(await page.locator('.admin-sidebar [aria-current=page]').count(), 1, page.url());
          assert.equal(await page.locator('.admin-sidebar [aria-current=page]').getAttribute('href'), link.href);
          assert(await parent.evaluate(el => el.open));
        }
      }
      await page.reload();
      await checkActive();
      await go(page, '/admin/products');
      await go(page, '/admin/orders');
      await page.goBack();
      await page.waitForURL(base + '/admin/products');
      await checkActive();
      await page.goForward();
      await page.waitForURL(base + '/admin/orders');
      await checkActive();
    });
    async function checkActive() {
      assert.equal(await page.locator('.admin-sidebar [aria-current=page]').count(), 1, page.url());
      await assertLayout(page, 1200);
    }
    await check('Breakpoint transitions and mobile menu', async () => {
      await go(page, '/admin/products/1/edit');
      for (const width of [1101,1100,1024,768,761,760,430,390,360,320,761,1200,1280,1440,1920]) {
        await page.setViewportSize({ width, height: 650 });
        await page.waitForTimeout(80);
        await assertLayout(page, width);
        if (width <= 760) {
          const menu = page.locator('.admin-mobile-nav');
          const toggle = menu.locator(':scope > summary');
          if (!await menu.evaluate(el => el.open)) await toggle.click();
          const group = page.locator('.admin-parent-nav').filter({hasText:'Katalog Produk'}).first();
          await group.locator(':scope > summary').click();
          await group.locator(':scope > summary').click();
          await toggle.click();
          assert.equal(await menu.evaluate(el => el.open), false);
        } else assert(await page.locator('.admin-mobile-nav').evaluate(el => el.open));
      }
    });
    for (const [id, route, height, width = 1200] of frames.filter(f => !['01','27'].includes(f[0]))) {
      try {
        await page.setViewportSize({ width, height });
        await go(page, route);
        const layout = await assertLayout(page, width);
        if (name === 'chromium') await page.screenshot({ path: path.join(output, id + '.png') });
        await page.setViewportSize({ width: 390, height: 900 });
        await go(page, route);
        await assertLayout(page, 390);
        results.frames.push({ id, status: 200, layout, mobile: true });
      } catch (error) { results.frames.push({ id, error: error.message }); }
    }
    for (const route of extra) {
      try {
        await page.setViewportSize({ width: 1200, height: 800 });
        await go(page, route);
        await assertLayout(page, 1200);
        await page.setViewportSize({ width: 390, height: 900 });
        await go(page, route);
        await assertLayout(page, 390);
        results.additional.push({ route, status: 200, mobile: true });
      } catch (error) { results.additional.push({ route, error: error.message }); }
    }
    await check('Pagination, product search and status tab', async () => {
      await go(page, '/admin/products');
      await page.getByRole('link', { name: 'Berikutnya' }).click();
      assert.match(page.url(), /page=2/);
      await page.getByRole('searchbox', { name: 'Cari produk' }).fill('QA pagination');
      await page.getByRole('button', { name: 'Filter' }).click();
      assert.match(await page.locator('tbody').innerText(), /QA pagination/);
      await page.getByRole('link', { name: /^Draft/ }).click();
      assert.match(page.url(), /status=draft/);
    });
    await check('Logout and unauthenticated access', async () => {
      await page.getByRole('button', { name: 'Keluar dari admin' }).click();
      await page.waitForURL(base + '/admin/login');
      await page.goto(base + '/admin/products');
      await page.waitForURL(base + '/admin/login');
    });
    await check('Product role visibility and server denial', async () => {
      await login(page, 'admin_produk@qa.test', 'qa-password');
      await go(page, '/admin');
      assert.equal(await page.locator('.admin-parent-nav').count(), 3);
      assert.equal(await page.locator('.admin-parent-nav').filter({ hasText: 'Pengaturan' }).count(), 0);
      await page.setViewportSize({ width: 1200, height: 977 });
      await go(page, '/admin/settings/roles', 403);
      results.frames.push({ id: '27', status: 403 });
      if (name === 'chromium') await page.screenshot({ path: path.join(output, '27.png') });
    });
  } catch (error) { results.errors.push(error.stack); }
  finally {
    if (name === 'chromium') await context.tracing.stop({ path: path.join(output, 'after-trace.zip') });
    await context.close();
    await browser.close();
  }
  return results;
}
const engines = { chromium, firefox, webkit };
const selected = (process.env.ADMIN_QA_ENGINES || 'chromium,firefox,webkit').split(',');
const results = await Promise.all(selected.map(name => runEngine(name, engines[name])));
await writeFile(path.join(output, 'results.json'), JSON.stringify(results, null, 2));
for (const result of results) {
  console.log(result.engine, 'frames:', result.frames.filter(f => !f.error).length, 'checks:', result.checks.filter(c => c.passed).length, '/', result.checks.length, 'errors:', result.errors);
  for (const issue of [...result.frames, ...result.additional, ...result.checks].filter(i => i.error)) console.error(issue);
}
if (results.some(r => r.errors.length || [...r.frames,...r.additional,...r.checks].some(i => i.error))) process.exitCode = 1;
