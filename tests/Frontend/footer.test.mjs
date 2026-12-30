import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { handlePreviewRequest } from '../../scripts/preview.mjs';

const root = fileURLToPath(new URL('../../', import.meta.url));
const routes = ['/', '/katalog', '/kategori', '/brand', '/kegiatan', '/kegiatan/sunday-5k-run', '/tentang', '/cabang', '/keranjang', '/masuk', '/daftar'];

async function getHtml(url) {
  let body = '';
  let status = 200;
  await handlePreviewRequest({ url, method: 'GET' }, {
    setHeader() {},
    writeHead(code) { status = code; },
    end(chunk) { body = chunk === undefined ? '' : chunk.toString(); },
  });
  return { status, body };
}

test('all storefront routes render the shared footer outside header and after main', async () => {
  for (const route of routes) {
    const { status, body } = await getHtml(route);
    assert.equal(status, 200, route);
    const headerEnd = body.indexOf('</header>');
    const mainEnd = body.indexOf('</main>');
    const footerStart = body.indexOf('<footer class="site-footer">');
    assert.ok(headerEnd !== -1 && mainEnd > headerEnd, route);
    assert.ok(footerStart > mainEnd, `${route} footer must follow main`);
    assert.match(body, /<div class="footer-accent footer-accent-left"/);
    assert.match(body, /<a class="store-map" data-branch-map href="\/cabang"/);
    assert.match(body, /data-map-name[\s\S]*data-map-address[\s\S]*Buka Google Maps/);
    assert.match(body, /class="store-map-preview" data-map-branch="purwokerto"/);
    assert.match(body, /<div class="copyright">© 2026 Planet Shoes<\/div>/);
    assert.doesNotMatch(body.slice(footerStart), /class="footer-wordmark"/);
  }
});

test('footer CSS enforces sticky bottom layout, edge-anchored accents, and global canonical rules', async () => {
  const [storefront, pages, home, editorial] = await Promise.all([
    readFile(path.join(root, 'resources/css/storefront.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/pages.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/home.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/editorial.css'), 'utf8'),
  ]);
  assert.match(storefront, /body\{[^}]*display:flex;flex-direction:column/);
  assert.match(storefront, /body>main\{[^}]*flex:1 0 auto/);
  assert.doesNotMatch(pages, /\.footer-accent[^{]*\{[^}]*calc\(50%/);
  assert.match(pages, /\.footer-accent\{[^}]*right:0;top:50%;[^}]*aspect-ratio:3\/4;[^}]*transform:translate\(/);
  assert.doesNotMatch(pages, /\.footer-accent\{[^}]*overflow:hidden/);
  assert.match(pages, /\.footer-accent-left\{[^}]*left:0;right:auto;top:50%;[^}]*scaleX\(-1\)/);
  assert.match(pages, /\.footer-accent img\{[^}]*width:100%;height:100%;object-fit:contain/);
  assert.doesNotMatch(pages, /\.footer-accent img\{[^}]*top:-62\.21%/);
  assert.match(home, /\.footer-grid \.logo\{width:min\(310px,100%\);aspect-ratio:310\/90/);
  assert.doesNotMatch(home, /body:not\(\[data-page="home"\]\)\s*\.(?:store-map|footer-wordmark|footer-accent)/);
  assert.doesNotMatch(editorial, /body:not\(\[data-page="home"\]\)\s*\.(?:store-map|footer-wordmark|footer-accent|site-footer|footer-grid|copyright)/);

  const [sectionOne, sectionTwo, sectionSix, phaseFour] = await Promise.all([
    readFile(path.join(root, 'resources/css/section-one.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/section-two.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/section-six.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/phase-four.css'), 'utf8'),
  ]);
  for (const [name, css] of [['section-one.css', sectionOne], ['section-two.css', sectionTwo], ['section-six.css', sectionSix], ['phase-four.css', phaseFour]]) {
    assert.doesNotMatch(css, /\.footer-(?:accent|wordmark|description|contact)[^{]*\{[^}]*display:\s*none/, `${name} must not hide canonical footer elements`);
    assert.doesNotMatch(css, /\.store-map[^{]*\{[^}]*display:\s*none/, `${name} must not hide canonical store-map`);
  }
  assert.match(sectionOne, /\.site-footer \.footer-grid \.logo\s*\{\s*width:\s*168px;\s*\}/);
  assert.doesNotMatch(sectionOne, /\.customer-section-one \.site-footer \.footer-grid \.logo/);
});
