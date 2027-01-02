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
export const routeViews = new Map([
  ['/', 'home'],
  ['/kategori', 'categories'],
  ['/brand', 'brands'],
  ['/tentang', 'about'],
  ['/kebijakan-privasi', 'policies.privacy'],
  ['/syarat-dan-ketentuan', 'policies.terms'],
  ['/kebijakan-retur', 'policies.returns'],
  ['/kebijakan-pengiriman', 'policies.shipping'],
  ['/kebijakan-cookie', 'policies.cookies'],
  ['/kebijakan-garansi', 'policies.warranty'],
  ['/kontak', 'contact'],
  ['/pengaduan', 'complaint'],
  ['/panduan-ukuran', 'sizeguide'],
  ['/kegiatan', 'events'],
  ['/kegiatan/sunday-5k-run', 'event'],
  ['/katalog', 'catalog'],
  ['/keranjang', 'cart'],
  ['/cabang', 'branches'],
  ['/masuk', 'login'],
  ['/daftar', 'register'],
  ['/akun/verifikasi-email', 'authpreview.verifyemail'],
  ['/akun/verifikasi-email/berhasil', 'authpreview.complete'],
  ['/akun/lupa-kata-sandi', 'authpreview.forgot'],
  ['/akun/verifikasi-reset', 'authpreview.verifyreset'],
  ['/akun/reset-kata-sandi', 'authpreview.reset'],
]);
export const PREVIEW_APP_SOURCE = "import '/resources/js/storefront.js';\nif (document.body.dataset.authDemo) import('/resources/js/auth-preview.js').then(({ initAuthPreview }) => initAuthPreview());";
const productIds = new Set();

const templateCache = new Map();
const staticAssetCache = new Map();
const jsModuleCache = new Map();
let assetManifestPromise = null;
let previewCssPromise = null;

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
    return `<section class="category-directory-group"><div class="category-directory-head"><h3>${escapeHtml(group.name)}</h3><span class="category-directory-count">${group.categories.length} kategori</span></div><div class="menu-category-links">${links}</div></section>`;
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

let certificatesCachePromise = null;
async function getPreviewCertificates() {
  if (!certificatesCachePromise) {
    certificatesCachePromise = readFile(path.join(root, 'resources/data/certificates.json'), 'utf8')
      .then(raw => JSON.parse(raw).filter(item => item && item.is_active !== false).sort((a, b) => (a.sort_order || 0) - (b.sort_order || 0)));
  }
  return certificatesCachePromise;
}

function renderAboutCertificatesHtml(certificates) {
  const cards = certificates.map((cert, index) => {
    const media = cert.image_path
      ? `<img class="is-loaded about-cert-photo" src="${escapeHtml(cert.image_path)}" alt="${escapeHtml(cert.name)}" width="312" height="209" loading="lazy" decoding="async">`
      : '<span class="about-cert-placeholder-label">Foto sertifikat</span>';
    return `<article class="about-cert-card" data-carousel-slide data-title="${escapeHtml(cert.name)}" role="group" aria-roledescription="slide" aria-label="${index + 1} dari ${certificates.length}"><div class="about-cert-media">${media}</div><div class="about-cert-body"><h3>${escapeHtml(cert.name)}</h3><p class="about-cert-meta">${escapeHtml(cert.issuer)} · ${escapeHtml(cert.year)}</p><a class="about-cert-cta" href="/sertifikat/${escapeHtml(cert.slug)}">Lihat Selengkapnya</a></div></article>`;
  }).join('');
  return `<section class="about-certificates" id="sertifikat" aria-labelledby="about-certificates-title" data-reveal><h2 id="about-certificates-title" class="about-certificates-heading"><span>Sertifikat Dan Penghargaan</span></h2><div class="about-cert-carousel" data-certificate-carousel aria-roledescription="carousel" aria-label="Sertifikat dan penghargaan Planet Shoes"><button class="about-cert-arrow is-prev" type="button" data-carousel-prev aria-label="Sertifikat sebelumnya"><img class="is-loaded" src="/assets/0031565c4a10c411.svg" data-asset="0031565c4a10c411.svg" alt="" width="57" height="57" decoding="async"></button><div class="about-cert-viewport" data-carousel-viewport tabindex="0" aria-label="Daftar sertifikat dan penghargaan"><div class="about-cert-track" data-carousel-track>${cards}</div></div><button class="about-cert-arrow is-next" type="button" data-carousel-next aria-label="Sertifikat berikutnya"><img class="is-loaded" src="/assets/11c8b3f9730bd81d.svg" data-asset="11c8b3f9730bd81d.svg" alt="" width="57" height="57" decoding="async"></button><p class="sr-only" data-carousel-status aria-live="polite" aria-atomic="true"></p></div></section>`;
}

async function getCompiledTemplate(view, depth = 0) {
  if (depth > 8 || !/^[a-z0-9-]+(?:\.[a-z0-9-]+)*$/i.test(view)) throw new Error('Unsupported view');
  if (templateCache.has(view)) return templateCache.get(view);
  let html = await readFile(path.join(views, ...view.split('.')) + '.blade.php', 'utf8');
  // Static previews have no customer database. The demo account is a regular
  // customer with an empty notification list, and guests see the guest menu.
  if (view === 'partials.header' || view === 'partials.mobilemenu') {
    html = html
      .replace(/@php\b[\s\S]*?@endphp/g, '')
      .replace(/@if \(!empty\(\$pendingNotificationToast\)\)[\s\S]*?<\/div>\s*@endif(?=\s*<a class="skip")/g, '')
      .replace(/@if \(\$headerNotifUnread > 0\)[\s\S]*?@endif/g, '')
      .replace(/@if \(\$headerNotifItems->isNotEmpty\(\)\)[\s\S]*?@else([\s\S]*?)@endif/g, '$1')
      .replace(/@if \(\$headerNotifUnread === 0\) hidden @endif/g, 'hidden')
      .replace(/\{\{ \$headerNotifUnread > 0 [^}]*\}\}/g, '')
      .replace(/\{\{ \$headerNotifUnread > 99 [^}]*\}\}/g, '0')
      .replace(/@if \(\$(?:header|mobile)IsMember\)([\s\S]*?)@endif/g, (_, content) => content.split('@else')[1] ?? '')
      .replace(/\{\{ \$headerIsMember \? [^}]* : '([^']*)' \}\}/g, '$1')
      .replace(/\{\{ \$mobileIsMember \? [^}]* : \$mobileCustomer->email \}\}/g, 'rainer@planetshoes.id')
      .replace(/\{\{ \$mobileIsMember \? [^}]* : '([^']*)' \}\}/g, '$1')
      .replace(/\{\{ \$(?:header|mobile)Customer->name \}\}/g, 'Rainer Simanjuntak')
      .replace('{{ $headerCustomer->email }}', 'rainer@planetshoes.id')
      .replace('{{ $headerInitials }}', 'RS')
      .replace(/\{\{\s*count\(\$headerBrandMenu\)\s*\}\}/g, '49')
      .replace(/\{!!\s*json_encode\(\$headerBrandLogos[^}]*\}\s*!!}/g, '{}')
      .replace(/\{!!\s*json_encode\(\$headerBrandMenu[^}]*\}\s*!!}/g, '[]')
      .replace(/\{!!\s*json_encode\(\$headerBrandLogos[^!]*!!\}/g, '{}')
      .replace(/\{!!\s*json_encode\(\$headerBrandMenu[^!]*!!\}/g, '[]');
  }
  const includes = [...html.matchAll(/@include\('([a-z0-9.-]+)'\)/gi)];
  for (const match of includes) {
    // Database-backed initial content is intentionally empty in static previews.
    const databasePartials = ['partials.catalog-initial', 'partials.catalog-pagination', 'partials.product-initial', 'partials.product-breadcrumb', 'partials.chatbot'];
    const staticPartial = match[1] === 'partials.storehours'
      ? '<p>Konfirmasi jam operasional melalui kontak resmi toko.</p>'
      : match[1] === 'partials.storelocations'
        ? '<p>Purwokerto dan Purbalingga</p>'
        : match[1] === 'partials.about-certificates'
          ? renderAboutCertificatesHtml(await getPreviewCertificates())
          : match[1] === 'partials.cart-initial'
      ? '<div class="page-heading" hidden><div><h1>Keranjang belanja</h1><p id="cart-page-count" class="muted"></p></div><a class="text-link" href="/katalog">Lanjut belanja</a></div><div id="cart-page"><div class="cart-empty"><img class="cart-empty-icon is-loaded" src="/assets/1cad4aecc2d654b0.svg" alt="" width="48" height="48" data-asset="1cad4aecc2d654b0.svg"><h1>Keranjang masih kosong</h1><p>Pilih produk dan ukuran yang kamu perlukan, lalu tambahkan ke keranjang.</p><a class="button cart-empty-cta" href="/katalog">Mulai belanja</a></div></div>'
      : null;
    html = html.replace(match[0], staticPartial !== null ? staticPartial : databasePartials.includes(match[1]) ? '' : await getCompiledTemplate(match[1], depth + 1));
  }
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

export async function getPreviewCss() {
  if (!previewCssPromise) {
    previewCssPromise = Promise.all([
      'storefront-fonts.css', 'storefront.css', 'pages.css', 'home.css', 'navigation.css',
      'interactions.css', 'account.css', 'language.css', 'categories.css', 'editorial.css', 'section-one.css', 'section-two.css', 'section-six.css', 'phase-four.css', 'about.css', 'auth-preview.css', 'policies.css', 'mobile-refinement.css', 'category-menu.css', 'brand-menu.css',
    ].map(file => readFile(path.join(root, 'resources/css', file), 'utf8')))
      .then(chunks => minifyCss(chunks.join('\n').replaceAll('../../public/assets/', '/assets/').replaceAll('../../public/fonts/', '/fonts/')));
  }
  return previewCssPromise;
}

async function getCachedFile(cache, filePath) {
  if (cache.has(filePath)) return cache.get(filePath);
  const content = await readFile(filePath);
  cache.set(filePath, content);
  return content;
}

const ROUTE_STUBS = {
  'customer.login': '/masuk',
  'branch.switch': '/cabang',
  'customer.login.submit': '/masuk',
  'customer.register': '/daftar',
  'customer.register.submit': '/daftar',
  'customer.profile': '/akun',
  'customer.profile.update': '/akun/profil',
  'customer.password.change': '/akun/kata-sandi',
  'customer.logout': '/akun/keluar',
  'customer.password.request': '/akun/lupa-kata-sandi',
  'customer.password.email': '/akun/lupa-kata-sandi',
  'customer.password.reset': '/akun/reset-kata-sandi',
  'customer.password.update': '/akun/reset-kata-sandi',
};

function renderCertificateDetailHtml(certificate, certificates) {
  const index = certificates.findIndex(item => item.slug === certificate.slug);
  const count = certificates.length;
  const prev = count > 1 ? certificates[(index - 1 + count) % count] : null;
  const next = count > 1 ? certificates[(index + 1) % count] : null;
  const media = certificate.image_path
    ? `<img class="is-loaded cert-detail-photo" src="${escapeHtml(certificate.image_path)}" alt="${escapeHtml(certificate.name)}" width="480" height="250" decoding="async">`
    : '<div class="cert-detail-placeholder"><strong>Foto sertifikat</strong><span>Dokumentasi resmi Planet Shoes</span></div>';
  const pagerPrev = prev ? `<a class="cert-detail-pager-link is-prev" href="/sertifikat/${escapeHtml(prev.slug)}" rel="prev"><span class="cert-detail-pager-label">&larr; Sebelumnya</span><strong>${escapeHtml(prev.name)}</strong></a>` : '';
  const pagerNext = next ? `<a class="cert-detail-pager-link is-next" href="/sertifikat/${escapeHtml(next.slug)}" rel="next"><span class="cert-detail-pager-label">Berikutnya &rarr;</span><strong>${escapeHtml(next.name)}</strong></a>` : '';
  const listItems = certificates.map(item => `<li><a href="/sertifikat/${escapeHtml(item.slug)}"${item.slug === certificate.slug ? ' aria-current="page" class="is-current"' : ''}><strong>${escapeHtml(item.name)}</strong><span>${escapeHtml(item.issuer)} · ${escapeHtml(item.year)}</span></a></li>`).join('');
  return `<section class="cert-detail" aria-labelledby="cert-detail-title"><p class="cert-detail-section-title">Sertifikat &amp; Penghargaan</p><article class="cert-detail-card"><div class="cert-detail-media">${media}</div><div class="cert-detail-copy"><h1 id="cert-detail-title" class="cert-detail-title"><span>${escapeHtml(certificate.name)}</span></h1><p class="cert-detail-desc">${escapeHtml(certificate.description)}</p><hr class="cert-detail-divider"><dl class="cert-detail-meta"><div><dd>${escapeHtml(certificate.issuer)}</dd><dt>Penerbit</dt></div><div><dd>${escapeHtml(certificate.year)}</dd><dt>Tahun</dt></div><div><dd>${escapeHtml(certificate.type || 'Sertifikat')}</dd><dt>Jenis</dt></div></dl></div></article><nav class="cert-detail-nav" aria-label="Navigasi sertifikat"><a class="cert-detail-back" href="/tentang#sertifikat">&larr; Kembali ke Tentang Kami</a><div class="cert-detail-pager">${pagerPrev}${pagerNext}</div></nav><section class="cert-detail-more" aria-labelledby="cert-detail-more-title"><h2 id="cert-detail-more-title">Sertifikat &amp; penghargaan lainnya</h2><ul class="cert-detail-list">${listItems}</ul></section></section>`;
}

export async function renderPreview(view, depth = 0, context = {}) {
  let html = await getCompiledTemplate(view, depth);
  if (context.certificate && context.certificates) {
    html = html
      .replace('{{ $certificate->name }}', escapeHtml(context.certificate.name))
      .replace(await getCompiledTemplate('partials.certificate-detail-content'), renderCertificateDetailHtml(context.certificate, context.certificates));
  }
  const assetsJson = await getAssetManifestJson();
  const seo = context.seo || resolvePageSeo(view, context.searchParams || new URLSearchParams(), context.seoOptions || {});
  html = html
    .replaceAll('{!! $seoHead !!}', seo.headHtml)
    .replaceAll('{!! $seoCategoryDirectory !!}', categoryDirectoryHtmlCache)
    .replaceAll('{!! $seoBrandDirectory !!}', brandDirectoryHtmlCache)
    .replace(/@if\(request\(\)->routeIs\('home'\)\)[\s\S]*?@else\b([\s\S]*?)@endif/g, '$1')
    .replace(/@if\(request\(\)->routeIs\('customer\.profile'\)\)[\s\S]*?@else\b([\s\S]*?)@endif/g, '$1')
    .replace(/@vite\(\['resources\/css\/(?:app|home-app)\.css', 'resources\/js\/app\.js'\]\)/g, '<link rel="stylesheet" href="/preview.css"><script type="module" src="/preview-app.js"></script>')
    .replace(/@vite\('resources\/js\/error-language\.js'\)/g, '<script type="module" src="/resources/js/error-language.js"></script>')
    .replace(/@json\(\$availableAssets\)/g, assetsJson)
    .replace(/@isset\(\$mapClientConfig\)[\s\S]*?@endisset\s*/g, '')
    .replace('@json($activeBranch?->slug ?? null)', 'null')
    .replace('{{ json_encode($headerBrandLogos, JSON_UNESCAPED_SLASHES) }}', '{}')
    .replace(/\{\{ route\('branch\.switch', \['branch' => '(purwokerto|purbalingga)'\]\) \}\}/g, '/cabang#$1')
    .replace(/\{\{ \$activeBranch\?->\w+ \?\? '([^']*)' \}\}/g, '$1')
    .replace(/@json\(\$catalogProducts\)/g, '[]')
    .replace(/@json\(\$homeCatalogTotal\s*\?\?\s*0\)/g, '0')
    .replace(/@json\(\['brandNames' => \$homeBrands->pluck\('name'\)->all\(\), 'categories' => \$homeCategories->pluck\('name', 'slug'\)->all\(\)\]\)/g, '{"brandNames":[],"categories":{}}')
    .replace(/@json\(\$events\)/g, '[]')
    .replace(/@json\(\$hasManagedEvents\)/g, 'false')
    .replace(/@json\(\$banners\)/g, '[]')
    .replace(/@json\(\$productReviews\s*\?\?\s*null\)/g, 'null')
    .replace(/@json\(\$product\)/g, '{}')
    .replace(/@json\(\$cartTotals\)/g, '{"lines":[],"quantity":0,"retail_cents":0,"subtotal_cents":0,"discount_cents":0}')
    .replace(/\{\{ auth\('customer'\)->check\(\) \? 'true' : 'false' \}\}/g, context.previewAuth ? 'true' : 'false')
    .replace(/@php\(\$cartIsEmpty[\s\S]*?->isEmpty\(\)\)\s*/g, '')
    .replace(/@if\(\$errors->any\(\) && !\([^<]+<div class="admin-errors" role="alert">\{\{ \$errors->first\(\) \}\}<\/div>@endif/g, '')
    .replace(/@if\(\$errors->any\(\)\)<div class="admin-errors" role="alert">\{\{ \$errors->first\(\) \}\}<\/div>@endif/g, '')
    .replace(/@if\(\$products->isNotEmpty\(\)\)\s*hidden\s*@endif/g, ' hidden')
    // A static preview defaults to the guest state; ?preview_auth=1 enables local-only UI inspection.
    .replace(/@if\s*\(session\('logout_success'\)\)[\s\S]*?@endif/g, '')
    .replace(/@auth\('customer'\)([\s\S]*?)@else([\s\S]*?)@endauth/g, context.previewAuth ? '$1' : '$2')
    .replace(/@if \(request\(\)->routeIs\('customer\.profile'\)\) aria-current="page"@endif/g, '')
    .replace(/\{\{\s*collect\(explode\([\s\S]*?\?\:\s*'PS'\s*\}\}/g, 'RS')
    .replace(/\{\{\s*auth\('customer'\)->user\(\)->name\s*\}\}/g, 'Rainer Simanjuntak')
    .replace(/\{\{\s*auth\('customer'\)->user\(\)->email\s*\}\}/g, 'rainer@planetshoes.id')
    .replace(/@csrf\b/g, '')
    .replace(/href="\/akun#(?:pesanan|pengaduan|alamat)"/g, 'href="/masuk"')
    .replace(/<meta name="csrf-token" content="\{\{ csrf_token\(\) \}\}">/g, '')
    .replace(/\{\{\s*route\(\s*'([a-z0-9._-]+)'\s*\)\s*\}\}/gi, (match, name) => ROUTE_STUBS[name] ?? '#')
    .replace(/\{\{\s*csrf_token\(\)\s*\}\}/g, 'preview-csrf-token')
    .replace(/\{\{\s*old\(\s*'[a-z0-9_-]+'\s*\)\s*\}\}/gi, '')
    .replace(/\{\{\s*session\(\s*'status'\s*\)\s*\}\}/g, '')
    .replace(/\{\{\s*\$[a-zA-Z0-9_]+(?:->[a-zA-Z0-9_]+)?\s*\}\}/g, '')
    .replace(/\{\{\s*\$[a-zA-Z0-9_]+\?->[a-zA-Z0-9_]+\s*\}\}/g, '');
  if (/@(?:include|json|vite|extends|section|foreach|php|auth|guest|endauth|endguest|csrf|if|else|endif)\b/.test(html) || /\{!!|\{\{/.test(html)) {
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
    const certMatch = pathname.match(/^\/sertifikat\/([a-z0-9-]+)$/i);

    const previewAuth = !seoOptions.indexable && parsedUrl.searchParams.get('preview_auth') === '1';

    if (routeViews.has(pathname)) {
      const view = routeViews.get(pathname);
      const seo = resolvePageSeo(view, parsedUrl.searchParams, seoOptions);
      if (!seo.indexable) extraHeaders['X-Robots-Tag'] = seo.robots;
      content = await renderPreview(view, 0, { seo, searchParams: parsedUrl.searchParams, seoOptions, previewAuth });
    } else if (certMatch) {
      const certificates = await getPreviewCertificates();
      const certificate = certificates.find(item => item.slug === certMatch[1]);
      if (!certificate) {
        const notFoundHtml = await renderPreview('errors.404');
        await sendResponse(request, response, 404, { 'Content-Type': type, 'X-Robots-Tag': 'noindex, nofollow' }, notFoundHtml);
        return;
      }
      const seo = resolvePageSeo('certificate', parsedUrl.searchParams, seoOptions);
      if (!seo.indexable) extraHeaders['X-Robots-Tag'] = seo.robots;
      content = await renderPreview('certificate', 0, { seo, searchParams: parsedUrl.searchParams, seoOptions, previewAuth, certificate, certificates });
    } else if (product && productIds.has(product[1])) {
      const seo = resolvePageSeo('product', parsedUrl.searchParams, seoOptions);
      if (!seo.indexable) extraHeaders['X-Robots-Tag'] = seo.robots;
      content = await renderPreview('product', 0, { seo, searchParams: parsedUrl.searchParams, seoOptions, previewAuth });
    } else if (pathname === '/preview.css') {
      type = 'text/css; charset=utf-8';
      extraHeaders['Cache-Control'] = 'no-store';
      content = await getPreviewCss();
    } else if (pathname === '/preview-app.js') {
      type = 'text/javascript; charset=utf-8';
      extraHeaders['Cache-Control'] = 'no-store';
      content = PREVIEW_APP_SOURCE;
    } else if (/^\/resources\/js\/(?:storefront|cookie-consent|catalog|motion|about-motion|navigation|taxonomy|home-interactions|brand-logos|brand-logo-map|map-picker|date-picker|notifications|password-toggle|chatbot|account|auth-preview|auth-preview-state|password-policy|language|error-language|category-rail|brands|branch|components\/(?:product\/(?:ProductCard|ProductGrid|ProductDetail|ProductImageGallery|ProductPlaceholder|ProductVariantSelector|ProductQuantitySelector)|cart\/(?:CartItem|CartSummary)|checkout\/(?:CheckoutFlow|OrderSummary)))\.js$/.test(pathname)) {
      type = 'text/javascript; charset=utf-8';
      extraHeaders['Cache-Control'] = 'no-store';
      content = await getCachedFile(jsModuleCache, path.join(root, pathname.slice(1)));
    } else if (/^\/fonts\/(?:montserrat\/(?:400|500|600|700|800|800-italic)|bebas-neue\/400)\.woff2$/.test(pathname)) {
      type = 'font/woff2';
      extraHeaders['Cache-Control'] = 'public, max-age=31536000';
      content = await getCachedFile(staticAssetCache, path.join(root, 'public', pathname.slice(1)));
    } else if (/^\/assets\/(?:[a-f0-9]{16}(?:-\d+)?\.(?:png|svg|webp)|(?:favicon-32|apple-touch-icon)\.png|og-planet-shoes\.jpg)$/.test(pathname)) {
      type = pathname.endsWith('.svg') ? 'image/svg+xml' : pathname.endsWith('.webp') ? 'image/webp' : pathname.endsWith('.jpg') ? 'image/jpeg' : 'image/png';
      extraHeaders['Cache-Control'] = 'public, max-age=86400';
      content = await getCachedFile(staticAssetCache, path.join(root, 'public', pathname.slice(1)));
    } else {
      const notFoundHtml = await renderPreview('errors.404');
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
  return http.createServer((req, res) => handlePreviewRequest(req, res, { indexable: false }));
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const port = Number(process.env.PORT || 4173);
  const server = createPreviewServer();
  server.on('error', error => { console.error(error.message); process.exitCode = 1; });
  server.listen(port, '127.0.0.1', () => console.log('Planet Shoes frontend preview: http://127.0.0.1:' + port));
}
