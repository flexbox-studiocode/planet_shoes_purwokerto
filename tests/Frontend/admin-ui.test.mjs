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
