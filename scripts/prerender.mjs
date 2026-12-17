import { readFile, readdir, writeFile, mkdir, copyFile, cp, rm } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { seoMetadata, resolvePageSeo, buildRobotsTxt, buildSitemapXml } from './seo.mjs';

// Static prerender for the Vercel client preview.
// Reuses the same Blade-without-PHP rendering the local `npm run preview` server uses,
// but writes plain HTML files into dist/ instead of serving HTTP.

const root = fileURLToPath(new URL('../', import.meta.url));
const views = path.join(root, 'resources/views');
const dist = process.env.PRERENDER_OUT ? path.resolve(process.env.PRERENDER_OUT) : path.join(root, 'dist');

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

const previewCssFiles = [
  'storefront.css', 'pages.css', 'home.css', 'navigation.css',
  'interactions.css', 'account.css', 'language.css', 'categories.css', 'editorial.css',
];

const templateCache = new Map();

function escapeHtml(value) {
  return String(value)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
}

async function getCompiledTemplate(view, depth = 0) {
  if (depth > 8 || !/^[a-z0-9]+(?:\.[a-z0-9]+)*$/i.test(view)) throw new Error('Unsupported view');
  if (templateCache.has(view)) return templateCache.get(view);
  let html = await readFile(path.join(views, ...view.split('.')) + '.blade.php', 'utf8');
  for (const match of [...html.matchAll(/@include\('([a-z0-9.]+)'\)/gi)]) {
    html = html.replace(match[0], await getCompiledTemplate(match[1], depth + 1));
  }
  templateCache.set(view, html);
  return html;
}

function renderCategoryDirectoryHtml() {
  return seoMetadata.categoryGroups.map(group => {
    const links = group.categories
      .map(cat => `<a href="/katalog?category=${encodeURIComponent(cat.value)}">${escapeHtml(cat.label)}</a>`)
      .join('');
    return `<section class="category-directory-group"><h3>${escapeHtml(group.name)}</h3><div class="menu-category-links">${links}</div></section>`;
  }).join('');
}

function renderBrandDirectoryHtml() {
  return seoMetadata.brands.map(name => {
    const href = `/brand?brand=${encodeURIComponent(name)}`;
    return `<a class="brand-directory-item" href="${href}"><span class="brand-tile brand-${escapeHtml(name.toLowerCase().replaceAll(' ', '-'))}"><span class="brand-name">${escapeHtml(name)}</span></span><span class="brand-caption">${escapeHtml(name)}</span></a>`;
  }).join('');
}

const categoryDirectoryHtml = renderCategoryDirectoryHtml();
const brandDirectoryHtml = renderBrandDirectoryHtml();

let assetManifestJsonPromise = null;
function getAssetManifestJson() {
  assetManifestJsonPromise ||= readdir(path.join(root, 'public/assets')).then(entries =>
    JSON.stringify(Object.fromEntries(
      entries
        .filter(name => /^[a-f0-9]{16}\.(png|svg|webp)$/.test(name))
        .map(name => [name, '/assets/' + name]),
    )),
  );
  return assetManifestJsonPromise;
}

function minifyCss(css) {
  return css
    .replace(/\/\*[\s\S]*?\*\//g, '')
    .replace(/\s*\r?\n\s*/g, '\n')
    .replace(/\n+/g, '\n')
    .trim();
}

function getPreviewCss() {
  return Promise.all(previewCssFiles.map(file => readFile(path.join(root, 'resources/css', file), 'utf8')))
    .then(chunks => minifyCss(chunks.join('\n').replaceAll('../../public/assets/', '/assets/')));
}

async function renderPage(view, { seo, searchParams = new URLSearchParams(), productCatalogPreview = false } = {}) {
  let html = await getCompiledTemplate(view);
  const assetsJson = await getAssetManifestJson();
  const resolvedSeo = seo || resolvePageSeo(view, searchParams, {});
  html = html
    .replaceAll('{!! $seoHead !!}', resolvedSeo.headHtml)
    .replaceAll('{!! $seoCategoryDirectory !!}', categoryDirectoryHtml)
    .replaceAll('{!! $seoBrandDirectory !!}', brandDirectoryHtml)
    .replace(/@vite\(\['resources\/css\/app\.css', 'resources\/js\/app\.js'\]\)/g, '<link rel="stylesheet" href="/preview.css"><script type="module" src="/preview-app.js"></script>')
    .replace(/@json\(\$availableAssets\)/g, assetsJson);
  if (productCatalogPreview) {
    html = html.replace('<html lang="id">', '<html lang="id" data-product-catalog-preview="true">');
  }
  if (/@(?:include|json|vite|extends|section|foreach|php)\b/.test(html) || /\{!!|\{\{/.test(html)) {
    throw new Error(`Unsupported Blade directive left in ${view}`);
  }
  return html;
}

async function copyDir(from, to) {
  await mkdir(path.dirname(to), { recursive: true });
  await cp(from, to, { recursive: true });
}

async function main() {
  const productCatalogPreview = process.argv.includes('--product-preview');
  const primaryDomain = process.env.VERCEL_PROJECT_PRODUCTION_URL || process.env.VERCEL_URL || 'planet-shoes-purwokerto.vercel.app';
  const siteUrl = 'https://' + primaryDomain.replace(/^https?:\/\//, '');

  await rm(dist, { recursive: true, force: true });
  await mkdir(dist, { recursive: true });

  // Static assets
  await copyDir(path.join(root, 'public/assets'), path.join(dist, 'assets'));
  await copyFile(path.join(root, 'public/favicon.ico'), path.join(dist, 'favicon.ico'));

  // Client JS modules (preview-app.js imports /resources/js/storefront.js)
  await copyDir(path.join(root, 'resources/js'), path.join(dist, 'resources/js'));

  if (productCatalogPreview) {
    await copyDir(path.join(root, 'public/preview/product-catalog/assets'), path.join(dist, 'preview/product-catalog/assets'));
  }

  // Generated CSS bundle and app entry
  await writeFile(path.join(dist, 'preview.css'), await getPreviewCss(), 'utf8');
  await writeFile(path.join(dist, 'preview-app.js'), "import '/resources/js/storefront.js';", 'utf8');

  // Prerendered pages
  const routes = [...routeViews];
  if (productCatalogPreview) {
    const { PREVIEW_PRODUCT_SLUGS } = await import('../resources/js/preview/product-catalog/catalog.preview.data.js');
    for (const slug of PREVIEW_PRODUCT_SLUGS) routes.push([`/produk/${slug}`, 'product']);
    routes.push(['/checkout', 'preview.checkout']);
  }
  for (const [pathname, view] of routes) {
    const seo = resolvePageSeo(view, new URLSearchParams(), { canonicalUrl: siteUrl, appEnv: 'production', indexable: false });
    const html = await renderPage(view, { seo, productCatalogPreview });
    const outDir = pathname === '/' ? dist : path.join(dist, pathname);
    await mkdir(outDir, { recursive: true });
    await writeFile(path.join(outDir, 'index.html'), html, 'utf8');
    console.log(`✓ ${pathname}`);
  }

  // 404
  await writeFile(path.join(dist, '404.html'), await getCompiledTemplate('errors.404'), 'utf8');
  console.log('✓ /404');

  // robots.txt + sitemap.xml (noindex: client preview, not indexed)
  await writeFile(path.join(dist, 'robots.txt'), buildRobotsTxt({ canonicalUrl: siteUrl, appEnv: 'production', indexable: false }), 'utf8');
  const sitemap = buildSitemapXml({ canonicalUrl: siteUrl, appEnv: 'production', indexable: false });
  await writeFile(path.join(dist, 'sitemap.xml'), sitemap.xml, 'utf8');
  console.log('✓ robots.txt, sitemap.xml');

  console.log(`\nPrerender complete → ${path.relative(root, dist)}/`);
  if (productCatalogPreview) console.log('Product catalog preview: enabled (simulated cart + checkout)');
}

main().catch(err => {
  console.error('Prerender failed:', err);
  process.exit(1);
});