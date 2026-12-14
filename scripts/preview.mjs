import http from 'node:http';
import { readFile, readdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { seoMetadata, resolvePageSeo, buildRobotsTxt, buildSitemapXml } from './seo.mjs';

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

export async function renderPreview(view, depth = 0, context = {}) {
  if (depth > 8 || !/^[a-z0-9]+(?:\.[a-z0-9]+)*$/i.test(view)) throw new Error('Unsupported view');
  let html = await readFile(path.join(views, ...view.split('.')) + '.blade.php', 'utf8');
  const includes = [...html.matchAll(/@include\('([a-z0-9.]+)'\)/gi)];
  for (const match of includes) html = html.replace(match[0], await renderPreview(match[1], depth + 1, context));
  const assets = Object.fromEntries(
    (await readdir(path.join(root, 'public/assets')))
      .filter(name => /^[a-f0-9]{16}\.(png|svg|webp)$/.test(name))
      .map(name => [name, '/assets/' + name]),
  );
  const seo = context.seo || resolvePageSeo(view, context.searchParams || new URLSearchParams(), context.seoOptions || {});
  html = html
    .replaceAll('{!! $seoHead !!}', seo.headHtml)
    .replaceAll('{!! $seoCategoryDirectory !!}', renderCategoryDirectoryHtml())
    .replaceAll('{!! $seoBrandDirectory !!}', renderBrandDirectoryHtml())
    .replaceAll('@json($availableAssets)', JSON.stringify(assets))
    .replace(/@vite\(\['resources\/css\/app\.css', 'resources\/js\/app\.js'\]\)/g, '<link rel="stylesheet" href="/preview.css"><script type="module" src="/preview-app.js"></script>');
  if (/@(?:include|json|vite|extends|section|foreach|php)\b/.test(html) || /\{!!|\{\{/.test(html)) {
    throw new Error('Unsupported Blade directive in preview');
  }
  return html;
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
      response.writeHead(200, { 'Content-Type': 'text/plain; charset=utf-8', 'Cache-Control': 'public, max-age=3600' });
      response.end(request.method === 'HEAD' ? undefined : buildRobotsTxt(seoOptions));
      return;
    }
    if (pathname === '/sitemap.xml') {
      const sitemap = buildSitemapXml(seoOptions);
      const headers = { 'Content-Type': 'application/xml; charset=utf-8', 'Cache-Control': 'public, max-age=3600' };
      if (!sitemap.indexable) headers['X-Robots-Tag'] = 'noindex, nofollow';
      response.writeHead(200, headers);
      response.end(request.method === 'HEAD' ? undefined : sitemap.xml);
      return;
    }
    if (pathname === '/favicon.ico') {
      const icon = await readFile(path.join(root, 'public/favicon.ico'));
      response.writeHead(200, { 'Content-Type': 'image/x-icon', 'Cache-Control': 'public, max-age=86400' });
      response.end(request.method === 'HEAD' ? undefined : icon);
      return;
    }

    let content;
    let type = 'text/html; charset=utf-8';
    const extraHeaders = {};
    const product = pathname.match(/^\/produk\/([a-z0-9-]+)$/i);

    if (routeViews.has(pathname)) {
      const view = routeViews.get(pathname);
      const seo = resolvePageSeo(view, parsedUrl.searchParams, seoOptions);
      if (!seo.indexable) extraHeaders['X-Robots-Tag'] = seo.robots;
      content = await renderPreview(view, 0, { seo, searchParams: parsedUrl.searchParams, seoOptions });
    } else if (product && productIds.has(product[1])) {
      const seo = resolvePageSeo('product', parsedUrl.searchParams, seoOptions);
      if (!seo.indexable) extraHeaders['X-Robots-Tag'] = seo.robots;
      content = await renderPreview('product', 0, { seo, searchParams: parsedUrl.searchParams, seoOptions });
    } else if (pathname === '/preview.css') {
      type = 'text/css; charset=utf-8';
      content = (await Promise.all([
        'storefront.css', 'pages.css', 'home.css', 'navigation.css',
        'interactions.css', 'account.css', 'language.css', 'categories.css', 'editorial.css',
      ].map(file => readFile(path.join(root, 'resources/css', file), 'utf8'))))
        .join('\n')
        .replaceAll('../../public/assets/', '/assets/');
    } else if (pathname === '/preview-app.js') {
      type = 'text/javascript; charset=utf-8';
      content = "import '/resources/js/storefront.js';";
    } else if (/^\/resources\/js\/(storefront|catalog|motion|navigation|taxonomy|home-interactions|brand-logos|account|language|category-rail|brands)\.js$/.test(pathname)) {
      type = 'text/javascript; charset=utf-8';
      content = await readFile(path.join(root, pathname.slice(1)));
    } else if (/^\/assets\/(?:[a-f0-9]{16}\.(?:png|svg|webp)|(?:favicon-32|apple-touch-icon)\.png|og-planet-shoes\.jpg)$/.test(pathname)) {
      type = pathname.endsWith('.svg') ? 'image/svg+xml' : pathname.endsWith('.webp') ? 'image/webp' : pathname.endsWith('.jpg') ? 'image/jpeg' : 'image/png';
      extraHeaders['Cache-Control'] = 'public, max-age=86400';
      content = await readFile(path.join(root, 'public', pathname.slice(1)));
    } else {
      const notFoundHtml = await readFile(path.join(views, 'errors/404.blade.php'), 'utf8');
      response.writeHead(404, { 'Content-Type': type, 'X-Robots-Tag': 'noindex, nofollow' });
      response.end(request.method === 'HEAD' ? undefined : notFoundHtml);
      return;
    }

    response.writeHead(200, { 'Content-Type': type, ...extraHeaders });
    response.end(request.method === 'HEAD' ? undefined : content);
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
