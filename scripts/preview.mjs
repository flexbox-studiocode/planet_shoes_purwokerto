import http from 'node:http';
import { readFile, readdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { promisify } from 'node:util';
import zlib from 'node:zlib';
import { seoMetadata, resolvePageSeo, buildRobotsTxt, buildSitemapXml } from './seo.mjs';

const brotli = promisify(zlib.brotliCompress);
const gzip = promisify(zlib.gzip);

const root = fileURLToPath(new URL('../', import.meta.url));
const views = path.join(root, 'resources/views');
const routeViews = new Map([
  ['/', 'home'],
  ['/kategori', 'categories'],
  ['/brand', 'brands'],
  ['/tentang', 'about'],
  ['/kegiatan', 'events'],
  ['/kegiatan/sunday-5k-run', 'event'],
  ['/katalog', 'catalog'],
  ['/keranjang', 'cart'],
  ['/cabang', 'branches'],
  ['/masuk', 'login'],
  ['/daftar', 'register'],
]);
const productIds = new Set();

const templateCache = new Map();
const staticAssetCache = new Map();
const jsModuleCache = new Map();
let assetManifestPromise = null;
let previewCssPromise = null;

// [TEMPORARY PREVIEW CONFIG START]
let previewProductSlugsPromise = null;
export function isProductCatalogPreviewEnabled(options = {}) {
  if (typeof options.productCatalogPreview === 'boolean') return options.productCatalogPreview;
  if (process.argv.includes('--product-preview')) return true;
  const raw = String(process.env.PRODUCT_CATALOG_PREVIEW_ENABLED || '').trim().toLowerCase();
  return ['1', 'true', 'yes', 'on'].includes(raw);
}
async function getPreviewProductSlugs() {
  if (!previewProductSlugsPromise) {
    previewProductSlugsPromise = import('../resources/js/preview/product-catalog/catalog.preview.data.js')
      .then(mod => new Set(mod.PREVIEW_PRODUCT_SLUGS || []))
      .catch(() => new Set());
  }
  return previewProductSlugsPromise;
}
// [TEMPORARY PREVIEW CONFIG END]

function escapeHtml(value) {
  return String(value)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
}

export function renderCategoryDirectoryHtml() {
  return seoMetadata.categoryGroups.map(group => {
    const links = group.categories
      .map(cat => `<a href="/katalog?category=${encodeURIComponent(cat.value)}">${escapeHtml(cat.label)}</a>`)
      .join('');
    return `<section class="category-directory-group"><h3>${escapeHtml(group.name)}</h3><div class="menu-category-links">${links}</div></section>`;
  }).join('');
}

export function renderBrandDirectoryHtml() {
  return seoMetadata.brands.map(name => {
    const href = `/brand?brand=${encodeURIComponent(name)}`;
    return `<a class="brand-directory-item" href="${href}"><span class="brand-tile brand-${escapeHtml(name.toLowerCase().replaceAll(' ', '-'))}"><span class="brand-name">${escapeHtml(name)}</span></span><span class="brand-caption">${escapeHtml(name)}</span></a>`;
  }).join('');
}

const categoryDirectoryHtmlCache = renderCategoryDirectoryHtml();
const brandDirectoryHtmlCache = renderBrandDirectoryHtml();

async function getAssetManifestJson() {
  if (!assetManifestPromise) {
    assetManifestPromise = readdir(path.join(root, 'public/assets')).then(entries =>
      JSON.stringify(
        Object.fromEntries(
          entries
            .filter(name => /^[a-f0-9]{16}\.(png|svg|webp)$/.test(name))
            .map(name => [name, '/assets/' + name]),
        ),
      ),
    );
  }
  return assetManifestPromise;
}

async function getCompiledTemplate(view, depth = 0) {
  if (depth > 8 || !/^[a-z0-9]+(?:\.[a-z0-9]+)*$/i.test(view)) throw new Error('Unsupported view');
  if (templateCache.has(view)) return templateCache.get(view);
  let html = await readFile(path.join(views, ...view.split('.')) + '.blade.php', 'utf8');
  const includes = [...html.matchAll(/@include\('([a-z0-9.]+)'\)/gi)];
  for (const match of includes) html = html.replace(match[0], await getCompiledTemplate(match[1], depth + 1));
  templateCache.set(view, html);
  return html;
}

function minifyCss(css) {
  return css
    .replace(/\/\*[\s\S]*?\*\//g, '')
    .replace(/\s*\r?\n\s*/g, '\n')
    .replace(/\n+/g, '\n')
    .trim();
}

async function getPreviewCss() {
  if (!previewCssPromise) {
    previewCssPromise = Promise.all([
      'storefront.css', 'pages.css', 'home.css', 'navigation.css',
      'interactions.css', 'account.css', 'language.css', 'categories.css', 'editorial.css',
    ].map(file => readFile(path.join(root, 'resources/css', file), 'utf8')))
      .then(chunks => minifyCss(chunks.join('\n').replaceAll('../../public/assets/', '/assets/')));
  }
  return previewCssPromise;
}

async function getCachedFile(cache, filePath) {
  if (cache.has(filePath)) return cache.get(filePath);
  const content = await readFile(filePath);
  cache.set(filePath, content);
  return content;
}

export async function renderPreview(view, depth = 0, context = {}) {
  let html = await getCompiledTemplate(view, depth);
  const assetsJson = await getAssetManifestJson();
  const seo = context.seo || resolvePageSeo(view, context.searchParams || new URLSearchParams(), context.seoOptions || {});
  html = html
    .replaceAll('{!! $seoHead !!}', seo.headHtml)
    .replaceAll('{!! $seoCategoryDirectory !!}', categoryDirectoryHtmlCache)
    .replaceAll('{!! $seoBrandDirectory !!}', brandDirectoryHtmlCache)
    .replace(/@vite\(\['resources\/css\/app\.css', 'resources\/js\/app\.js'\]\)/g, '<link rel="stylesheet" href="/preview.css"><script type="module" src="/preview-app.js"></script>')
    .replace(/@json\(\$availableAssets\)/g, assetsJson);
  // [TEMPORARY PREVIEW FLAG START]
  if (isProductCatalogPreviewEnabled(context)) {
    html = html.replace('<html lang="id">', '<html lang="id" data-product-catalog-preview="true">');
  }
  // [TEMPORARY PREVIEW FLAG END]
  if (/@(?:include|json|vite|extends|section|foreach|php)\b/.test(html) || /\{!!|\{\{/.test(html)) {
    throw new Error('Unsupported Blade directive in preview');
  }
  return html;
}

const compressibleTypes = /^(?:text\/|application\/(?:xml|javascript)|image\/svg\+xml)/;

async function sendResponse(request, response, status, headers, body) {
  const type = String(headers['Content-Type'] || '');
  const acceptEncoding = String(request.headers?.['accept-encoding'] || '').toLowerCase();
  let payload = body;

  if (request.method !== 'HEAD' && payload != null && compressibleTypes.test(type)) {
    headers['Vary'] = 'Accept-Encoding';
    const rawBuffer = Buffer.isBuffer(payload) ? payload : Buffer.from(String(payload));
    if (rawBuffer.length >= 256) {
      if (/\bbr\b/.test(acceptEncoding)) {
        payload = await brotli(rawBuffer, { params: { [zlib.constants.BROTLI_PARAM_QUALITY]: 4 } });
        headers['Content-Encoding'] = 'br';
      } else if (/\bgzip\b/.test(acceptEncoding)) {
        payload = await gzip(rawBuffer);
        headers['Content-Encoding'] = 'gzip';
      }
    }
  }

  response.writeHead(status, headers);
  response.end(request.method === 'HEAD' ? undefined : payload);
}

export async function handlePreviewRequest(request, response, seoOptions = {}) {
  response.setHeader('X-Content-Type-Options', 'nosniff');
  response.setHeader('Cache-Control', 'no-store');
  if (!['GET', 'HEAD'].includes(request.method)) {
    response.writeHead(405, { Allow: 'GET, HEAD' });
    response.end('Method not allowed');
    return;
  }
  try {
    const parsedUrl = new URL(request.url, 'http://127.0.0.1');
    const pathname = decodeURIComponent(parsedUrl.pathname);

    if (pathname === '/login') {
      response.writeHead(301, { Location: '/masuk' });
      response.end();
      return;
    }
    if (pathname === '/register') {
      response.writeHead(301, { Location: '/daftar' });
      response.end();
      return;
    }
    if (pathname === '/robots.txt') {
      await sendResponse(request, response, 200, { 'Content-Type': 'text/plain; charset=utf-8', 'Cache-Control': 'public, max-age=3600' }, buildRobotsTxt(seoOptions));
      return;
    }
    if (pathname === '/sitemap.xml') {
      const sitemap = buildSitemapXml(seoOptions);
      const headers = { 'Content-Type': 'application/xml; charset=utf-8', 'Cache-Control': 'public, max-age=3600' };
      if (!sitemap.indexable) headers['X-Robots-Tag'] = 'noindex, nofollow';
      await sendResponse(request, response, 200, headers, sitemap.xml);
      return;
    }
    if (pathname === '/favicon.ico') {
      const icon = await getCachedFile(staticAssetCache, path.join(root, 'public/favicon.ico'));
      response.writeHead(200, { 'Content-Type': 'image/x-icon', 'Cache-Control': 'public, max-age=86400' });
      response.end(request.method === 'HEAD' ? undefined : icon);
      return;
    }

    let content;
    let type = 'text/html; charset=utf-8';
    const extraHeaders = {};
    const product = pathname.match(/^\/produk\/([a-z0-9-]+)$/i);
    let previewEnabled = false;
    let previewSlugs = null;
    // [TEMPORARY PREVIEW ROUTE START]
    previewEnabled = isProductCatalogPreviewEnabled(seoOptions);
    previewSlugs = previewEnabled && product ? await getPreviewProductSlugs() : null;
    // [TEMPORARY PREVIEW ROUTE END]

    if (routeViews.has(pathname)) {
      const view = routeViews.get(pathname);
      const seo = resolvePageSeo(view, parsedUrl.searchParams, seoOptions);
      if (!seo.indexable) extraHeaders['X-Robots-Tag'] = seo.robots;
      content = await renderPreview(view, 0, { seo, searchParams: parsedUrl.searchParams, seoOptions, productCatalogPreview: previewEnabled });
    } else if (product && productIds.has(product[1])) {
      const seo = resolvePageSeo('product', parsedUrl.searchParams, seoOptions);
      if (!seo.indexable) extraHeaders['X-Robots-Tag'] = seo.robots;
      content = await renderPreview('product', 0, { seo, searchParams: parsedUrl.searchParams, seoOptions, productCatalogPreview: previewEnabled });
    // [TEMPORARY PREVIEW ROUTE START]
    } else if (previewEnabled && product && previewSlugs?.has(product[1])) {
      const seo = resolvePageSeo('product', parsedUrl.searchParams, seoOptions);
      extraHeaders['X-Robots-Tag'] = 'noindex, nofollow';
      content = await renderPreview('product', 0, { seo, searchParams: parsedUrl.searchParams, seoOptions, productCatalogPreview: true });
    } else if (previewEnabled && pathname === '/checkout') {
      const seo = resolvePageSeo('checkout', parsedUrl.searchParams, seoOptions);
      extraHeaders['X-Robots-Tag'] = 'noindex, nofollow';
      content = await renderPreview('preview.checkout', 0, { seo, searchParams: parsedUrl.searchParams, seoOptions, productCatalogPreview: true });
    // [TEMPORARY PREVIEW ROUTE END]
    } else if (pathname === '/preview.css') {
      type = 'text/css; charset=utf-8';
      extraHeaders['Cache-Control'] = 'public, max-age=3600';
      content = await getPreviewCss();
    } else if (pathname === '/preview-app.js') {
      type = 'text/javascript; charset=utf-8';
      extraHeaders['Cache-Control'] = 'public, max-age=3600';
      content = "import '/resources/js/storefront.js';";
    } else if (/^\/resources\/js\/(?:storefront|catalog|motion|navigation|taxonomy|home-interactions|brand-logos|account|language|category-rail|brands|branch|components\/(?:product\/(?:ProductCard|ProductGrid|ProductDetail|ProductImageGallery|ProductVariantSelector|ProductQuantitySelector)|cart\/(?:CartItem|CartSummary)|checkout\/(?:CheckoutFlow|OrderSummary)))\.js$/.test(pathname)) {
      type = 'text/javascript; charset=utf-8';
      extraHeaders['Cache-Control'] = 'public, max-age=3600';
      content = await getCachedFile(jsModuleCache, path.join(root, pathname.slice(1)));
    // [TEMPORARY PREVIEW ASSET ROUTE START]
    } else if (previewEnabled && /^\/resources\/js\/preview\/product-catalog\/(?:catalog\.preview\.(?:config|data|provider|state))\.js$/.test(pathname)) {
      type = 'text/javascript; charset=utf-8';
      extraHeaders['Cache-Control'] = 'no-store';
      content = await getCachedFile(jsModuleCache, path.join(root, pathname.slice(1)));
    } else if (previewEnabled && /^\/preview\/product-catalog\/assets\/[a-z0-9-]+\.png$/i.test(pathname)) {
      type = 'image/png';
      extraHeaders['Cache-Control'] = 'no-store';
      content = await getCachedFile(staticAssetCache, path.join(root, 'public', pathname.slice(1)));
    // [TEMPORARY PREVIEW ASSET ROUTE END]
    } else if (/^\/assets\/(?:[a-f0-9]{16}(?:-\d+)?\.(?:png|svg|webp)|(?:favicon-32|apple-touch-icon)\.png|og-planet-shoes\.jpg)$/.test(pathname)) {
      type = pathname.endsWith('.svg') ? 'image/svg+xml' : pathname.endsWith('.webp') ? 'image/webp' : pathname.endsWith('.jpg') ? 'image/jpeg' : 'image/png';
      extraHeaders['Cache-Control'] = 'public, max-age=86400';
      content = await getCachedFile(staticAssetCache, path.join(root, 'public', pathname.slice(1)));
    } else {
      const notFoundHtml = await getCompiledTemplate('errors.404');
      await sendResponse(request, response, 404, { 'Content-Type': type, 'X-Robots-Tag': 'noindex, nofollow' }, notFoundHtml);
      return;
    }

    await sendResponse(request, response, 200, { 'Content-Type': type, ...extraHeaders }, content);
  } catch (error) {
    const status = error instanceof URIError ? 400 : error.code === 'ENOENT' ? 404 : 500;
    response.writeHead(status, { 'Content-Type': 'text/plain; charset=utf-8', 'X-Robots-Tag': 'noindex, nofollow' });
    response.end(status === 500 ? 'Preview tidak dapat dimuat. Periksa terminal.' : 'Halaman tidak ditemukan.');
    if (status === 500) console.error(error);
  }
}

export function createPreviewServer() {
  return http.createServer((req, res) => handlePreviewRequest(req, res));
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const port = Number(process.env.PORT || 4173);
  const server = createPreviewServer();
  server.on('error', error => { console.error(error.message); process.exitCode = 1; });
  server.listen(port, '127.0.0.1', () => console.log('Planet Shoes frontend preview: http://127.0.0.1:' + port));
}
