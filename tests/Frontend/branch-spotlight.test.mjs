import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { handlePreviewRequest } from '../../scripts/preview.mjs';
import { translate } from '../../resources/js/language.js';

const root = fileURLToPath(new URL('../../', import.meta.url));
const routes = ['/', '/katalog', '/kategori', '/brand', '/kegiatan', '/tentang', '/cabang', '/kontak'];

async function request(url) {
  const result = { status: 200, headers: {}, body: '' };
  await handlePreviewRequest({ url, method: 'GET' }, {
    setHeader(name, value) { result.headers[name.toLowerCase()] = value; },
    writeHead(status, headers = {}) {
      result.status = status;
      for (const [name, value] of Object.entries(headers)) this.setHeader(name, value);
    },
    end(chunk) { result.body = chunk === undefined ? '' : chunk.toString(); },
  });
  return result;
}

test('pages.css implements Concept 1 Active Yellow Spotlight without pale #fffbd8 or :nth-child(2)', async () => {
  const pagesCss = await readFile(path.join(root, 'resources/css/pages.css'), 'utf8');
  assert.doesNotMatch(pagesCss, /\.branch-card\{[^}]*#fffbd8/);
  assert.doesNotMatch(pagesCss, /\.branch-card:nth-child\(2\)/);
  assert.match(pagesCss, /\.branch-card\.is-preferred-branch\{[^}]*background:var\(--yellow\)/);
  assert.match(pagesCss, /\.branch-active-pill\{/);
  assert.match(pagesCss, /\.branch-active-pill\[hidden\]\{display:none\}/);
});

test('branches.blade.php renders active pill hook on both branch cards', async () => {
  const branchesBlade = await readFile(path.join(root, 'resources/views/branches.blade.php'), 'utf8');
  const matches = branchesBlade.match(/data-branch-active-pill/g) || [];
  assert.equal(matches.length, 2);
});

test('all storefront routes render desktop and mobile active branch indicators in header', async () => {
  for (const route of routes) {
    const res = await request(route);
    assert.equal(res.status, 200, route);
    assert.match(res.body, /data-branch-nav-pill/, `${route} missing desktop nav branch pill`);
    assert.match(res.body, /data-mobile-header-branch/, `${route} missing mobile header branch bar`);
    const cityHooks = res.body.match(/data-branch-nav-city/g) || [];
    assert.ok(cityHooks.length >= 2, `${route} must render city hooks for desktop pill and mobile bar`);
  }
});

test('interactions.css and section-six.css keep navbar indicator responsive and yellow consistent', async () => {
  const [interactionsCss, sectionSixCss] = await Promise.all([
    readFile(path.join(root, 'resources/css/interactions.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/section-six.css'), 'utf8'),
  ]);
  assert.doesNotMatch(interactionsCss, /\.branch-card:nth-child\(2\)/);
  assert.doesNotMatch(interactionsCss, /transition:\s*all\b/);
  assert.match(interactionsCss, /\.nav-branch-pill\{/);
  assert.match(interactionsCss, /\.mobile-header-branch-bar\{display:none\}/);
  assert.match(interactionsCss, /@media\(max-width:940px\)\{[\s\S]*?\.mobile-header-branch-bar:not\(\[hidden\]\)\{display:block/);
  assert.match(sectionSixCss, /\.mobile-nav-branch-pill\[data-branch-active\]\s*\{\s*background:\s*var\(--yellow\);\s*border-color:\s*#171717;/);
});

test('language.js provides English translations for Concept 1 badges and header indicator', () => {
  assert.equal(translate('CABANG AKTIF', 'en'), 'ACTIVE STORE');
  assert.equal(translate('✓ Cabang aktif', 'en'), '✓ Active store');
  assert.equal(translate('Pindah ke cabang ini →', 'en'), 'Switch to this store →');
  assert.equal(translate('Cabang aktif', 'en'), 'Active store');
  assert.equal(translate('Ganti cabang aktif', 'en'), 'Switch active store');
  assert.equal(
    translate('Cabang aktif: Planet Shoes Purbalingga. Ganti cabang', 'en'),
    'Active store: Planet Shoes Purbalingga. Switch store',
  );
});

test('desktop branch nav collapses Cabang label into location pill with morph and ticker animations', async () => {
  const res = await request('/');
  assert.equal(res.status, 200);
  assert.match(res.body, /<span class="nav-branch-city-slot"><span class="nav-branch-city" data-branch-nav-city>/);
  assert.match(res.body, /\.branch-nav-dropdown'\)\.forEach\(el => \{ el\.classList\.add\('has-branch'\); \}\)/);

  const [interactionsCss, branchJs] = await Promise.all([
    readFile(path.join(root, 'resources/css/interactions.css'), 'utf8'),
    readFile(path.join(root, 'resources/js/branch.js'), 'utf8'),
  ]);
  assert.match(interactionsCss, /@media\(min-width:941px\)\{[\s\S]*?\.branch-nav-dropdown\.has-branch>\.nav-page-link\{[^}]*max-width:0/);
  assert.match(interactionsCss, /@keyframes branch-pill-morph-enter/);
  assert.match(interactionsCss, /@keyframes branch-city-ticker-in/);
  assert.match(interactionsCss, /@keyframes branch-dot-radar/);
  assert.doesNotMatch(interactionsCss, /transition:\s*all\b/);
  assert.match(branchJs, /classList\.toggle\('has-branch', hasBranch\)/);
  assert.match(branchJs, /is-morph-entering/);
  assert.match(branchJs, /is-ticker-swapping/);
  assert.match(branchJs, /is-pulsing/);
});
