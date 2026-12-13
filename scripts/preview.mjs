import http from 'node:http';
import { readFile, readdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../', import.meta.url));
const views = path.join(root, 'resources/views');
const routeViews = new Map([['/', 'home'], ['/kategori', 'categories'], ['/brand', 'brands'], ['/tentang', 'about'], ['/kegiatan', 'events'], ['/kegiatan/sunday-5k-run', 'event'], ['/katalog', 'catalog'], ['/keranjang', 'cart'], ['/cabang', 'branches'], ['/masuk', 'login'], ['/daftar', 'register']]);
const productIds = new Set();

export async function renderPreview(view, depth = 0) {
  if (depth > 8 || !/^[a-z]+(?:\.[a-z]+)*$/.test(view)) throw new Error('Unsupported view');
  let html = await readFile(path.join(views, ...view.split('.')) + '.blade.php', 'utf8');
  const includes = [...html.matchAll(/@include\('([a-z.]+)'\)/g)];
  for (const match of includes) html = html.replace(match[0], await renderPreview(match[1], depth + 1));
  const assets = Object.fromEntries((await readdir(path.join(root, 'public/assets'))).filter(name => /^[a-f0-9]{16}\.(png|svg|webp)$/.test(name)).map(name => [name, '/assets/' + name]));
  html = html.replaceAll('@json($availableAssets)', JSON.stringify(assets))
    .replace(/@vite\(\['resources\/css\/app\.css', 'resources\/js\/app\.js'\]\)/g, '<link rel="stylesheet" href="/preview.css"><script type="module" src="/preview-app.js"></script>');
  if (/@(?:include|json|vite|extends|section|foreach|php)\b/.test(html)) throw new Error('Unsupported Blade directive in preview');
  return html;
}

export async function handlePreviewRequest(request, response) {
    response.setHeader('X-Content-Type-Options', 'nosniff');
    response.setHeader('Cache-Control', 'no-store');
    if (!['GET', 'HEAD'].includes(request.method)) {
      response.writeHead(405, { Allow: 'GET, HEAD' }); response.end('Method not allowed'); return;
    }
    try {
      const pathname = decodeURIComponent(new URL(request.url, 'http://127.0.0.1').pathname);
      let content;
      let type = 'text/html; charset=utf-8';
      const product = pathname.match(/^\/produk\/([a-z]+)$/);
      if (routeViews.has(pathname)) content = await renderPreview(routeViews.get(pathname));
      else if (product && productIds.has(product[1])) content = await renderPreview('product');
      else if (pathname === '/preview.css') {
        type = 'text/css; charset=utf-8';
        content = (await Promise.all(['storefront.css', 'pages.css', 'home.css', 'navigation.css', 'interactions.css', 'account.css', 'language.css', 'categories.css', 'editorial.css'].map(file => readFile(path.join(root, 'resources/css', file), 'utf8')))).join('\n').replaceAll('../../public/assets/', '/assets/');
      } else if (pathname === '/preview-app.js') {
        type = 'text/javascript; charset=utf-8';
        content = "import '/resources/js/storefront.js';";
      } else if (/^\/resources\/js\/(storefront|catalog|motion|navigation|taxonomy|home-interactions|brand-logos|account|language|category-rail|brands)\.js$/.test(pathname)) {
        type = 'text/javascript; charset=utf-8'; content = await readFile(path.join(root, pathname.slice(1)));
      } else if (/^\/assets\/[a-f0-9]{16}\.(png|svg|webp)$/.test(pathname)) {
        type = pathname.endsWith('.svg') ? 'image/svg+xml' : pathname.endsWith('.webp') ? 'image/webp' : 'image/png';
        content = await readFile(path.join(root, 'public', pathname.slice(1)));
      } else {
        response.writeHead(404, { 'Content-Type': type }); response.end('<h1>Halaman tidak ditemukan</h1><a href="/">Kembali ke beranda</a>'); return;
      }
      response.writeHead(200, { 'Content-Type': type });
      response.end(request.method === 'HEAD' ? undefined : content);
    } catch (error) {
      const status = error instanceof URIError ? 400 : error.code === 'ENOENT' ? 404 : 500;
      response.writeHead(status, { 'Content-Type': 'text/plain; charset=utf-8' });
      response.end(status === 500 ? 'Preview tidak dapat dimuat. Periksa terminal.' : 'Halaman tidak ditemukan.');
      if (status === 500) console.error(error);
    }
}

export function createPreviewServer() {
  return http.createServer(handlePreviewRequest);
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const port = Number(process.env.PORT || 4173);
  const server = createPreviewServer();
  server.on('error', error => { console.error(error.message); process.exitCode = 1; });
  server.listen(port, '127.0.0.1', () => console.log('Planet Shoes frontend preview: http://127.0.0.1:' + port));
}
