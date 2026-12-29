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
  ['17', '/admin/complaints', 977], ['18', '/admin/complaints/1', 977],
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
      brokenImages: [...document.images].filter(i => i.complete && !i.naturalWidth && !(i.hidden && i.hasAttribute('data-preview-image') && !i.hasAttribute('src'))).map(i => i.src),
      sidebar: sidebar?.toJSON(), workspace: workspace?.toJSON(),
      position: aside && getComputedStyle(aside).position,
      groups: [...document.querySelectorAll('.admin-nav-link')].map(el => getComputedStyle(el).display),
      outerDisplay: aside && getComputedStyle(aside.querySelector('.admin-mobile-nav > summary')).display,
    };
  });
  assert(state.documentWidth <= width + 1, 'Horizontal overflow: ' + JSON.stringify(state));
  assert.deepEqual(state.brokenImages, [], 'Broken image');
  if (state.sidebar) {
    assert(state.groups.every(display => display === 'flex'), 'An authorized sidebar link has hidden styling');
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
  const context = await browser.newContext({ viewport: { width: 1200, height: 650 }, reducedMotion: 'reduce', acceptDownloads: true, ...(name === 'chromium' && process.env.ADMIN_QA_RECORD_VIDEO !== '0' ? { recordVideo: { dir: output } } : {}) });
  if (name === 'chromium' && process.env.ADMIN_QA_TRACE !== '0') await context.tracing.start({ screenshots: true, snapshots: true });
  const page = await context.newPage();
  page.setDefaultTimeout(30000);
  page.on('pageerror', error => results.errors.push(page.url() + ': ' + error.message));
  async function check(label, action) {
    try { await action(); results.checks.push({ label, passed: true }); }
    catch (error) { results.checks.push({ label, passed: false, error: error.message }); }
  }
  try {
    await page.setViewportSize({ width: 1200, height: 800 });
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
    await check('Figma menu order, dimensions, badges, keyboard and independent scroll', async () => {
      const expected = ['Dashboard', 'Produk', 'Kategori', 'Brand', 'Stok', 'Pesanan', 'Pembayaran', 'Pelanggan', 'Membership', 'Event', 'Pengaduan', 'Promo & voucher', 'Konten website', 'Pengaturan AI', 'Laporan', 'Pengaturan'];
      for (const width of [1200, 1024]) {
        await page.setViewportSize({ width, height: width === 1200 ? 995 : 973 });
        await go(page, width === 1200 ? '/admin/products' : '/admin/orders');
        const layout = await assertLayout(page, width);
        const geometry = await page.locator('.admin-sidebar').evaluate(aside => {
          const rect = el => el.getBoundingClientRect().toJSON();
          return {
            offsetWidth: aside.offsetWidth,
            clientWidth: aside.clientWidth,
            labels: [...aside.querySelectorAll('.admin-nav-label')].map(el => ({ text: el.textContent.trim(), ...rect(el) })),
            rows: [...aside.querySelectorAll('.admin-nav-link')].map(el => ({
              text: el.querySelector('.admin-nav-text').textContent.trim(), ...rect(el),
              icon: rect(el.querySelector('img')), badge: el.querySelector('.admin-nav-badge')?.getBoundingClientRect().toJSON(),
            })),
            logo: rect(aside.querySelector('.admin-logo')),
          };
        });
        assert.deepEqual(geometry.labels.map(el => el.text), ['Operasional Toko', 'Layanan & Konten', 'Menu AI', 'Pengelolaan']);
        assert.deepEqual(geometry.rows.map(row => row.text), expected);
        const near = (actual, target) => assert(Math.abs(actual - target) <= 1, 'Geometry ' + actual + ' differs from Figma ' + target);
        const sidebarWidth = width === 1200 ? 205 : 170;
        const inset = width === 1200 ? 14 : 8;
        near(layout.sidebar.width, sidebarWidth);
        near(geometry.offsetWidth, sidebarWidth);
        assert(geometry.clientWidth >= sidebarWidth - 6 && geometry.clientWidth <= sidebarWidth, 'Unexpected sidebar scrollbar gutter: ' + geometry.clientWidth);
        const innerWidth = geometry.clientWidth - inset * 2;
        const logoWidth = width === 1200 ? 154 : 146;
        const logoHeight = width === 1200 ? 54 : (146 * 54) / 154;
        const logoTop = width === 1200 ? 20 : 18;
        const logoLeft = width === 1200 ? inset + 9 : inset + (innerWidth - logoWidth) / 2;
        const navOffset = (logoTop - 20) + (logoHeight - 54);
        near(geometry.logo.x, logoLeft);
        near(geometry.logo.y, logoTop);
        near(geometry.logo.width, logoWidth);
        near(geometry.logo.height, logoHeight);
        for (const [index, target] of [110, 502, 762, 846].entries()) near(geometry.labels[index].y, target + navOffset);
        for (const [index, target] of [134,178,222,266,310,354,398,442,526,570,614,658,702,786,870,914].entries()) {
          const row = geometry.rows[index];
          near(row.y, target + navOffset);
          near(row.x, inset);
          near(row.width, innerWidth);
          near(row.height, 39);
          near(row.icon.width, 17);
          near(row.icon.height, 17);
        }
        for (const row of [geometry.rows[5], geometry.rows[10]]) {
          assert(row.badge, 'Badge is missing');
          near(row.badge.height, 17);
          assert(row.badge.width >= 18);
        }
        assert.match(await page.locator('[data-admin-nav-route="admin.orders.index"] .admin-nav-badge').innerText(), /^\d+$/);
        assert.equal(await page.locator('[data-admin-nav-route="admin.complaints.index"] .admin-nav-badge').innerText(), '—');
        if (name === 'chromium') await page.screenshot({ path: path.join(output, 'figma-sidebar-' + width + '.png') });
      }
      await page.setViewportSize({ width: 1200, height: 650 });
      await go(page, '/admin');
      await page.locator('[data-admin-nav-route="admin.products.index"]').press('Enter');
      await page.waitForURL(base + '/admin/products');
      await page.mouse.move(100, 500);
      await page.mouse.wheel(0, 3000);
      await page.waitForFunction(() => document.querySelector('.admin-sidebar').scrollTop > 0);
      await page.locator('.admin-account summary').click();
      assert(await page.getByRole('button', { name: 'Keluar dari admin' }).isVisible());
      await page.keyboard.press('Escape');
      assert(!await page.getByRole('button', { name: 'Keluar dari admin' }).isVisible());
    });
    for (const route of ['/admin', '/admin/products', '/admin/products/1/edit', '/admin/orders', '/admin/inventory', '/admin/settings']) {
      await check('Scroll viewport: ' + route, async () => {
        await page.setViewportSize({ width: 1200, height: 650 });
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
    await check('Each primary link and authorized contextual destination', async () => {
      await go(page, '/admin');
      const links = await page.locator('.admin-nav-link').evaluateAll(items => items.map(a => ({ route: a.dataset.adminNavRoute, href: a.href })));
      for (const link of links) {
        await page.locator('[data-admin-nav-route="' + link.route + '"]').click();
        await page.waitForURL(link.href);
        assert.equal(await page.locator('.admin-sidebar [aria-current=page]').count(), 1, page.url());
        assert.equal(await page.locator('.admin-sidebar [aria-current=page]').getAttribute('href'), link.href);
      }
      const related = [
        ['/admin/inventory', '/admin/inventory/movements', 'admin.inventory.index'],
        ['/admin/orders', '/admin/shipments', 'admin.orders.index'],
        ['/admin/customers', '/admin/members', 'admin.members.index'],
        ['/admin/members', '/admin/members/discount', 'admin.members.index'],
        ['/admin/members', '/admin/members/accessories', 'admin.members.index'],
        ['/admin/complaints', '/admin/reviews', 'admin.complaints.index'],
        ['/admin/content', '/admin/banners', 'admin.content.index'],
        ['/admin/content', '/admin/branches', 'admin.content.index'],
        ['/admin/settings', '/admin/settings/integrations', 'admin.settings.index'],
        ['/admin/settings', '/admin/settings/roles', 'admin.settings.index'],
        ['/admin/settings', '/admin/settings/activity', 'admin.settings.index'],
        ['/admin/reports', '/admin/reports/export', null],
      ];
      for (const [from, destination, expected] of related) {
        await go(page, from);
        const target = page.locator('main a[href="' + base + destination + '"]').first();
        if (expected === null) {
          const [download] = await Promise.all([page.waitForEvent('download'), target.click()]);
          assert.match(download.suggestedFilename(), /\.csv$/);
        } else {
          await target.click();
          await page.waitForURL(base + destination);
          const active = page.locator('.admin-sidebar [aria-current]');
          assert.equal(await active.count(), 1);
          assert.equal(await active.getAttribute('data-admin-nav-route'), expected);
        }
      }
      await go(page, '/admin/products');
      await page.reload();
      await checkActive();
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
          assert(await page.locator('[data-admin-nav-route="admin.products.index"]').isVisible());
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
      await page.getByRole('searchbox', { name: 'Nama produk / kode varian' }).fill('QA pagination');
      await page.getByRole('button', { name: 'Cari produk' }).click();
      assert.match(await page.locator('.seller-product-list').innerText(), /QA pagination/);
      await page.locator('.seller-product-list').getByRole('link', { name: /^Draft/ }).click();
      assert.match(page.url(), /status=draft/);
    });
    await check('Logout and unauthenticated access', async () => {
      await page.locator('.admin-account summary').click();
      await page.getByRole('button', { name: 'Keluar dari admin' }).click();
      await page.waitForURL(base + '/admin/login');
      await page.goto(base + '/admin/products');
      await page.waitForURL(base + '/admin/login');
    });
    await check('Product role visibility and server denial', async () => {
      await login(page, 'admin_produk@qa.test', 'qa-password');
      await go(page, '/admin');
      assert.equal(await page.locator('.admin-nav-link').count(), 5);
      assert.equal(await page.locator('[data-admin-nav-route="admin.settings.index"]').count(), 0);
      await page.setViewportSize({ width: 1200, height: 977 });
      await go(page, '/admin/settings/roles', 403);
      results.frames.push({ id: '27', status: 403 });
      if (name === 'chromium') await page.screenshot({ path: path.join(output, '27.png') });
    });
  } catch (error) { results.errors.push(error.stack); }
  finally {
    await writeFile(path.join(output, name + '-results.json'), JSON.stringify(results, null, 2));
    if (name === 'chromium' && process.env.ADMIN_QA_TRACE !== '0') await context.tracing.stop({ path: path.join(output, 'after-trace.zip') });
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
