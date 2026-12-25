import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile, readdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import {
  BRANCHES,
  DEFAULT_BRANCH_ID,
  getBranch,
  replaceExclusiveBranchText,
  syncBranchContent,
} from '../../resources/js/branch.js';
import { translate } from '../../resources/js/language.js';
import { catalogContext } from '../../resources/js/taxonomy.js';

const root = fileURLToPath(new URL('../../', import.meta.url));

function makeEl({ tag = 'div', text = '', attrs = {}, children = [], insideBranchCard = false } = {}) {
  const attrMap = new Map(Object.entries(attrs));
  const el = {
    tagName: tag.toUpperCase(),
    textContent: text,
    children,
    getAttribute(name) {
      return attrMap.has(name) ? attrMap.get(name) : null;
    },
    setAttribute(name, value) {
      attrMap.set(name, String(value));
    },
    closest(selector) {
      if (selector === '[data-branch-card]' && insideBranchCard) return {};
      return null;
    },
    querySelector(selector) {
      if (selector === 'span:not(.sr-only)') {
        return children.find((c) => c.tagName === 'SPAN' && c.getAttribute('class') !== 'sr-only') || null;
      }
      return null;
    },
  };
  return el;
}

function makeMockDocument({ title = '' } = {}) {
  const tile1 = makeEl({
    tag: 'a',
    attrs: {
      class: 'social-tile',
      href: 'https://www.instagram.com/planetshoespwt.id/',
      'aria-label': 'Buka Instagram Planet Shoes (@planetshoespwt.id) — foto koleksi 1',
    },
    children: [makeEl({ tag: 'img' })],
  });
  const tile2 = makeEl({
    tag: 'a',
    attrs: {
      class: 'social-tile',
      href: 'https://www.instagram.com/planetshoespwt.id/',
      'aria-label': 'Buka Instagram Planet Shoes (@planetshoespwt.id) — foto koleksi 2',
    },
    children: [makeEl({ tag: 'img' })],
  });
  const socialHandleSpan = makeEl({ tag: 'span', text: '@planetshoespwt.id' });
  const socialSrSpan = makeEl({ tag: 'span', text: ' — buka Instagram di tab baru', attrs: { class: 'sr-only' } });
  const socialLink = makeEl({
    tag: 'a',
    attrs: { class: 'social-link', href: 'https://www.instagram.com/planetshoespwt.id/' },
    children: [makeEl({ tag: 'img' }), socialHandleSpan, socialSrSpan],
  });
  const footerIg = makeEl({
    tag: 'a',
    text: 'Instagram @planetshoespwt.id',
    attrs: { href: 'https://www.instagram.com/planetshoespwt.id/', 'data-branch-ig-link': '' },
  });
  const branchCardIg = makeEl({
    tag: 'a',
    text: 'Instagram ↗',
    attrs: { href: 'https://www.instagram.com/planetshoespwt.id/' },
    insideBranchCard: true,
  });
  const igHandleEl = makeEl({ tag: 'h2', text: '@planetshoespwt.id' });
  const igDescEl = makeEl({ tag: 'p', text: 'Informasi produk dan aktivitas Planet Shoes Purwokerto.' });
  const igBtn = makeEl({ tag: 'a', attrs: { href: 'https://www.instagram.com/planetshoespwt.id/', 'data-branch-ig-link': '' } });
  const branchNameEl = makeEl({ tag: 'span', text: 'Planet Shoes Purwokerto' });
  const dailyLabelEl = makeEl({ tag: 'span', text: 'Buka Setiap Hari di Purwokerto' });
  const locationLinkEl = makeEl({ tag: 'a', text: 'Purwokerto', attrs: { href: '/cabang' } });
  const catDescEl = makeEl({
    tag: 'p',
    text: 'Temukan sepatu dan perlengkapan olahraga untuk aktivitasmu di Planet Shoes Purwokerto.',
  });

  const selectors = {
    '.social-wall .social-tile': [tile1, tile2],
    '.social-wall .social-link': [socialLink],
    '[data-branch-ig-link]': [footerIg, igBtn],
    '[data-branch-ig-handle]': [igHandleEl],
    '[data-branch-ig-desc]': [igDescEl],
    '[data-branch-name]': [branchNameEl],
    '[data-branch-daily-label]': [dailyLabelEl],
    '[data-branch-location-link]': [locationLinkEl],
    'a[href*="instagram.com/planetshoes"]': [tile1, tile2, socialLink, footerIg, igBtn, branchCardIg],
  };

  return {
    title,
    elements: {
      tile1,
      tile2,
      socialLink,
      socialHandleSpan,
      footerIg,
      branchCardIg,
      igHandleEl,
      igDescEl,
      igBtn,
      branchNameEl,
      dailyLabelEl,
      locationLinkEl,
      catDescEl,
    },
    querySelectorAll(sel) {
      return selectors[sel] || [];
    },
    querySelector(sel) {
      return sel === '#catalog-description' ? catDescEl : null;
    },
  };
}

test('BRANCHES metadata and getBranch fallback return complete verified branch details', () => {
  assert.equal(DEFAULT_BRANCH_ID, 'purwokerto');

  assert.equal(BRANCHES.purwokerto.city, 'Purwokerto');
  assert.equal(BRANCHES.purwokerto.name, 'Planet Shoes Purwokerto');
  assert.equal(BRANCHES.purwokerto.href, '/cabang#purwokerto');
  assert.equal(BRANCHES.purwokerto.instagramHandle, '@planetshoespwt.id');
  assert.equal(BRANCHES.purwokerto.instagramUrl, 'https://www.instagram.com/planetshoespwt.id/');
  assert.match(BRANCHES.purwokerto.mapsUrl, /Planet\+Shoes\+Purwokerto/);

  assert.equal(BRANCHES.purbalingga.city, 'Purbalingga');
  assert.equal(BRANCHES.purbalingga.name, 'Planet Shoes Purbalingga');
  assert.equal(BRANCHES.purbalingga.href, '/cabang#purbalingga');
  assert.equal(BRANCHES.purbalingga.instagramHandle, '@planetshoespurbalingga');
  assert.equal(BRANCHES.purbalingga.instagramUrl, 'https://www.instagram.com/planetshoespurbalingga/');
  assert.match(BRANCHES.purbalingga.mapsUrl, /Planet\+Shoes\+Purbalingga/);

  assert.equal(getBranch('purbalingga').id, 'purbalingga');
  assert.equal(getBranch('purwokerto').id, 'purwokerto');
  assert.equal(getBranch(null).id, 'purwokerto');
  assert.equal(getBranch('unknown').id, 'purwokerto');
});

test('replaceExclusiveBranchText updates single-branch titles while preserving dual-branch text', () => {
  const pbg = BRANCHES.purbalingga;
  const pwt = BRANCHES.purwokerto;

  assert.equal(
    replaceExclusiveBranchText('Planet Shoes Purwokerto — Toko Sepatu & Perlengkapan Olahraga', pbg),
    'Planet Shoes Purbalingga — Toko Sepatu & Perlengkapan Olahraga',
  );
  assert.equal(
    replaceExclusiveBranchText('Event & Komunitas Lari Purwokerto — Planet Shoes', pbg),
    'Event & Komunitas Lari Purbalingga — Planet Shoes',
  );
  assert.equal(
    replaceExclusiveBranchText('Running Community & Events in Purwokerto — Planet Shoes', pbg),
    'Running Community & Events in Purbalingga — Planet Shoes',
  );
  assert.equal(
    replaceExclusiveBranchText('Planet Shoes Purbalingga — Toko Sepatu', pwt),
    'Planet Shoes Purwokerto — Toko Sepatu',
  );

  // Dual-branch strings must stay untouched
  const dualAmp = 'Cabang Planet Shoes Purwokerto & Purbalingga — Lokasi & Kontak';
  const dualDan = 'Planet Shoes Purwokerto dan Purbalingga — Dua Cabang';
  const dualAnd = 'Planet Shoes Purwokerto and Purbalingga — Two Stores';
  assert.equal(replaceExclusiveBranchText(dualAmp, pbg), dualAmp);
  assert.equal(replaceExclusiveBranchText(dualDan, pbg), dualDan);
  assert.equal(replaceExclusiveBranchText(dualAnd, pbg), dualAnd);
});

test('syncBranchContent switches all single-branch Instagram links and copy without touching branch cards', () => {
  const doc = makeMockDocument({
    title: 'Planet Shoes Purwokerto — Toko Sepatu & Perlengkapan Olahraga',
  });

  syncBranchContent('purbalingga', doc);
  const { elements } = doc;
  assert.equal(elements.tile1.getAttribute('href'), BRANCHES.purbalingga.instagramUrl);
  assert.equal(
    elements.tile1.getAttribute('aria-label'),
    'Buka Instagram Planet Shoes (@planetshoespurbalingga) — foto koleksi 1',
  );
  assert.equal(
    elements.tile2.getAttribute('aria-label'),
    'Buka Instagram Planet Shoes (@planetshoespurbalingga) — foto koleksi 2',
  );
  assert.equal(elements.socialLink.getAttribute('href'), BRANCHES.purbalingga.instagramUrl);
  assert.equal(elements.socialHandleSpan.textContent, '@planetshoespurbalingga');
  assert.equal(elements.footerIg.getAttribute('href'), BRANCHES.purbalingga.instagramUrl);
  assert.equal(elements.footerIg.textContent, 'Instagram @planetshoespurbalingga');
  assert.equal(elements.igHandleEl.textContent, '@planetshoespurbalingga');
  assert.equal(elements.igDescEl.textContent, 'Informasi produk dan aktivitas Planet Shoes Purbalingga.');
  assert.equal(elements.igBtn.getAttribute('href'), BRANCHES.purbalingga.instagramUrl);
  assert.equal(elements.branchNameEl.textContent, 'Planet Shoes Purbalingga');
  assert.equal(elements.dailyLabelEl.textContent, 'Buka Setiap Hari di Purbalingga');
  assert.equal(elements.locationLinkEl.textContent, 'Purbalingga');
  assert.equal(elements.locationLinkEl.getAttribute('href'), '/cabang#purbalingga');
  assert.equal(
    elements.catDescEl.textContent,
    'Temukan sepatu dan perlengkapan olahraga untuk aktivitasmu di Planet Shoes Purbalingga.',
  );
  assert.equal(doc.title, 'Planet Shoes Purbalingga — Toko Sepatu & Perlengkapan Olahraga');

  // Card inside [data-branch-card] must remain unchanged
  assert.equal(elements.branchCardIg.getAttribute('href'), BRANCHES.purwokerto.instagramUrl);

  // Switch back to Purwokerto
  syncBranchContent('purwokerto', doc);
  assert.equal(elements.socialLink.getAttribute('href'), BRANCHES.purwokerto.instagramUrl);
  assert.equal(elements.socialHandleSpan.textContent, '@planetshoespwt.id');
  assert.equal(elements.footerIg.getAttribute('href'), BRANCHES.purwokerto.instagramUrl);
  assert.equal(elements.footerIg.textContent, 'Instagram @planetshoespwt.id');
  assert.equal(elements.dailyLabelEl.textContent, 'Buka Setiap Hari di Purwokerto');
  assert.equal(elements.locationLinkEl.getAttribute('href'), '/cabang#purwokerto');
  assert.equal(doc.title, 'Planet Shoes Purwokerto — Toko Sepatu & Perlengkapan Olahraga');
});

test('regression guard: non-card storefront Instagram anchors carry data-branch-ig-link', async () => {
  const dirs = [
    path.join(root, 'resources/views'),
    path.join(root, 'resources/views/partials'),
  ];
  const files = [path.join(root, 'resources/views/errors/404.blade.php')];

  for (const dir of dirs) {
    const entries = await readdir(dir, { withFileTypes: true });
    for (const entry of entries) {
      if (entry.isFile() && entry.name.endsWith('.blade.php')) {
        const base = entry.name;
        if (base === 'branches.blade.php' || base === 'home.blade.php') continue;
        files.push(path.join(dir, base));
      }
    }
  }

  for (const filePath of files) {
    const content = await readFile(filePath, 'utf8');
    const matches = [...content.matchAll(/<a\b[^>]*href="https:\/\/www\.instagram\.com\/planetshoespwt\.id\/"[^>]*>/g)];
    for (const match of matches) {
      assert.match(
        match[0],
        /\bdata-branch-ig-link\b/,
        `${path.relative(root, filePath)} has hard-coded Purwokerto Instagram link without data-branch-ig-link: ${match[0]}`,
      );
    }
  }
});

test('English translations and catalogContext support Purbalingga strings', () => {
  assert.equal(
    translate('Buka Instagram Planet Shoes (@planetshoespurbalingga) — foto koleksi 3', 'en'),
    'Open Planet Shoes Instagram (@planetshoespurbalingga) — collection photo 3',
  );
  assert.equal(translate('Buka Setiap Hari di Purbalingga', 'en'), 'Open Daily in Purbalingga');
  assert.equal(
    translate('Informasi produk dan aktivitas Planet Shoes Purbalingga.', 'en'),
    'Product news and activities from Planet Shoes Purbalingga.',
  );
  assert.equal(
    translate('Temukan sepatu dan perlengkapan olahraga untuk aktivitasmu di Planet Shoes Purbalingga.', 'en'),
    'Find footwear and sports equipment for your activities at Planet Shoes Purbalingga.',
  );
  assert.equal(
    translate('Planet Shoes Purbalingga — Toko Sepatu & Perlengkapan Olahraga', 'en'),
    'Planet Shoes Purbalingga — Sportswear & Footwear Store',
  );
  assert.equal(
    catalogContext({ branchName: 'Planet Shoes Purbalingga' }).description,
    'Temukan sepatu dan perlengkapan olahraga untuk aktivitasmu di Planet Shoes Purbalingga.',
  );
});
