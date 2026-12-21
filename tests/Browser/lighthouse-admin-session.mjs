import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright';

const base = process.env.STOREFRONT_PERF_URL;
const output = process.env.STOREFRONT_QA_OUTPUT;
const email = process.env.ADMIN_QA_EMAIL;
const password = process.env.ADMIN_QA_PASSWORD;
assert(base && output && email && password, 'Set STOREFRONT_PERF_URL, STOREFRONT_QA_OUTPUT, ADMIN_QA_EMAIL, and ADMIN_QA_PASSWORD.');
assert(['127.0.0.1', 'localhost'].includes(new URL(base).hostname), 'Use an isolated local QA server only.');
const relativeOutput = path.relative(process.cwd(), path.resolve(output));
assert(path.isAbsolute(relativeOutput) || relativeOutput.startsWith('..'), 'Keep session headers outside the repository.');
await mkdir(output, { recursive: true });

const orderToken = 'b'.repeat(64);
const rawAuthRoutes = [
  '/admin',
  '/admin/products',
  '/admin/products/1/edit',
  '/admin/categories',
  '/admin/brands',
  '/admin/brands/1/edit',
  '/admin/inventory',
  '/admin/inventory/1/adjust',
  '/admin/orders',
  `/admin/orders/${orderToken}`,
  '/admin/payments',
  '/admin/customers',
  '/admin/customers/1',
  '/admin/events',
  '/admin/events/editor',
  '/admin/complaints',
  '/admin/complaints/editor',
  '/admin/promotions',
  '/admin/promotions/1/edit',
  '/admin/content',
  '/admin/reports',
  '/admin/settings',
  '/admin/settings/integrations',
  '/admin/settings/roles',
  '/admin/settings/activity',
  '/admin/members',
  '/admin/members/discount',
  '/admin/members/accessories',
  '/admin/products/create',
  '/admin/products/1',
  '/admin/categories/create',
  '/admin/categories/1/edit',
  '/admin/brands/create',
  '/admin/inventory/movements',
  '/admin/shipments',
  '/admin/promotions/create',
  '/admin/banners',
  '/admin/banners/create',
  '/admin/branches',
  '/admin/branches/create',
  '/admin/branches/1/edit',
  '/admin/reviews',
];

const browser = await chromium.launch({
  headless: true,
  ...(process.env.CHROMIUM_EXE ? { executablePath: process.env.CHROMIUM_EXE } : {}),
});

const targets = [{ route: '/admin/login', label: '/admin/login', private: true }];
try {
  const context = await browser.newContext({ viewport: { width: 1200, height: 800 } });
  const page = await context.newPage();
  await page.goto(base + '/admin/login', { waitUntil: 'domcontentloaded' });
  await page.locator('#email').fill(email);
  await page.locator('#password').fill(password);
  await page.getByRole('button', { name: 'Masuk sebagai admin' }).click();
  await page.waitForURL(url => url.pathname.startsWith('/admin') && url.pathname !== '/admin/login');

  const cookies = await context.cookies(base);
  const headersFile = path.join(output, 'admin-headers.json');
  await writeFile(headersFile, JSON.stringify({ Cookie: cookies.map(({ name, value }) => `${name}=${value}`).join('; ') }));

  for (const route of rawAuthRoutes) {
    const res = await context.request.get(base + route);
    assert.equal(res.status(), 200, `Expected HTTP 200 for ${route}, got ${res.status()}`);
    const label = route === `/admin/orders/${orderToken}` ? '/admin/orders/{token}' : route;
    targets.push({ route, label, headersFile, private: true });
  }
  await context.close();
} finally {
  await browser.close();
}

const desktopLabels = [
  '/admin/login',
  '/admin',
  '/admin/products',
  '/admin/products/1/edit',
  '/admin/orders',
  '/admin/orders/{token}',
  '/admin/inventory',
  '/admin/customers',
  '/admin/reports',
  '/admin/settings/integrations',
];
const desktopTargets = desktopLabels.map(label => {
  const found = targets.find(t => t.label === label);
  assert(found, `Missing desktop target ${label}`);
  return { ...found, label: `${label} (desktop)` };
});

await writeFile(path.join(output, 'targets.json'), JSON.stringify(targets, null, 2));
await writeFile(path.join(output, 'desktop-targets.json'), JSON.stringify(desktopTargets, null, 2));
console.log(`Prepared ${targets.length} mobile admin targets (all HTTP 200) and ${desktopTargets.length} desktop targets.`);
