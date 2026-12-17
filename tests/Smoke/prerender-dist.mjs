import test from 'node:test';
import assert from 'node:assert/strict';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { readFile, rm } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const run = promisify(execFile);
const root = fileURLToPath(new URL('../../', import.meta.url));

test('vercel prerender emits every implemented route as static HTML with no Blade left over', async t => {
  const out = path.join(root, '.tmp-prerender-test');
  t.after(() => rm(out, { recursive: true, force: true }));

  await run(process.execPath, ['scripts/prerender.mjs', '--product-preview'], {
    cwd: root,
    env: { ...process.env, PRERENDER_OUT: out },
  });

  const pages = [
    'index.html',
    'katalog/index.html',
    'keranjang/index.html',
    'cabang/index.html',
    'kategori/index.html',
    'brand/index.html',
    'tentang/index.html',
    'kegiatan/index.html',
    'kegiatan/sunday-5k-run/index.html',
    'masuk/index.html',
    'daftar/index.html',
    'checkout/index.html',
    'produk/preview-kanky-zen/index.html',
    '404.html',
    'preview.css',
    'preview-app.js',
    'robots.txt',
    'sitemap.xml',
  ];

  for (const rel of pages) {
    const html = await readFile(path.join(out, rel), 'utf8');
    assert.ok(html.length > 0, rel);
    if (rel.endsWith('.html')) {
      assert.doesNotMatch(html, /@(?:include|vite|json)\b/, rel);
      assert.doesNotMatch(html, /\{!!|\{\{/, rel);
    }
    if (rel.endsWith('index.html')) {
      assert.match(html, /preview\.css/, rel);
    }
  }

  const home = await readFile(path.join(out, 'index.html'), 'utf8');
  assert.match(home, /data-product-catalog-preview="true"/);
  assert.match(home, /asset-manifest/);

  const app = await readFile(path.join(out, 'preview-app.js'), 'utf8');
  assert.equal(app.trim(), "import '/resources/js/storefront.js';");
});