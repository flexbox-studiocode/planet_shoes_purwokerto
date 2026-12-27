import test from 'node:test';
import assert from 'node:assert/strict';
import { once } from 'node:events';
import { createPreviewServer } from '../../scripts/preview.mjs';

test('preview serves shared storefront pages, assets and modules without exposing project files', async t => {
  const server = createPreviewServer();
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  t.after(() => new Promise(resolve => { server.close(resolve); server.closeAllConnections(); }));
  const base = 'http://127.0.0.1:' + server.address().port;
  for (const path of ['/', '/kategori', '/brand', '/tentang', '/kontak', '/pengaduan', '/kegiatan', '/kegiatan/sunday-5k-run', '/katalog?category=Running', '/katalog?q=zen', '/keranjang', '/cabang', '/masuk', '/daftar', '/akun/verifikasi-email', '/akun/verifikasi-email/berhasil', '/akun/lupa-kata-sandi', '/akun/verifikasi-reset', '/akun/reset-kata-sandi']) {
    const response = await fetch(base + path);
    assert.equal(response.status, 200, path);
    const html = await response.text();
    assert.match(html, /asset-manifest/);
    // The approved catalog notice was removed before Section 01. A disconnected
    // catalog is represented by its empty state, without fabricated records.
    assert.doesNotMatch(html, /Info katalog/);
    if (path === '/' || path.startsWith('/katalog')) {
      assert.match(html, /Katalog sedang disiapkan/);
    }
    assert.equal((html.match(/id="open-account"/g) || []).length, 1, path);
    assert.match(html, /preview-app.js/);
    assert.doesNotMatch(html, /@(?:include|vite|json|auth|endauth|csrf|if|else|endif)\b/);
  }
  for (const path of ['/resources/js/storefront.js', '/resources/js/catalog.js', '/resources/js/navigation.js', '/resources/js/category-rail.js', '/resources/js/auth-preview.js', '/resources/js/auth-preview-state.js', '/preview.css', '/assets/551d40425f15fd56.png']) {
    assert.equal((await fetch(base + path)).status, 200, path);
  }
  // Unversioned preview code must refresh after a server restart; only static
  // assets can be retained across changes to the mobile layout and interactions.
  for (const path of ['/preview.css', '/preview-app.js', '/resources/js/storefront.js', '/resources/js/language.js']) {
    const response = await fetch(base + path);
    assert.equal(response.status, 200, path);
    assert.equal(response.headers.get('cache-control'), 'no-store', path);
  }
  for (const path of ['/.env', '/composer.json', '/.git/config', '/.planet_shoes-planning/PRD.md', '/produk/unknown', '/produk/morelia', '/resources/js/../../.env']) {
    assert.equal((await fetch(base + path)).status, 404, path);
  }
  assert.equal((await fetch(base + '/katalog', { method: 'POST' })).status, 405);
  const image = await fetch(base + '/assets/551d40425f15fd56.png', { method: 'HEAD' });
  assert.equal(image.status, 200);
  assert.equal(image.headers.get('content-type'), 'image/png');
  assert.equal(await image.text(), '');
});
