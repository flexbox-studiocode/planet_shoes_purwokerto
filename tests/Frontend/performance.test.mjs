import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile, stat } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import zlib from 'node:zlib';
import { handlePreviewRequest } from '../../scripts/preview.mjs';

const root = fileURLToPath(new URL('../../', import.meta.url));

async function request(url, method = 'GET', reqHeaders = {}) {
  const result = { status: 200, headers: {}, body: Buffer.alloc(0) };
  const response = {
    setHeader(name, value) { result.headers[name.toLowerCase()] = value; },
    writeHead(status, headers = {}) {
      result.status = status;
      for (const [name, value] of Object.entries(headers)) this.setHeader(name, value);
    },
    end(chunk) {
      if (chunk === undefined) return;
      result.body = Buffer.isBuffer(chunk) ? chunk : Buffer.from(String(chunk));
    },
  };
  await handlePreviewRequest({ url, method, headers: reqHeaders }, response);
  return result;
}

test('preview server applies Brotli/Gzip compression for text assets while never caching HTML routes', async () => {
  const htmlRes = await request('/', 'GET', { 'accept-encoding': 'gzip, deflate, br' });
  assert.equal(htmlRes.status, 200);
  assert.equal(htmlRes.headers['content-encoding'], 'br');
  assert.equal(htmlRes.headers['vary'], 'Accept-Encoding');
  assert.equal(htmlRes.headers['cache-control'], 'no-store');
  const decodedHtml = zlib.brotliDecompressSync(htmlRes.body).toString('utf8');
  assert.match(decodedHtml, /<title>Planet Shoes/);

  for (const privatePath of ['/keranjang', '/masuk', '/daftar']) {
    const res = await request(privatePath, 'GET', { 'accept-encoding': 'gzip' });
    assert.equal(res.status, 200, privatePath);
    assert.equal(res.headers['cache-control'], 'no-store', privatePath);
  }

  const cssRes = await request('/preview.css', 'GET', { 'accept-encoding': 'gzip' });
  assert.equal(cssRes.status, 200);
  assert.equal(cssRes.headers['content-encoding'], 'gzip');
  assert.equal(cssRes.headers['cache-control'], 'no-store');
  const cssText = zlib.gunzipSync(cssRes.body).toString('utf8');
  assert.ok(cssText.length > 1000 && !cssText.includes('/*'));

  const hero1280 = await request('/assets/6f5515a5e2a7de21-1280.webp', 'HEAD');
  assert.equal(hero1280.status, 200);
  assert.equal(hero1280.headers['content-type'], 'image/webp');
  assert.equal(hero1280.headers['cache-control'], 'public, max-age=86400');
});

test('storefront self-hosts the existing fonts without a third-party stylesheet request', async () => {
  const head = await readFile(path.join(root, 'resources/views/partials/head.blade.php'), 'utf8');
  const fonts = await readFile(path.join(root, 'resources/css/storefront-fonts.css'), 'utf8');
  assert.doesNotMatch(head, /fonts\.(?:googleapis|gstatic)\.com/);
  assert.match(fonts, /font-display:\s*swap/);
  for (const weight of [400, 500, 600, 700, 800]) {
    assert.match(fonts, new RegExp(`montserrat/${weight}\\.woff2`));
    assert((await stat(path.join(root, `public/fonts/montserrat/${weight}.woff2`))).size > 0);
    const response = await request(`/fonts/montserrat/${weight}.woff2`);
    assert.equal(response.status, 200);
    assert.equal(response.headers['content-type'], 'font/woff2');
  }
  assert.doesNotMatch(fonts, /font-weight:\s*900/);
  assert.doesNotMatch(fonts, /poppins|inter\//i);
  for (const [family, file] of [['bebas-neue', '400.woff2'], ['montserrat', '800-italic.woff2']]) {
    assert((await stat(path.join(root, `public/fonts/${family}/${file}`))).size > 0);
    const response = await request(`/fonts/${family}/${file}`);
    assert.equal(response.status, 200);
    assert.equal(response.headers['content-type'], 'font/woff2');
  }
});

test('JavaScript entrypoint removes unused Alpine runtime and code-splits route/lazy modules', async () => {
  const appJs = await readFile(path.join(root, 'resources/js/app.js'), 'utf8');
  assert.doesNotMatch(appJs, /alpinejs|Alpine/);

  const storefrontJs = await readFile(path.join(root, 'resources/js/storefront.js'), 'utf8');
  for (const mod of ['language.js', 'home-interactions.js', 'brand-logos.js', 'brands.js', 'category-rail.js', 'account.js']) {
    assert.match(storefrontJs, new RegExp(`import\\(['"]\\./${mod.replace('.', '\\.')}['"]\\)`), mod);
  }
  const sortDeclIdx = storefrontJs.indexOf("const sort = byId('catalog-sort').value");
  const sortUseIdx = storefrontJs.indexOf("sort !== 'featured'");
  assert.ok(sortDeclIdx !== -1 && sortUseIdx > sortDeclIdx, 'sort must be declared before TDZ reference in renderCatalog');

  const navigationJs = await readFile(path.join(root, 'resources/js/navigation.js'), 'utf8');
  assert.match(navigationJs, /createCategoryMenuInitializer/);
  assert.match(navigationJs, /createBrandMenuInitializer/);
  assert.match(navigationJs, /link\.href = '\/brand\?brand=' \+ encodeURIComponent\(name\)/);
  assert.match(navigationJs, /list\.addEventListener\('keydown'/);
});

test('hero responsive srcset and key WebP payloads meet performance budgets', async () => {
  const homeBlade = await readFile(path.join(root, 'resources/views/home.blade.php'), 'utf8');
  assert.match(homeBlade, /6f5515a5e2a7de21-1280\.webp 1280w,\s*\/assets\/6f5515a5e2a7de21\.webp 1920w/);

  const budgets = [
    ['6f5515a5e2a7de21.webp', 145 * 1024],
    ['6f5515a5e2a7de21-1280.webp', 95 * 1024],
    ['3a00c57e38c5087c.webp', 42 * 1024],
    ['b7915770d5f246e6.webp', 60 * 1024],
    ['551d40425f15fd56.webp', 15 * 1024],
    ['0eb47fd59dd6e384.webp', 36 * 1024],
  ];
  for (const [file, maxBytes] of budgets) {
    const info = await stat(path.join(root, 'public/assets', file));
    assert.ok(info.size > 0 && info.size <= maxBytes, `${file} (${info.size} bytes) must be <= ${maxBytes}`);
  }
});

test('Laravel web routes contain no closures and .htaccess enables Brotli and immutable hashed caching', async () => {
  const webPhp = await readFile(path.join(root, 'routes/web.php'), 'utf8');
  assert.doesNotMatch(webPhp, /Route::(?:get|post|put|patch|delete|match|any)\([^;]*,\s*(?:fn|function)\s*\(/s);

  const htaccess = await readFile(path.join(root, 'public/.htaccess'), 'utf8');
  assert.match(htaccess, /mod_brotli\.c/);
  assert.match(htaccess, /mod_deflate\.c/);
  assert.match(htaccess, /Cache-Control "public, max-age=31536000, immutable"/);
});

test('home, brands, and cart render SSR initial markup to prevent desktop layout shifts', async () => {
  const [homeBlade, brandsBlade, cartBlade, cartPartial, homeCss, controller] = await Promise.all([
    readFile(path.join(root, 'resources/views/home.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/brands.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/cart.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/partials/cart-initial.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/css/home.css'), 'utf8'),
    readFile(path.join(root, 'app/Http/Controllers/Storefront/HomeController.php'), 'utf8'),
  ]);

  assert.match(homeBlade, /id="product-grid"[^>]*>@include\('partials\.catalog-initial'\)/);
  assert.match(brandsBlade, /<section id="brand-products" class="brand-products" aria-label="Produk brand">/);
  assert.match(brandsBlade, /id="brand-product-grid"[^>]*>@include\('partials\.catalog-initial'\)/);
  assert.match(cartBlade, /@include\('partials\.cart-initial'\)/);
  assert.match(cartPartial, /class="cart-layout"/);
  assert.match(cartPartial, /class="cart-empty"/);
  assert.match(homeCss, /\[data-page="home"\]\s*\.filters\{[^}]*min-height:\s*40px/);
  assert.match(controller, /'products'\s*=>\s*\$catalogProducts->take\(8\)/);
  assert.match(controller, /'products'\s*=>\s*\$brandProducts/);
});

test('account profile activates hash section pre-paint and lazily initializes addresses', async () => {
  const [profileBlade, accountHubJs, branchJs, storefrontJs] = await Promise.all([
    readFile(path.join(root, 'resources/views/customer/profile.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/js/account-hub.js'), 'utf8'),
    readFile(path.join(root, 'resources/js/branch.js'), 'utf8'),
    readFile(path.join(root, 'resources/js/storefront.js'), 'utf8'),
  ]);

  assert.match(profileBlade, /location\.hash\.replace\(\/\^#\/,\s*''\)\.trim\(\)/);
  assert.match(profileBlade, /phase-four-compact-orders/);
  assert.match(profileBlade, /phase-four-compact-addresses/);
  assert.match(accountHubJs, /if \(key === 'alamat'\) ensureAddressesReady\(\);/);
  assert.match(accountHubJs, /ensureAddressesReady = \(\) => \{/);
  assert.match(branchJs, /if \(currentBranch \|\| document\.documentElement\.dataset\.preferredBranch\) \{\s*syncBranchUi\(currentBranch\);/);
  assert.match(storefrontJs, /setTimeout\(\(\) => \{\s*import\('\.\/branch\.js'\)/);
});

test('metric-matched Montserrat fallback and logo aspect-ratio attributes prevent layout shifts', async () => {
  const [fontsCss, storefrontCss, homeCss, sectionSixCss, interactionsCss, mobileMenu, brandsBlade] = await Promise.all([
    readFile(path.join(root, 'resources/css/storefront-fonts.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/storefront.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/home.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/section-six.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/interactions.css'), 'utf8'),
    readFile(path.join(root, 'resources/views/partials/mobilemenu.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/brands.blade.php'), 'utf8'),
  ]);

  assert.match(fontsCss, /font-family:\s*'Montserrat Fallback'/);
  assert.match(fontsCss, /size-adjust:/);
  assert.match(storefrontCss, /font-family:Montserrat,'Montserrat Fallback',Arial,sans-serif/);
  assert.match(interactionsCss, /html\{scrollbar-gutter:stable\}/);
  assert.match(homeCss, /\.footer-grid \.logo img\{top:-130%;height:360%\}/);
  assert.match(sectionSixCss, /\.site-footer \.footer-grid \.logo img \{ top: -92%; height: 284%; \}/);
  assert.match(mobileMenu, /551d40425f15fd56\.webp"[^>]*width="157" height="117"/);
  assert.match(brandsBlade, /710d2ea6c4db68af\.webp"[^>]*width="76" height="52"/);
});
