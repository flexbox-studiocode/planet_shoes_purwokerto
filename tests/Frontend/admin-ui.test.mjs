import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));

test('admin JS exposes the reusable confirm modal and never calls native confirm', async () => {
  const adminJs = await readFile(path.join(root, 'resources/js/admin.js'), 'utf8');
  assert.match(adminJs, /export function openAdminConfirm/);
  assert.match(adminJs, /document\.createElement\('dialog'\)/);
  assert.match(adminJs, /modal\.showModal\(\)/);
  assert.match(adminJs, /addEventListener\('cancel'/);
  assert.match(adminJs, /export function initAdminBulk/);
  // The reusable modal must never call window.confirm or alert.
  assert.doesNotMatch(adminJs.replace(/\/\/.*$/gm, ''), /window\.confirm\(|window\.alert\(|(?<![a-zA-Z])confirm\(/);
});

test('admin layout loads the admin script that wires the modal', async () => {
  const layout = await readFile(path.join(root, 'resources/views/admin/layout.blade.php'), 'utf8');
  assert.match(layout, /@vite\('resources\/js\/admin\.js'\)/);
  const viteConfig = await readFile(path.join(root, 'vite.config.js'), 'utf8');
  assert.match(viteConfig, /resources\/js\/admin\.js/);
});

test('admin layout and login use WebP logo, explicit dimensions, and pre-workspace nav sync', async () => {
  const [layout, login, productsIdx, inventoryIdx, adminCss] = await Promise.all([
    readFile(path.join(root, 'resources/views/admin/layout.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/admin/login.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/admin/products/index.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/admin/inventory/index.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/css/admin.css'), 'utf8'),
  ]);

  assert.match(layout, /\/assets\/551d40425f15fd56\.webp"[^>]*width="226" height="169" decoding="async"/);
  assert.match(login, /\/assets\/551d40425f15fd56\.webp"[^>]*width="232" height="174" decoding="async"/);
  assert.ok(layout.indexOf('function syncMenu()') < layout.indexOf('class="admin-workspace"'), 'syncMenu must run before .admin-workspace paints');
  assert.match(productsIdx, /\$product->storefront_thumbnail\s*\}\}"[^>]*width="46" height="46" loading="lazy" decoding="async"/);
  assert.match(inventoryIdx, /\$variant->product->storefront_thumbnail\s*\}\}"[^>]*width="46" height="46" loading="lazy" decoding="async"/);
  assert.match(adminCss, /@media \(min-width: 1280px\) \{\s*\.admin-orders-filters \{ flex-wrap: nowrap; \}/);
});
