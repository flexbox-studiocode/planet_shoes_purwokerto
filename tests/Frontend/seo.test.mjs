import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile, stat } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { handlePreviewRequest } from '../../scripts/preview.mjs';
import { resolvePageSeo, buildRobotsTxt, buildSitemapXml, seoMetadata } from '../../scripts/seo.mjs';

const root = fileURLToPath(new URL('../../', import.meta.url));
const prodOptions = { appEnv: 'production', canonicalUrl: 'https://planetshoes.example.id' };

async function request(url, method = 'GET', seoOptions = {}) {
  const result = { status: 200, headers: {}, body: '' };
  await handlePreviewRequest({ url, method }, {
    setHeader(name, value) { result.headers[name.toLowerCase()] = value; },
    writeHead(status, headers = {}) {
      result.status = status;
      for (const [name, value] of Object.entries(headers)) this.setHeader(name, value);
    },
    end(body) { result.body = body === undefined ? '' : body.toString(); },
  }, seoOptions);
  return result;
}

test('indexable public pages emit unique titles, meta descriptions, canonicals, and Open Graph in production mode', async () => {
  const publicRoutes = [
    '/', '/kategori', '/brand', '/katalog', '/cabang', '/tentang',
    '/kontak', '/panduan-ukuran', '/kegiatan', '/kegiatan/sunday-5k-run',
    '/kebijakan-privasi', '/syarat-dan-ketentuan', '/kebijakan-retur',
    '/kebijakan-pengiriman', '/kebijakan-cookie', '/kebijakan-garansi',
  ];
  const titles = new Set();
  const descriptions = new Set();

  for (const route of publicRoutes) {
    const res = await request(route, 'GET', prodOptions);
    assert.equal(res.status, 200, route);
    const title = res.body.match(/<title>([^<]+)<\/title>/)?.[1];
    const desc = res.body.match(/<meta name="description" content="([^"]+)">/)?.[1];
    const robots = res.body.match(/<meta name="robots" content="([^"]+)">/)?.[1];
    const canonical = res.body.match(/<link rel="canonical" href="([^"]+)">/)?.[1];
    assert.ok(title, route);
    assert.ok(desc, route);
    assert.equal(robots, 'index, follow, max-image-preview:large', route);
    assert.equal(canonical, 'https://planetshoes.example.id' + route, route);
    assert.match(res.body, /<meta property="og:title" content="/, route);
    assert.match(res.body, /<meta property="og:image" content="https:\/\/planetshoes\.example\.id\/assets\/og-planet-shoes\.jpg">/, route);
    assert.doesNotMatch(res.body, /127\.0\.0\.1|localhost/, route);
    titles.add(title);
    descriptions.add(desc);
  }

  assert.equal(titles.size, publicRoutes.length);
  assert.equal(descriptions.size, publicRoutes.length);
});

test('non-production local mode enforces noindex and never emits localhost canonicals or sitemap URLs', async () => {
  const res = await request('/', 'GET', {});
  assert.equal(res.status, 200);
  assert.equal(res.headers['x-robots-tag'], 'noindex, nofollow');
  assert.match(res.body, /<meta name="robots" content="noindex, nofollow">/);
  assert.doesNotMatch(res.body, /<link rel="canonical"/);
  assert.doesNotMatch(res.body, /application\/ld\+json/);

  assert.equal(buildRobotsTxt({}), 'User-agent: *\nDisallow: /\n');
  const sitemap = buildSitemapXml({});
  assert.equal(sitemap.indexable, false);
  assert.doesNotMatch(sitemap.xml, /<url>/);
  assert.doesNotMatch(sitemap.xml, /localhost|127\.0\.0\.1/);
});

test('utility, auth, search, and faceted filter URLs are marked noindex without duplicate canonicalization', () => {
  for (const [page, query, expectedRobots, expectedCanonical] of [
    ['cart', '', 'noindex, follow', '/keranjang'],
    ['login', '', 'noindex, nofollow', '/masuk'],
    ['register', '', 'noindex, nofollow', '/daftar'],
    ['catalog', 'q=sepatu+running', 'noindex, follow', '/katalog'],
    ['catalog', 'category=Running&sort=low', 'noindex, follow', '/katalog?category=Running'],
    ['catalog', 'brand=Nike', 'noindex, follow', '/brand?brand=Nike'],
    ['catalog', 'category=Running', 'index, follow, max-image-preview:large', '/katalog?category=Running'],
    ['brands', 'brand=Adidas', 'index, follow, max-image-preview:large', '/brand'],
    ['brands', 'brand=Ortuseight', 'index, follow, max-image-preview:large', '/brand?brand=Ortuseight'],
    ['brands', 'brand=UnknownBrand', 'noindex, follow', '/brand'],
  ]) {
    const seo = resolvePageSeo(page, new URLSearchParams(query), prodOptions);
    assert.equal(seo.robots, expectedRobots, `${page}?${query}`);
    assert.equal(seo.canonicalPath, expectedCanonical, `${page}?${query}`);
  }
});

test('structured data JSON-LD parses cleanly and matches visible business facts', async () => {
  const home = await request('/', 'GET', prodOptions);
  const homeLd = JSON.parse(home.body.match(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/)[1]);
  const types = homeLd['@graph'].map(item => item['@type']);
  assert.deepEqual(types, ['Organization', 'WebSite', 'SportingGoodsStore']);
  assert.equal(homeLd['@graph'][1].potentialAction.target.urlTemplate, 'https://planetshoes.example.id/katalog?q={search_term_string}');

  const branches = await request('/cabang', 'GET', prodOptions);
  const branchLd = JSON.parse(branches.body.match(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/)[1]);
  assert.equal(branchLd['@graph'].filter(item => item['@type'] === 'SportingGoodsStore').length, 2);

  const about = await request('/tentang', 'GET', prodOptions);
  const aboutLd = JSON.parse(about.body.match(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/)[1]);
  const faq = aboutLd['@graph'].find(item => item['@type'] === 'FAQPage');
  assert.equal(faq.mainEntity.length, 3);

  const categories = await request('/kategori', 'GET', prodOptions);
  const catLd = JSON.parse(categories.body.match(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/)[1]);
  const itemList = catLd['@graph'].find(item => item['@type'] === 'CollectionPage').mainEntity;
  assert.equal(itemList.numberOfItems, 23);

  const contact = await request('/kontak', 'GET', prodOptions);
  const contactLd = JSON.parse(contact.body.match(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/)[1]);
  assert.deepEqual(contactLd['@graph'].map(item => item['@type']), ['ContactPage', 'BreadcrumbList']);

  for (const route of ['/panduan-ukuran', '/kebijakan-privasi', '/syarat-dan-ketentuan', '/kebijakan-retur', '/kebijakan-pengiriman', '/kebijakan-cookie', '/kebijakan-garansi']) {
    const res = await request(route, 'GET', prodOptions);
    const ld = JSON.parse(res.body.match(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/)[1]);
    assert.deepEqual(ld['@graph'].map(item => item['@type']), ['WebPage', 'BreadcrumbList'], route);
  }
});

test('robots.txt, sitemap.xml, redirects, 404, and SSR crawlable links work as specified', async () => {
  const robots = await request('/robots.txt', 'GET', prodOptions);
  assert.equal(robots.status, 200);
  assert.equal(robots.headers['content-type'], 'text/plain; charset=utf-8');
  assert.match(robots.body, /Sitemap: https:\/\/planetshoes\.example\.id\/sitemap\.xml/);
  assert.doesNotMatch(robots.body, /Disallow: \/keranjang|Disallow: \/masuk/);

  const sitemap = await request('/sitemap.xml', 'GET', prodOptions);
  assert.equal(sitemap.status, 200);
  assert.equal(sitemap.headers['content-type'], 'application/xml; charset=utf-8');
  assert.match(sitemap.body, /<loc>https:\/\/planetshoes\.example\.id\/<\/loc>/);
  assert.match(sitemap.body, /<loc>https:\/\/planetshoes\.example\.id\/katalog\?category=Sepak%20Bola<\/loc>/);
  assert.match(sitemap.body, /<loc>https:\/\/planetshoes\.example\.id\/brand\?brand=Nike<\/loc>/);
  assert.doesNotMatch(sitemap.body, /brand=Adidas|<loc>[^<]*\/keranjang|<loc>[^<]*\/masuk|<loc>[^<]*\/daftar/);

  const loginRedirect = await request('/login', 'GET', prodOptions);
  assert.equal(loginRedirect.status, 301);
  assert.equal(loginRedirect.headers.location, '/masuk');

  const registerRedirect = await request('/register', 'GET', prodOptions);
  assert.equal(registerRedirect.status, 301);
  assert.equal(registerRedirect.headers.location, '/daftar');

  const notFound = await request('/produk/tidak-ada', 'GET', prodOptions);
  assert.equal(notFound.status, 404);
  assert.equal(notFound.headers['x-robots-tag'], 'noindex, nofollow');
  assert.match(notFound.body, /<meta name="robots" content="noindex, nofollow">/);

  const kategoriHtml = (await request('/kategori', 'GET', prodOptions)).body;
  for (const group of seoMetadata.categoryGroups) {
    for (const cat of group.categories) {
      assert.match(kategoriHtml, new RegExp(`href="/katalog\\?category=${encodeURIComponent(cat.value).replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}"`), cat.value);
    }
  }

  const brandHtml = (await request('/brand', 'GET', prodOptions)).body;
  for (const brand of seoMetadata.brands) {
    assert.match(brandHtml, new RegExp(`href="/brand\\?brand=${encodeURIComponent(brand).replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}"`), brand);
  }

  const homeHtml = (await request('/', 'GET', prodOptions)).body;
  assert.match(homeHtml, /<link rel="preload" as="image" href="\/assets\/0b7cccd73f176122\.webp"/);
  assert.match(homeHtml, /<link rel="preload" as="image" href="\/assets\/28666f20069ebe6b\.webp" media="\(max-width: 760px\)"/);
  assert.match(homeHtml, /<picture class="home-banner-art">/);

  for (const assetUrl of ['/favicon.ico', '/assets/favicon-32.png', '/assets/apple-touch-icon.png', '/assets/og-planet-shoes.jpg']) {
    const assetRes = await request(assetUrl, 'HEAD', prodOptions);
    assert.equal(assetRes.status, 200, assetUrl);
  }

  const manifestText = await readFile(path.join(root, 'resources/views/home.blade.php'), 'utf8');
  assert.ok(manifestText.includes('0b7cccd73f176122.webp'));
  assert.ok((await stat(path.join(root, 'public/assets/0b7cccd73f176122.webp'))).size > 0);
});


test('explicit indexing cannot override a preview environment or non-production origin', () => {
  for (const options of [
    { appEnv: 'local', canonicalUrl: 'https://planetshoes.id', indexable: true },
    { appEnv: 'production', canonicalUrl: 'https://planet-shoes.vercel.app', indexable: true },
    { appEnv: 'production', canonicalUrl: 'http://planetshoes.id', indexable: true },
  ]) {
    const seo = resolvePageSeo('home', new URLSearchParams(), options);
    assert.equal(seo.robots, 'noindex, nofollow');
    assert.equal(seo.canonicalUrl, null);
    assert.equal(buildSitemapXml(options).indexable, false);
  }
});

test('catalog pagination, canonical header brand links, and explicit image dimensions pass SEO guards', async () => {
  const page2 = resolvePageSeo('catalog', new URLSearchParams('page=2'), prodOptions);
  assert.equal(page2.robots, 'index, follow, max-image-preview:large');
  assert.equal(page2.canonicalPath, '/katalog?page=2');
  assert.match(page2.title, /^Halaman 2 — /);

  const page1 = resolvePageSeo('catalog', new URLSearchParams('page=1'), prodOptions);
  assert.equal(page1.robots, 'noindex, follow');
  assert.equal(page1.canonicalPath, '/katalog');

  const badPage = resolvePageSeo('catalog', new URLSearchParams('page=abc'), prodOptions);
  assert.equal(badPage.robots, 'noindex, follow');
  assert.equal(badPage.canonicalPath, '/katalog');

  const headerBlade = await readFile(path.join(root, 'resources/views/partials/header.blade.php'), 'utf8');
  assert.doesNotMatch(headerBlade, /href="\/katalog\?brand=/, 'Header brand links should target canonical /brand?brand= URLs');

  const homeRes = await request('/', 'GET', prodOptions);
  const homeImgs = homeRes.body.match(/<img\b[^>]*>/gi) || [];
  assert.ok(homeImgs.length > 10);
  for (const tag of homeImgs) {
    assert.match(tag, /\balt="/, `Missing alt on ${tag}`);
    assert.match(tag, /\bwidth="/, `Missing width on ${tag}`);
    assert.match(tag, /\bheight="/, `Missing height on ${tag}`);
  }
});
