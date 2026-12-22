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
    'kontak/index.html',
    'pengaduan/index.html',
    'kegiatan/index.html',
    'kegiatan/sunday-5k-run/index.html',
    'masuk/index.html',
    'daftar/index.html',
    'akun/verifikasi-email/index.html',
    'akun/verifikasi-email/berhasil/index.html',
    'akun/lupa-kata-sandi/index.html',
    'akun/verifikasi-reset/index.html',
    'akun/reset-kata-sandi/index.html',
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
      assert.doesNotMatch(html, /@(?:include|vite|json|auth|endauth|csrf|if|else|endif)\b/, rel);
      assert.doesNotMatch(html, /\{!!|\{\{/, rel);
      assert.doesNotMatch(html, /data-product-catalog-preview/, rel);
      assert.match(html, /<meta name="robots" content="noindex, nofollow">/, rel);
      assert.doesNotMatch(html, /<link rel="canonical"/, rel);
    }
    if (rel.endsWith('index.html')) {
      assert.match(html, /preview\.css/, rel);
    }
  }

  for (const removedRel of ['checkout/index.html', 'produk/preview-morelia-neo-iv-beta/index.html', 'preview', 'resources/js/preview']) {
    await assert.rejects(() => access(path.join(out, removedRel)), `${removedRel} must not exist in dist output`);
  }

  assert.match(await readFile(path.join(out, 'robots.txt'), 'utf8'), /Disallow: \/\n/);
  assert.doesNotMatch(await readFile(path.join(out, 'sitemap.xml'), 'utf8'), /<loc>/);

  const home = await readFile(path.join(out, 'index.html'), 'utf8');
  assert.doesNotMatch(home, /data-product-catalog-preview/);
  assert.match(home, /asset-manifest/);
  assert.match(home, /href="\/kontak"/);
  assert.match(home, /href="\/pengaduan"/);
  assert.equal((home.match(/id="open-account"/g) || []).length, 1, 'Static guest state has one account control');
  const cart = await readFile(path.join(out, 'keranjang/index.html'), 'utf8');
  assert.match(cart, /"lines":\[\],"quantity":0/);
  const login = await readFile(path.join(out, 'masuk/index.html'), 'utf8');
  assert.doesNotMatch(login, /simulasi/i);
  assert.match(login, /Gunakan data contoh/);
  assert.match(login, /<button[^>]*type="submit"[^>]*disabled>/);
  const css = await readFile(path.join(out, 'preview.css'), 'utf8');
  assert.match(css, /\.section-one-banner/);

  const app = await readFile(path.join(out, 'preview-app.js'), 'utf8');
  assert.match(app, /import '\/resources\/js\/storefront\.js';/);
  assert.match(app, /document\.body\.dataset\.authDemo[\s\S]*auth-preview\.js/);
});
