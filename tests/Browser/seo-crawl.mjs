import assert from 'node:assert/strict';
import http from 'node:http';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright';

const origin = 'https://planetshoes.id';
const base = new URL(process.env.STOREFRONT_QA_URL);
const output = process.env.STOREFRONT_QA_OUTPUT;
assert.equal(base.hostname, '127.0.0.1', 'Use the isolated Laravel fixture on loopback');
assert(output, 'Set STOREFRONT_QA_OUTPUT');
await mkdir(output, { recursive: true });

function get(route, host = 'planetshoes.id') {
  assert(route.startsWith('/') && !route.startsWith('//'), 'Only fixture paths may be fetched');
  return new Promise((resolve, reject) => {
    const request = http.get({ hostname: base.hostname, port: base.port, path: route, headers: { Host: host } }, response => {
      const chunks = [];
      response.setEncoding('utf8');
      response.on('data', chunk => chunks.push(chunk));
      response.on('error', reject);
      response.on('end', () => resolve({ status: response.statusCode, headers: response.headers, body: chunks.join('') }));
    });
    request.setTimeout(15000, () => request.destroy(new Error('Timed out fetching ' + route)));
    request.on('error', reject);
  });
}

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_EXE || undefined });
const page = await browser.newPage();
const result = { pages: [], links: [], private: [], optionalMerchantGaps: [] };
const errors = [];
try {
  const sitemap = await get('/sitemap.xml');
  assert.equal(sitemap.status, 200);
  assert.equal(sitemap.headers['set-cookie'], undefined, 'Sitemap must be stateless');
  const urls = await page.evaluate(source => {
    const doc = new DOMParser().parseFromString(source, 'application/xml');
    if (doc.querySelector('parsererror')) throw new Error('Invalid sitemap XML');
    return [...doc.querySelectorAll('urlset > url > loc')].map(node => node.textContent);
  }, sitemap.body);
  assert(urls.length > 0 && new Set(urls).size === urls.length, 'Sitemap should be populated and unique');
  assert(urls.every(url => new URL(url).origin === origin), 'Sitemap contains a foreign origin');
  const sitemapPaths = urls.map(url => url.slice(origin.length));
  const secondaryProducts = sitemapPaths.filter(route => route.startsWith('/produk/') && route.endsWith('?cabang=purbalingga'));
  assert(secondaryProducts.length, 'Fixture must cover a public Purbalingga product');
  assert(sitemapPaths.some(route => route.startsWith('/produk/') && !route.includes('?')), 'Fixture must cover a default-branch product');

  const pages = new Map();
  const publicResponses = new Map();
  const publicPaths = new Set([...sitemapPaths, '/katalog?page=2', '/katalog?category=Sepatu%20Running&page=2']);
  const titles = new Map();
  const descriptions = new Map();
  const toFixturePath = (href, source) => {
    try {
      const url = new URL(href, origin + source);
      return ['http://planetshoes.id', origin].includes(url.origin) ? url.pathname + url.search : null;
    } catch { return null; }
  };

  for (const route of publicPaths) {
    const response = await get(route);
    const html = await page.evaluate(source => {
      const doc = new DOMParser().parseFromString(source, 'text/html');
      const prop = name => doc.querySelector('meta[name="' + name + '"]')?.content ?? '';
      return {
        canonical: [...doc.querySelectorAll('link[rel="canonical"]')].map(link => link.getAttribute('href')),
        title: doc.title.trim(),
        description: prop('description').trim(),
        robots: prop('robots'),
        h1: doc.querySelectorAll('main h1').length,
        links: [...doc.querySelectorAll('a[href]')].map(link => link.getAttribute('href')).filter(href => href && !href.startsWith('#')),
        images: [...doc.images].map(image => ({ src: image.getAttribute('src'), hasAlt: image.hasAttribute('alt') })),
        ogUrl: doc.querySelector('meta[property="og:url"]')?.content,
        schema: [...doc.querySelectorAll('script[type="application/ld+json"]')].map(node => JSON.parse(node.textContent)),
      };
    }, response.body);
    if (!sitemapPaths.includes(route) && html.robots.includes('noindex')) continue;
    const { links, schema, images, ...metadata } = html;
    pages.set(route, links);
    publicResponses.set(route, response.status);
    result.pages.push({ route, status: response.status, ...metadata, linkCount: links.length, imageCount: images.length });
    if (response.status !== 200 || /noindex/i.test((response.headers['x-robots-tag'] ?? '') + html.robots)) errors.push([route, 'Expected indexable HTTP 200']);
    if (html.canonical.length !== 1 || html.canonical[0] !== origin + route || html.ogUrl !== origin + route) errors.push([route, 'Canonical and Open Graph must match the requested URL']);
    if (!html.title || !html.description || html.h1 !== 1) errors.push([route, 'Missing title, description or main heading']);
    if (images.some(image => !image.hasAlt)) errors.push([route, 'Image without alt attribute']);
    if (titles.has(html.title)) errors.push([route, 'Duplicate title also used by ' + titles.get(html.title)]);
    if (descriptions.has(html.description)) errors.push([route, 'Duplicate description also used by ' + descriptions.get(html.description)]);
    titles.set(html.title, route);
    descriptions.set(html.description, route);
    const graph = schema.flatMap(node => node['@graph'] ?? [node]);
    if (!graph.length) errors.push([route, 'Missing JSON-LD']);
    if (route.startsWith('/produk/')) {
      const product = graph.find(node => ['ProductGroup', 'Product'].includes(node['@type']));
      if (!product || product.url !== origin + route || !product.name) errors.push([route, 'Product JSON-LD missing or mismatched']);
      const variants = product?.hasVariant ?? (product ? [product] : []);
      for (const item of variants) {
        const offer = item.offers;
        if (!item.image || !offer) result.optionalMerchantGaps.push({ route, sku: item.sku ?? null, image: Boolean(item.image), offer: Boolean(offer) });
        if (offer && (offer.url !== origin + route || offer.priceCurrency !== 'IDR' || !(Number(offer.price) > 0) ||
          !['https://schema.org/InStock', 'https://schema.org/OutOfStock'].includes(offer.availability))) errors.push([route, 'Invalid offer URL, price, currency or stock status']);
        if (offer?.shippingDetails && !offer.shippingDetails.shippingRate) errors.push([route, 'Shipping structured data contains no rate']);
      }
    }
    if (route === '/cabang') {
      const stores = graph.filter(node => node['@type'] === 'SportingGoodsStore');
      if (!['purwokerto', 'purbalingga'].every(slug => stores.some(store => store.url === origin + '/cabang#' + slug && store.name && store.address?.addressCountry === 'ID'))) {
        errors.push([route, 'Both branch entities must be present']);
      }
    }
  }

  const seenLinks = new Set();
  for (const [source, links] of pages) {
    for (const link of links) {
      const route = toFixturePath(link, source);
      if (!route || seenLinks.has(route)) continue;
      seenLinks.add(route);
      const status = publicResponses.get(route) ?? (await get(route)).status;
      result.links.push({ route, status, from: source });
      if (status >= 400) errors.push([source, 'Broken link ' + route + ' HTTP ' + status]);
      if (/[?&](?:kategori=|category=(?:Running|Futsal|Lifestyle|Sepak(?:%20|\+)Bola)(?:&|$))/i.test(route)) {
        errors.push([source, 'Non-canonical legacy category link ' + route]);
      }
    }
  }
  const depths = new Map([['/', 0]]);
  for (const [source, depth] of depths) {
    for (const link of pages.get(source) ?? []) {
      const route = toFixturePath(link, source);
      if (pages.has(route) && !depths.has(route)) depths.set(route, depth + 1);
    }
  }
  for (const row of result.pages) row.depth = depths.get(row.route) ?? null;

  for (const route of ['/masuk', '/daftar', '/keranjang', '/checkout', '/akun', '/admin', '/admin/login', '/chatbot/status', '/katalog?q=sepatu', '/produk/tidak-ada-seo-qa']) {
    const response = await get(route);
    result.private.push({ route, status: response.status, robots: response.headers['x-robots-tag'] ?? null });
    if (!/noindex/i.test(response.headers['x-robots-tag'] ?? '') || response.status >= 500) errors.push([route, 'Expected noindex response without server error']);
  }
  const robots = await get('/robots.txt');
  const preview = await get('/robots.txt', '127.0.0.1');
  if (robots.status !== 200 || !robots.body.includes('Sitemap: ' + origin + '/sitemap.xml')) errors.push(['/robots.txt', 'Production-shaped robots file missing sitemap declaration']);
  if (!preview.body.includes('Disallow: /') || !preview.headers['x-robots-tag']?.includes('noindex')) errors.push(['/robots.txt', 'Preview robots gate missing']);
} finally {
  await browser.close();
  await writeFile(path.join(output, 'seo-crawl.json'), JSON.stringify({ ...result, errors }, null, 2));
}
assert.deepEqual(errors, []);
console.log(`Validated ${result.pages.length} public pages, ${result.links.length} unique internal links and ${result.private.length} non-indexable routes.`);
