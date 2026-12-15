import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { translate } from '../../resources/js/language.js';

const root = fileURLToPath(new URL('../../', import.meta.url));

test('skip-link z-index sits above sticky header and search overlay while duplicate hero CTA is hidden', async () => {
  const [storefrontCss, navigationCss] = await Promise.all([
    readFile(path.join(root, 'resources/css/storefront.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/navigation.css'), 'utf8'),
  ]);

  const skipZ = Number(storefrontCss.match(/\.skip:focus\{[^}]*z-index:(\d+)/)?.[1]);
  const headerZ = Number(navigationCss.match(/\.site-header\{[^}]*z-index:(\d+)/)?.[1]);
  const searchZ = Number(navigationCss.match(/\.header-search\{[^}]*z-index:(\d+)/)?.[1]);

  assert.ok(skipZ > headerZ && skipZ > searchZ, `Expected skip z-index (${skipZ}) > header (${headerZ}) and search (${searchZ})`);
  assert.match(storefrontCss, /\.hero:has\(\.hero-art img\.is-loaded\)\s*\.hero-copy\s*\.button,\.hero:has\(>img\.is-loaded\)\s*\.hero-copy\s*\.button\{display:none\}/);
});

test('desktop category summaries stay non-collapsible and branch modal restores mobile summary focus', async () => {
  const [navigationJs, branchJs, interactionsCss] = await Promise.all([
    readFile(path.join(root, 'resources/js/navigation.js'), 'utf8'),
    readFile(path.join(root, 'resources/js/branch.js'), 'utf8'),
    readFile(path.join(root, 'resources/css/interactions.css'), 'utf8'),
  ]);

  assert.match(navigationJs, /summary\.tabIndex\s*=\s*desktop\.matches\s*\?\s*-1\s*:\s*0/);
  assert.match(navigationJs, /if\s*\(desktop\.matches\s*&&\s*event\.target\.closest\('summary'\)\)\s*event\.preventDefault\(\)/);
  assert.match(branchJs, /lastFocused\?\.closest\('\.navigation'\)\?\.querySelector\('summary'\)/);
  assert.match(branchJs, /if\s*\(!document\.querySelector\('dialog\[open\]'\)\)/);
  assert.match(interactionsCss, /@media\(min-width:941px\)\s*and\s*\(max-width:1100px\)\{[\s\S]*?\.header-inner\{gap:10px\}[\s\S]*?\.header-inner>\.logo\{width:116px\}[\s\S]*?\.navigation nav\{gap:10px\}/);
});

test('storefront.js null-guards optional chrome, manages non-branch modal scroll lock, and resets catalog sort/title', async () => {
  const [storefrontJs, accountJs] = await Promise.all([
    readFile(path.join(root, 'resources/js/storefront.js'), 'utf8'),
    readFile(path.join(root, 'resources/js/account.js'), 'utf8'),
  ]);

  assert.match(storefrontJs, /const manifestEl = byId\('asset-manifest'\)/);
  assert.match(storefrontJs, /if \(navigation\) \{/);
  assert.match(storefrontJs, /if \(previewNotice\) \{/);
  assert.match(storefrontJs, /if \(searchToggle && searchPanel\) \{/);
  assert.match(storefrontJs, /function syncModalScrollLock\(\)/);
  assert.match(storefrontJs, /function openDialog\(dialog, trigger = null\)/);
  assert.match(storefrontJs, /dialog\.id !== 'branch-dialog'/);
  assert.match(accountJs, /document\.documentElement\.classList\.add\('has-modal-open'\)/);

  assert.match(storefrontJs, /const baseCatalogTitle = !location\.search/);
  assert.match(storefrontJs, /else \{\s*document\.title = baseCatalogTitle;\s*\}/);
  assert.match(storefrontJs, /form\.addEventListener\('reset',[\s\S]*byId\('catalog-sort'\)\.value = 'featured';[\s\S]*renderCatalog\(\);/);
});

test('order status template uses shared header/footer/dialogs and pages.css styles checkout & order views', async () => {
  const [orderBlade, pagesCss] = await Promise.all([
    readFile(path.join(root, 'resources/views/orders/show.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/css/pages.css'), 'utf8'),
  ]);

  assert.match(orderBlade, /@include\('partials\.header'\)/);
  assert.match(orderBlade, /@include\('partials\.footer'\)/);
  assert.match(orderBlade, /@include\('partials\.dialogs'\)/);
  assert.match(pagesCss, /\.checkout-layout\{/);
  assert.match(pagesCss, /\.order-status-grid\{/);
  assert.match(pagesCss, /\.admin-table\{/);
});

test('WCAG AA contrast tokens are applied to notice, mega-menu, and account form secondary text', async () => {
  const [navigationCss, interactionsCss, accountCss] = await Promise.all([
    readFile(path.join(root, 'resources/css/navigation.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/interactions.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/account.css'), 'utf8'),
  ]);

  assert.match(navigationCss, /\.notice-extra\{color:#595953\}/);
  assert.match(navigationCss, /\.mega-eyebrow\{[^}]*color:#5e5e55/);
  assert.match(navigationCss, /\.brand-menu-count\{[^}]*color:#5e5e55/);
  assert.match(navigationCss, /\.brand-menu-hint\{[^}]*color:#5e5e55/);
  assert.match(interactionsCss, /\.category-group-count\{[^}]*color:#5e5e55/);
  assert.match(accountCss, /\.account-field-hint\{[^}]*color:#646464/);
  assert.match(accountCss, /\.account-divider\{[^}]*color:#646464/);
});

test('language dictionary has no duplicate keys and translates updated homepage subtitles', async () => {
  const langSrc = await readFile(path.join(root, 'resources/js/language.js'), 'utf8');
  const block = langSrc.match(/export const english = \{([\s\S]*?)\n\};/)?.[1] || '';
  const keys = [...block.matchAll(/'((?:\\'|[^'])*)':\s*'((?:\\'|[^'])*)'/g)].map(m => m[1]);
  assert.equal(keys.length, new Set(keys).size, 'language.js english map must not contain duplicate keys');

  assert.equal(translate('Pilihan brand dalam daftar koleksi', 'en'), 'Explore brands in our collection');
  assert.equal(translate('Kategori untuk olahraga dan aktivitas sehari-hari', 'en'), 'Categories for sport and everyday life');
});
