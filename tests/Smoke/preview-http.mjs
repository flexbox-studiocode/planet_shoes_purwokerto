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
  for (const path of ['/', '/kategori', '/brand', '/tentang', '/kegiatan', '/kegiatan/sunday-5k-run', '/katalog?category=Running', '/katalog?q=zen', '/keranjang', '/cabang']) {
    const response = await fetch(base + path);
    assert.equal(response.status, 200, path);
    const html = await response.text();
    assert.match(html, /asset-manifest/);
    assert.match(html, /Info katalog/);
    assert.match(html, /preview-app.js/);
    assert.doesNotMatch(html, /@(?:include|vite|json)\b/);
  }
  for (const path of ['/resources/js/storefront.js', '/resources/js/catalog.js', '/resources/js/navigation.js', '/resources/js/category-rail.js', '/preview.css', '/assets/551d40425f15fd56.png']) {
    assert.equal((await fetch(base + path)).status, 200, path);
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
