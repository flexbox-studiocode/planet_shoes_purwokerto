import test from 'node:test';
import assert from 'node:assert/strict';
import { handlePreviewRequest } from '../../scripts/preview.mjs';

async function request(url, method = 'GET') {
  const result = { status: 200, headers: {}, body: '' };
  const response = {
    setHeader(name, value) { result.headers[name.toLowerCase()] = value; },
    writeHead(status, headers = {}) { result.status = status; for (const [name, value] of Object.entries(headers)) this.setHeader(name, value); },
    end(body) { result.body = body === undefined ? '' : body.toString(); },
  };
  await handlePreviewRequest({ url, method }, response);
  return result;
}

test('all storefront routes render shared views without unresolved Blade directives', async () => {
  for (const path of ['/', '/kategori', '/brand?brand=Adidas', '/tentang', '/kegiatan', '/kegiatan/sunday-5k-run', '/katalog?category=Running', '/katalog?q=zen', '/keranjang', '/cabang', '/masuk', '/daftar']) {
    const result = await request(path);
    assert.equal(result.status, 200, path);
    assert.match(result.body, /asset-manifest/);
    assert.doesNotMatch(result.body, /Info katalog/);
    assert.match(result.body, /preview-app.js/);
    assert.doesNotMatch(result.body, /@(?:include|vite|json)\b/);
  }
});
test('preview serves assets and JavaScript with correct MIME types', async () => {
  const image = await request('/assets/551d40425f15fd56.png', 'HEAD');
  assert.equal(image.status, 200);
  assert.equal(image.headers['content-type'], 'image/png');
  assert.equal(image.body, '');
  for (const module of ['storefront', 'catalog', 'motion', 'navigation', 'taxonomy', 'account', 'language', 'category-rail', 'brands']) {
    const response = await request('/resources/js/' + module + '.js');
    assert.equal(response.status, 200, module);
    assert.equal(response.headers['content-type'], 'text/javascript; charset=utf-8');
    assert.ok(response.body.length > 0);
  }
  assert.equal((await request('/preview.css')).headers['content-type'], 'text/css; charset=utf-8');
});
test('preview rejects private paths, unknown products and mutation requests', async () => {
  for (const path of ['/.env', '/composer.json', '/.git/config', '/.planet_shoes-planning/PRD.md', '/produk/unknown', '/produk/morelia', '/resources/js/../../.env']) {
    assert.equal((await request(path)).status, 404, path);
  }
  assert.equal((await request('/katalog', 'POST')).status, 405);
});
