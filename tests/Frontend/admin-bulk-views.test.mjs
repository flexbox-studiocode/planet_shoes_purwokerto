import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile, readdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));

test('no admin blade view still uses a browser confirm dialog', async () => {
  const viewsDir = path.join(root, 'resources/views/admin');
  const files = [];
  async function walk(dir) {
    for (const entry of await readdir(dir, { withFileTypes: true })) {
      const full = path.join(dir, entry.name);
      if (entry.isDirectory()) await walk(full);
      else if (entry.name.endsWith('.blade.php')) files.push(full);
    }
  }
  await walk(viewsDir);

  for (const file of files) {
    const source = await readFile(file, 'utf8');
    assert.doesNotMatch(source, /onsubmit="return confirm\(/, path.relative(root, file));
    assert.doesNotMatch(source, /onclick="return confirm\(/, path.relative(root, file));
  }
});

test('admin tables expose select-all checkboxes for bulk archive', async () => {
  const views = [
    'resources/views/admin/products/index.blade.php',
    'resources/views/admin/resource/index.blade.php',
    'resources/views/admin/inventory/index.blade.php',
    'resources/views/admin/banners/index.blade.php',
    'resources/views/admin/operations/content.blade.php',
    'resources/views/admin/operations/events.blade.php',
  ];

  for (const view of views) {
    const source = await readFile(path.join(root, view), 'utf8');
    assert.match(source, /data-bulk-item/, view);
    assert.match(source, /data-bulk-all/, view);
    assert.match(source, /admin\.partials\.bulk-bar/, view);
  }
});

test('admin JS wires bulk selection and archive form submission', async () => {
  const adminJs = await readFile(path.join(root, 'resources/js/admin.js'), 'utf8');
  assert.match(adminJs, /data-bulk-item/);
  assert.match(adminJs, /data-bulk-all/);
  assert.match(adminJs, /form\.requestSubmit/);
});
