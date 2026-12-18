import test from 'node:test';
import assert from 'node:assert/strict';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { access, readFile, rm } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const run = promisify(execFile);
const root = fileURLToPath(new URL('../../', import.meta.url));

test('vercel prerender emits permanent routes as static HTML with zero preview artifacts', async t => {
  const out = path.join(root, '.tmp-prerender-test');
  t.after(() => rm(out, { recursive: true, force: true }));

  await run(process.execPath, ['scripts/prerender.mjs'], {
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
      assert.doesNotMatch(html, /data-product-catalog-preview/, rel);
    }
    if (rel.endsWith('index.html')) {
      assert.match(html, /preview\.css/, rel);
    }
  }

  for (const removedRel of ['checkout/index.html', 'produk/preview-morelia-neo-iv-beta/index.html', 'preview', 'resources/js/preview']) {
    await assert.rejects(() => access(path.join(out, removedRel)), `${removedRel} must not exist in dist output`);
  }

  const home = await readFile(path.join(out, 'index.html'), 'utf8');
  assert.doesNotMatch(home, /data-product-catalog-preview/);
  assert.match(home, /asset-manifest/);

  const app = await readFile(path.join(out, 'preview-app.js'), 'utf8');
  assert.equal(app.trim(), "import '/resources/js/storefront.js';");
});
