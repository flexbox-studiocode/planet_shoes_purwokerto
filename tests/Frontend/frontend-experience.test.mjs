import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { handlePreviewRequest } from '../../scripts/preview.mjs';
import {
  BRANCH_STORAGE_KEY,
  BRANCHES,
  VALID_BRANCH_IDS,
  isValidBranchId,
  readPreferredBranch,
  savePreferredBranch,
  shouldShowFirstVisitModal,
} from '../../resources/js/branch.js';
import { translate } from '../../resources/js/language.js';

const root = fileURLToPath(new URL('../../', import.meta.url));
const routes = ['/', '/katalog', '/kategori', '/brand', '/kegiatan', '/kegiatan/sunday-5k-run', '/tentang', '/cabang', '/keranjang', '/masuk', '/daftar'];

function createMemoryStorage(initial = {}) {
  const store = new Map(Object.entries(initial));
  return {
    getItem(key) { return store.has(key) ? store.get(key) : null; },
    setItem(key, value) { store.set(key, String(value)); },
    removeItem(key) { store.delete(key); },
    clear() { store.clear(); },
  };
}

function createBrokenStorage() {
  return {
    getItem() { throw new Error('SecurityError'); },
    setItem() { throw new Error('QuotaExceededError'); },
    removeItem() { throw new Error('SecurityError'); },
  };
}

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

test('all public storefront routes share identical canonical footer markup', async () => {
  let canonicalFooter = null;
  for (const route of routes) {
    const res = await request(route);
    assert.equal(res.status, 200, route);
    const match = res.body.match(/<footer class="site-footer">[\s\S]*?<\/footer>/);
    assert.ok(match, `${route} must render <footer class="site-footer">`);
    if (!canonicalFooter) canonicalFooter = match[0];
    else assert.equal(match[0], canonicalFooter, `${route} footer markup must match homepage footer`);
  }
});

test('Instagram social grid uses direct external links with hover/focus CSS instead of click highlight state', async () => {
  const homeRes = await request('/');
  assert.equal(homeRes.status, 200);
  const tiles = [...homeRes.body.matchAll(/<a class="social-tile" href="https:\/\/www\.instagram\.com\/planetshoespwt\.id\/" target="_blank" rel="noopener noreferrer" aria-label="[^"]+">/g)];
  assert.equal(tiles.length, 12);
  assert.doesNotMatch(homeRes.body, /data-social-tile/);
  assert.doesNotMatch(homeRes.body, /class="social-tile"[^>]*aria-pressed/);

  const [interactionsCss, pagesCss, homeJs] = await Promise.all([
    readFile(path.join(root, 'resources/css/interactions.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/pages.css'), 'utf8'),
    readFile(path.join(root, 'resources/js/home-interactions.js'), 'utf8'),
  ]);
  assert.match(interactionsCss, /@media\(hover:hover\) and \(pointer:fine\)\{\s*\.social-grid \.social-tile:hover img\{filter:grayscale\(0\) brightness\(1\)\}\s*\.social-tile:hover::after\{opacity:1\}/);
  assert.match(interactionsCss, /\.social-grid \.social-tile:focus-visible img\{filter:grayscale\(0\) brightness\(1\)\}/);
  assert.doesNotMatch(interactionsCss, /\.social-tile\[aria-pressed="true"\]/);
  assert.doesNotMatch(pagesCss, /\.social-grid img:first-child/);
  assert.doesNotMatch(homeJs, /data-social-tile/);
});

test('branch persistence validates Purwokerto/Purbalingga, handles invalid/cleared/unavailable storage, and requires a valid selection', () => {
  assert.deepEqual(VALID_BRANCH_IDS, ['purwokerto', 'purbalingga']);
  assert.equal(BRANCH_STORAGE_KEY, 'planet_shoes_preferred_branch');
  assert.equal(isValidBranchId('purwokerto'), true);
  assert.equal(isValidBranchId('purbalingga'), true);
  assert.equal(isValidBranchId('jakarta'), false);

  const local = createMemoryStorage();
  const session = createMemoryStorage({ planet_shoes_branch_modal_dismissed: '1' });

  // The legacy dismissal flag can no longer suppress required selection.
  assert.equal(session.getItem('planet_shoes_branch_modal_dismissed'), '1');
  assert.equal(shouldShowFirstVisitModal({ local, session }), true);
  assert.equal(readPreferredBranch(local), null);

  assert.deepEqual(savePreferredBranch('invalid_city', local), { ok: false, persisted: false, branch: null });
  assert.deepEqual(savePreferredBranch('purwokerto', local), { ok: true, persisted: true, branch: 'purwokerto' });
  assert.equal(local.getItem(BRANCH_STORAGE_KEY), 'purwokerto');
  assert.equal(shouldShowFirstVisitModal({ local, session }), false);

  assert.equal(savePreferredBranch('purbalingga', local).branch, 'purbalingga');
  assert.equal(readPreferredBranch(local), 'purbalingga');
  assert.equal(shouldShowFirstVisitModal({ local, session }), false);

  local.setItem(BRANCH_STORAGE_KEY, 'outdated-branch');
  assert.equal(readPreferredBranch(local), null);
  assert.equal(local.getItem(BRANCH_STORAGE_KEY), null);
  assert.equal(shouldShowFirstVisitModal({ local, session }), true);

  local.setItem(BRANCH_STORAGE_KEY, BRANCHES.purwokerto.id);
  local.clear();
  session.clear();
  assert.equal(shouldShowFirstVisitModal({ local, session }), true);

  const broken = createBrokenStorage();
  assert.equal(readPreferredBranch(broken), null);
  assert.deepEqual(savePreferredBranch('purwokerto', broken), { ok: true, persisted: false, branch: 'purwokerto' });
  assert.equal(shouldShowFirstVisitModal({ local: broken, session: broken }), true);
});

test('branch modal, navbar switcher, preview JS module, and English translations are wired across all routes', async () => {
  for (const route of routes) {
    const res = await request(route);
    assert.equal(res.status, 200, route);
    assert.match(res.body, /<dialog id="branch-dialog" class="branch-dialog"/, route);
    assert.match(res.body, /data-branch-select="purwokerto"/, route);
    assert.match(res.body, /data-branch-select="purbalingga"/, route);
    assert.doesNotMatch(res.body, /data-branch-dismiss|data-branch-info-link/, route);
    assert.match(res.body, /data-branch-link="purwokerto"/, route);
    assert.match(res.body, /data-branch-link="purbalingga"/, route);
    assert.match(res.body, /data-branch-open/, route);
    const navBranches = res.body.match(/<div id="nav-branches"[^>]*>[\s\S]*?<\/div>/)?.[0] || '';
    assert.ok(navBranches, `${route} missing #nav-branches panel`);
    assert.doesNotMatch(navBranches, /nav-panel-action|data-branch-open|Ganti cabang pilihan/, route);
  }

  const branchJs = await request('/resources/js/branch.js');
  assert.equal(branchJs.status, 200);
  assert.equal(branchJs.headers['content-type'], 'text/javascript; charset=utf-8');

  assert.equal(translate('Pilih cabang toko', 'en'), 'Choose a store');
  assert.equal(translate('Pilih lokasi toko untuk mulai belanja.', 'en'), 'Choose a store to start shopping.');
  assert.equal(translate('Kab. Banyumas', 'en'), 'Banyumas Regency');
  assert.equal(translate('Kab. Purbalingga', 'en'), 'Purbalingga Regency');
  assert.equal(translate('Cabang pilihan: Planet Shoes Purwokerto.', 'en'), 'Preferred store: Planet Shoes Purwokerto.');
  assert.equal(
    translate('Buka Instagram Planet Shoes (@planetshoespwt.id) — foto koleksi 3', 'en'),
    'Open Planet Shoes Instagram (@planetshoespwt.id) — collection photo 3',
  );
});

test('mobile quick category strip renders 4 visual sneaker tiles without 01-04 numbering or yellow first-child override', async () => {
  const res = await request('/');
  assert.equal(res.status, 200);
  const section = res.body.match(/<div class="mobile-shopping-categories">[\s\S]*?<\/div>/)?.[0] || '';
  assert.ok(section, 'Missing .mobile-shopping-categories on /');
  assert.equal((section.match(/class="mobile-shopping-media"/g) || []).length, 4);
  assert.equal((section.match(/class="mobile-shopping-label"/g) || []).length, 4);
  for (const href of [
    '/katalog?category=Sepatu%20Running',
    '/katalog?category=Sepatu%20Futsal',
    '/katalog?category=Sepatu%20Bola',
    '/katalog?category=Sepatu%20Lifestyle',
  ]) {
    assert.ok(section.includes(`href="${href}"`), `Missing category link ${href}`);
  }
  for (const asset of [
    '/assets/d29a61c785f8acb7.webp',
    '/assets/c5e751cc96e980dd.webp',
    '/assets/533897aa1596aabd.webp',
    '/assets/75d8fe35848a11ce.webp',
  ]) {
    assert.ok(section.includes(`src="${asset}"`), `Missing sneaker thumbnail ${asset}`);
  }
  assert.doesNotMatch(section, />0[1-4]</);

  const mobileCss = await readFile(path.join(root, 'resources/css/mobile-refinement.css'), 'utf8');
  assert.match(mobileCss, /\.mobile-shopping-media\s*\{/);
  assert.match(mobileCss, /\.mobile-shopping-label\s*\{/);
  assert.doesNotMatch(mobileCss, /\.mobile-shopping-categories a:first-child/);
  assert.doesNotMatch(mobileCss, /\.mobile-shopping-categories a > span/);
  assert.doesNotMatch(mobileCss, /transition\s*:\s*all\b/i);
});

test('home banner arrows sit beside the bordered artwork', async () => {
  const [homeBlade, homeCss, interactionsCss] = await Promise.all([
    readFile(path.join(root, 'resources/views/home.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/css/home.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/interactions.css'), 'utf8'),
  ]);
  assert.match(homeBlade, /<div class="home-banner-stage">\s*<div class="home-banner-viewport" data-hero-viewport>[\s\S]*?data-hero-slide[\s\S]*?<\/div>\s*<button[^>]*data-hero-prev[\s\S]*?data-hero-next[\s\S]*?<\/button>\s*<\/div>\s*<p class="sr-only" data-hero-status/);
  assert.doesNotMatch(homeBlade, /data-hero-counter/);
  assert.match(homeBlade, /data-hero-prev[^>]*>\s*<img class="hero-arrow-disc" src="\/assets\/a23206a75f43421d\.svg"/);
  assert.match(homeBlade, /data-hero-next[^>]*>\s*<img class="hero-arrow-disc" src="\/assets\/4e365035d4d7ba50\.svg"/);
  assert.match(homeCss, /\.home-banner-viewport\s*\{[^}]*border: 1px solid var\(--home-banner-border\);[^}]*border-radius: 16px;/);
  assert.doesNotMatch(homeCss, /\.hero-carousel\.home-banner-carousel\s*\{[^}]*(?:^|\s)(?:background|border):/);
  assert.match(homeCss, /\.home-banner-stage\s*\{[^}]*padding-inline: var\(--home-banner-side\);/);
  assert.match(homeCss, /\.home-banner-stage \.hero-arrow\s*\{[^}]*top: 50%;[^}]*width: 44px;[^}]*height: 44px;/);
  assert.match(homeCss, /\.home-banner-art img\s*\{[^}]*object-fit: contain;/);
  assert.match(homeBlade, /<\/picture>\s*<div class="sr-only">\s*<h1>Planet Shoes Purwokerto &amp; Purbalingga<\/h1>/);
  assert.match(interactionsCss, /\.hero-arrow\{[^}]*position:absolute;[^}]*transform:translateY\(-50%\)/);
  assert.match(interactionsCss, /\.hero-prev\{left:13px;right:auto\}\.hero-next\{right:13px;left:auto\}/);
});

test('storefront product names use bold font weight (700) across cards, PDP, cart, and chatbot', async () => {
  const [storefrontCss, homeCss, pagesCss, chatbotCss] = await Promise.all([
    readFile(path.join(root, 'resources/css/storefront.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/home.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/pages.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/ai-chatbot.css'), 'utf8'),
  ]);
  assert.match(storefrontCss, /\.product-body h3\{[^}]*font-weight:700/);
  const homeH3Rules = homeCss.match(/\[data-page="home"\] \.product-body h3\{[^}]*\}/g) || [];
  assert.equal(homeH3Rules.length, 2);
  for (const rule of homeH3Rules) {
    assert.match(rule, /font-weight:700/);
    assert.doesNotMatch(rule, /font-weight:600/);
  }
  assert.match(pagesCss, /\.page-heading h1,\.detail-info h1\{[^}]*font-weight:700/);
  assert.match(pagesCss, /\.cart-item h2\{[^}]*font-weight:700/);
  assert.match(chatbotCss, /\.chatbot-product-name\s*\{[^}]*font-weight:\s*700;/);
});
