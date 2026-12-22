import { readFile, writeFile, mkdir, copyFile, cp, rm } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { resolvePageSeo, buildRobotsTxt, buildSitemapXml } from './seo.mjs';
import { routeViews, renderPreview, getPreviewCss, PREVIEW_APP_SOURCE } from './preview.mjs';

// Static prerender for the Vercel client preview.
// Reuses the same Blade-without-PHP rendering the local `npm run preview` server uses,
// but writes plain HTML files into dist/ instead of serving HTTP.

const root = fileURLToPath(new URL('../', import.meta.url));
const dist = process.env.PRERENDER_OUT ? path.resolve(process.env.PRERENDER_OUT) : path.join(root, 'dist');

async function copyDir(from, to) {
  await mkdir(path.dirname(to), { recursive: true });
  await cp(from, to, { recursive: true });
}

async function main() {
  const primaryDomain = process.env.VERCEL_PROJECT_PRODUCTION_URL || process.env.VERCEL_URL || 'planet-shoes-purwokerto.vercel.app';
  const siteUrl = 'https://' + primaryDomain.replace(/^https?:\/\//, '');

  await rm(dist, { recursive: true, force: true });
  await mkdir(dist, { recursive: true });

  // Static assets
  await copyDir(path.join(root, 'public/assets'), path.join(dist, 'assets'));
  await copyDir(path.join(root, 'public/fonts'), path.join(dist, 'fonts'));
  await copyFile(path.join(root, 'public/favicon.ico'), path.join(dist, 'favicon.ico'));

  // Client JS modules (preview-app.js imports /resources/js/storefront.js)
  await copyDir(path.join(root, 'resources/js'), path.join(dist, 'resources/js'));

  // Generated CSS bundle and app entry
  await writeFile(path.join(dist, 'preview.css'), await getPreviewCss(), 'utf8');
  await writeFile(path.join(dist, 'preview-app.js'), PREVIEW_APP_SOURCE, 'utf8');

  // Prerendered pages
  const routes = [...routeViews];
  for (const [pathname, view] of routes) {
    const seo = resolvePageSeo(view, new URLSearchParams(), { canonicalUrl: siteUrl, appEnv: 'production', indexable: false });
    const html = await renderPreview(view, 0, { seo });
    const outDir = pathname === '/' ? dist : path.join(dist, pathname);
    await mkdir(outDir, { recursive: true });
    await writeFile(path.join(outDir, 'index.html'), html, 'utf8');
    console.log(`✓ ${pathname}`);
  }

  // 404
  await writeFile(path.join(dist, '404.html'), await readFile(path.join(root, 'resources/views/errors/404.blade.php'), 'utf8'), 'utf8');
  console.log('✓ /404');

  // robots.txt + sitemap.xml (noindex: frontend-only static host, not indexed)
  await writeFile(path.join(dist, 'robots.txt'), buildRobotsTxt({ canonicalUrl: siteUrl, appEnv: 'production', indexable: false }), 'utf8');
  const sitemap = buildSitemapXml({ canonicalUrl: siteUrl, appEnv: 'production', indexable: false });
  await writeFile(path.join(dist, 'sitemap.xml'), sitemap.xml, 'utf8');
  console.log('✓ robots.txt, sitemap.xml');

  console.log(`\nPrerender complete → ${path.relative(root, dist)}/`);
}

main().catch(err => {
  console.error('Prerender failed:', err);
  process.exit(1);
});
