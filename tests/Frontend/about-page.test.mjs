import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile, stat } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { handlePreviewRequest } from '../../scripts/preview.mjs';
import { translate } from '../../resources/js/language.js';

const root = fileURLToPath(new URL('../../', import.meta.url));

async function request(url, method = 'GET') {
  const result = { status: 200, headers: {}, body: '' };
  await handlePreviewRequest({ url, method }, {
    setHeader(name, value) { result.headers[name.toLowerCase()] = value; },
    writeHead(status, headers = {}) {
      result.status = status;
      for (const [name, value] of Object.entries(headers)) this.setHeader(name, value);
    },
    end(chunk) { result.body = chunk === undefined ? '' : chunk.toString(); },
  });
  return result;
}

test('/tentang renders redesigned Figma sections including certificate cards and detail links', async () => {
  const res = await request('/tentang');
  assert.equal(res.status, 200);

  for (const snippet of [
    'about-redesign',
    'PROFIL TOKO',
    'Kenali Planet Shoes.',
    'data-count-to="100" data-count-suffix="%"',
    'data-count-to="20" data-count-suffix="+"',
    '9.00 - 21.00',
    'Produk Original &amp; Bergaransi',
    'Brand Olahraga &amp; Lifestyle',
    'Buka Setiap Hari di Purwokerto',
    '&gt;2019',
    '&gt;2021',
    '&gt;2023',
    '&gt;2026',
    'Purwokerto',
    'data-count-to="89" data-count-suffix="K+"',
    'data-count-to="3"',
    'Era Digital',
    'aria-label="Planet Shoes Ngangeni"',
    '&ldquo;Planet Shoes',
    'Ngangeni&rdquo;',
    'data-certificate-carousel',
    'Sertifikat Dan Penghargaan',
    'about-cert-card',
    'Lihat Selengkapnya',
    'href="/sertifikat/mitra-resmi-produk-original"',
    'data-carousel-prev',
    'data-carousel-next',
    '0031565c4a10c411.svg',
    '11c8b3f9730bd81d.svg',
    'Jam buka',
    'WhatsApp',
    'data-branch-location-link',
    '@planetshoespwt.id',
    'Lihat Instagram',
    'Belanja di website',
    'Bagaimana cara membeli?',
    'Bagaimana mengecek pesanan?',
    'Butuh bantuan?',
    'href="/cabang"',
    'href="/katalog"',
    'href="/pengaduan"',
    'href="https://wa.me/628981103354"',
    'href="https://www.instagram.com/planetshoespwt.id/"',
  ]) {
    assert.ok(res.body.includes(snippet), `Missing expected content: ${snippet}`);
  }
});

test('/sertifikat/{slug} renders detail page and unknown slug returns 404', async () => {
  const res = await request('/sertifikat/mitra-resmi-produk-original');
  assert.equal(res.status, 200);
  for (const snippet of [
    'cert-detail-card',
    'Sertifikat Kemitraan Resmi',
    'Mitra Distribusi Brand Resmi',
    '2024',
    'Brand / Mitra',
    'href="/tentang#sertifikat"',
    'rel="next"',
  ]) {
    assert.ok(res.body.includes(snippet), `Missing expected certificate detail content: ${snippet}`);
  }

  const missing = await request('/sertifikat/tidak-ada');
  assert.equal(missing.status, 404);
});

test('all static assets referenced by about templates and about.css exist locally with no Figma temp URLs', async () => {
  const [blade, certPartial, css] = await Promise.all([
    readFile(path.join(root, 'resources/views/about.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/partials/about-certificates.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/css/about.css'), 'utf8'),
  ]);

  assert.doesNotMatch(blade, /figma\.com\/api\/mcp\/asset/);
  assert.doesNotMatch(certPartial, /figma\.com\/api\/mcp\/asset/);
  assert.doesNotMatch(css, /figma\.com\/api\/mcp\/asset/);

  const assetRefs = new Set([
    ...[...blade.matchAll(/\/assets\/([a-f0-9]{16}\.(?:png|webp|svg))/g)].map(m => m[1]),
    ...[...blade.matchAll(/data-asset="([a-f0-9]{16}\.(?:png|webp|svg))"/g)].map(m => m[1]),
    ...[...certPartial.matchAll(/\/assets\/([a-f0-9]{16}\.(?:png|webp|svg))/g)].map(m => m[1]),
    ...[...certPartial.matchAll(/data-asset="([a-f0-9]{16}\.(?:png|webp|svg))"/g)].map(m => m[1]),
    ...[...css.matchAll(/\/assets\/([a-f0-9]{16}\.(?:png|webp|svg))/g)].map(m => m[1]),
  ]);

  assert.ok(assetRefs.size >= 9, 'Expected all redesigned About and certificate arrow assets to be referenced');
  for (const filename of assetRefs) {
    const info = await stat(path.join(root, 'public/assets', filename));
    assert.ok(info.size > 0, `Asset ${filename} must be non-empty`);
  }

  for (const imgTag of `${blade}\n${certPartial}`.match(/<img\b[^>]*>/g) || []) {
    assert.match(imgTag, /\bis-loaded\b/, `Image must carry .is-loaded class: ${imgTag}`);
  }
});

test('about-motion.js is served cleanly and new English translations are defined', async () => {
  const res = await request('/resources/js/about-motion.js');
  assert.equal(res.status, 200);
  assert.equal(res.headers['content-type'], 'text/javascript; charset=utf-8');
  assert.match(res.body, /export function initAboutMotion/);

  assert.equal(translate('Produk Original & Bergaransi', 'en'), 'Original & Guaranteed Products');
  assert.equal(translate('Sertifikat Dan Penghargaan', 'en'), 'Certificates And Awards');
  assert.equal(translate('Lihat Selengkapnya', 'en'), 'View Details');
  assert.equal(translate('Penerbit', 'en'), 'Issuer');
  assert.equal(translate('Tahun', 'en'), 'Year');
  assert.equal(translate('Jenis', 'en'), 'Type');
});

test('mobile timeline uses Konsep B vertical split ribbon layout with four wrapped bodies', async () => {
  const [blade, css] = await Promise.all([
    readFile(path.join(root, 'resources/views/about.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/css/about.css'), 'utf8'),
  ]);

  const bodyMatches = blade.match(/class="about-milestone-body"/g) || [];
  assert.equal(bodyMatches.length, 4, 'All 4 milestones should wrap content in .about-milestone-body');
  assert.match(css, /\.about-milestone-body\s*\{\s*display:\s*contents;/);
  assert.match(css, /grid-template-columns:\s*108px minmax\(0, 1fr\);/);
  assert.match(css, /rotate\(-90deg\)/);
});

test('/ home About section motto matches Planet Shoes Ngangeni and stays visible on mobile', async () => {
  const [res, homeCss] = await Promise.all([
    request('/'),
    readFile(path.join(root, 'resources/css/home.css'), 'utf8'),
  ]);
  assert.equal(res.status, 200);
  assert.ok(res.body.includes('aria-label="Planet Shoes Ngangeni"'));
  assert.ok(res.body.includes('PLANET SHOES'));
  assert.ok(res.body.includes('NGANGENI'));
  assert.doesNotMatch(res.body, /STEP UP/);
  assert.doesNotMatch(res.body, /YOUR GAME/);
  assert.doesNotMatch(homeCss, /\.about-motto\s*,\s*\[data-page="home"\]\s*\.about-storefront\s*\{\s*display:\s*none/);
});
