import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile, readdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
const cssDir = path.join(root, 'resources/css');
const jsDir = path.join(root, 'resources/js');

test('motion system tokens are defined on :root and no CSS file uses transition: all', async () => {
  const storefrontCss = await readFile(path.join(cssDir, 'storefront.css'), 'utf8');
  for (const token of [
    '--motion-instant:0ms',
    '--motion-fast:120ms',
    '--motion-micro:160ms',
    '--motion-standard:220ms',
    '--motion-moderate:300ms',
    '--motion-emphasis:400ms',
    '--ease-standard:cubic-bezier(0.4,0,0.2,1)',
    '--ease-enter:cubic-bezier(0,0,0.2,1)',
    '--ease-exit:cubic-bezier(0.4,0,1,1)',
  ]) {
    assert.ok(storefrontCss.includes(token), `Missing motion token ${token} in storefront.css`);
  }

  const cssFiles = (await readdir(cssDir)).filter(f => f.endsWith('.css'));
  for (const file of cssFiles) {
    const content = await readFile(path.join(cssDir, file), 'utf8');
    assert.doesNotMatch(content, /transition\s*:\s*all\b/i, `${file} must not use transition: all`);
  }
});

test('reduced-motion support is present across CSS and JS motion modules', async () => {
  for (const file of ['storefront.css', 'navigation.css', 'interactions.css', 'home.css', 'language.css']) {
    const content = await readFile(path.join(cssDir, file), 'utf8');
    assert.match(content, /prefers-reduced-motion/, `${file} must include prefers-reduced-motion media query`);
  }
  const storefrontCss = await readFile(path.join(cssDir, 'storefront.css'), 'utf8');
  assert.match(storefrontCss, /@media\(prefers-reduced-motion:reduce\)\{[^}]*:root,\.brand-list\{scroll-behavior:auto\}/);

  for (const file of ['motion.js', 'home-interactions.js', 'storefront.js']) {
    const content = await readFile(path.join(jsDir, file), 'utf8');
    assert.match(content, /prefers-reduced-motion:\s*reduce/, `${file} must respect prefers-reduced-motion`);
  }
});

test('motion.js protects above-the-fold LCP/CLS and cleans up observers and animations', async () => {
  const motionJs = await readFile(path.join(jsDir, 'motion.js'), 'utf8');
  assert.doesNotMatch(motionJs, /\.hero-art\s+img/, 'motion.js must not animate hero-art img on load');
  assert.match(motionJs, /if \(!observed\.has\(target\)\)[\s\S]*?boundingClientRect\.top\s*<\s*\(rootBounds\?\.height \?\? innerHeight\) \* 0\.92[\s\S]*?observer\.unobserve\(target\);/);
  assert.doesNotMatch(motionJs, /getBoundingClientRect\(\)/, 'initial observer geometry must avoid synchronous layout reads');
  assert.match(motionJs, /lastCount\s*=\s*count\.textContent/);
  assert.match(motionJs, /document\.hidden/);
  assert.match(motionJs, /observer\.disconnect\(\)/);
  assert.match(motionJs, /cartObserver\?\.disconnect\(\)/);
  assert.match(motionJs, /removeEventListener\('scroll'/);
});

test('home-interactions.js synchronizes hero carousel slides, reduced motion, and pagehide cleanup', async () => {
  const homeJs = await readFile(path.join(jsDir, 'home-interactions.js'), 'utf8');
  assert.match(homeJs, /duration:\s*400,\s*easing:\s*'cubic-bezier\(0\.4,\s*0,\s*0\.2,\s*1\)'/);
  assert.match(homeJs, /const resetSlides\s*=/);
  assert.match(homeJs, /slide\.inert\s*=\s*i\s*!==\s*current/);
  assert.match(homeJs, /addEventListener\('pagehide',\s*resetSlides\)/);
});

test('interactive states protect disabled controls, non-interactive overlays, and hover hitboxes', async () => {
  const [storefrontCss, homeCss, interactionsCss, pagesCss] = await Promise.all([
    readFile(path.join(cssDir, 'storefront.css'), 'utf8'),
    readFile(path.join(cssDir, 'home.css'), 'utf8'),
    readFile(path.join(cssDir, 'interactions.css'), 'utf8'),
    readFile(path.join(cssDir, 'pages.css'), 'utf8'),
  ]);

  assert.match(storefrontCss, /dialog:not\(\[open\]\),dialog:not\(\[open\]\)::backdrop\{pointer-events:none\}/);
  assert.match(storefrontCss, /\.toast\{[^}]*pointer-events:none/);
  assert.match(homeCss, /\.button:active:not\(:disabled\),\.icon-button:active:not\(:disabled\)\{transform:scale\(\.97\)\}/);
  assert.match(interactionsCss, /\.button:active:not\(:disabled\)\{filter:brightness\(\.88\)\}/);
  assert.doesNotMatch(pagesCss, /\.brand-tile:hover\{opacity:\.65\}/);
  assert.doesNotMatch(homeCss, /\.brand-tile:hover\{opacity:1;transform:translateY\(-3px\)\}/);
});

test('overlay mutual exclusion and bfcache modal lock cleanup are wired across JS modules', async () => {
  const [navJs, storefrontJs, branchJs] = await Promise.all([
    readFile(path.join(jsDir, 'navigation.js'), 'utf8'),
    readFile(path.join(jsDir, 'storefront.js'), 'utf8'),
    readFile(path.join(jsDir, 'branch.js'), 'utf8'),
  ]);

  assert.match(navJs, /navigation:panel-opened/);
  assert.match(navJs, /navigation:close-panels/);
  assert.match(storefrontJs, /navigation:panel-opened/);
  assert.match(storefrontJs, /navigation:close-panels/);
  assert.match(storefrontJs, /function openDialog\([\s\S]*?closeHeaderOverlays\(\);[\s\S]*?dialog\.showModal\(\)/);
  assert.match(branchJs, /addEventListener\('pageshow'/);
});

test('category rail and horizontal storefront strips use consistent smooth scrolling and mobile-only snap', async () => {
  const [categoriesCss, interactionsCss, storefrontCss, navJs] = await Promise.all([
    readFile(path.join(cssDir, 'categories.css'), 'utf8'),
    readFile(path.join(cssDir, 'interactions.css'), 'utf8'),
    readFile(path.join(cssDir, 'storefront.css'), 'utf8'),
    readFile(path.join(jsDir, 'navigation.js'), 'utf8'),
  ]);

  const mobileBreakpoint = categoriesCss.indexOf('@media(max-width:650px)');
  assert.ok(mobileBreakpoint > 0);
  const desktopCategoriesCss = categoriesCss.slice(0, mobileBreakpoint);
  const mobileCategoriesCss = categoriesCss.slice(mobileBreakpoint);

  assert.doesNotMatch(desktopCategoriesCss, /\.category-carousel \.category-rail[^{]*\{[^}]*scroll-snap-type/);
  assert.doesNotMatch(desktopCategoriesCss, /\.category-rail>a\{[^}]*scroll-snap-align/);
  assert.match(categoriesCss, /\.category-rail\.is-dragging\{[^}]*scroll-behavior:auto;scroll-snap-type:none/);
  assert.match(categoriesCss, /\.has-rail-scrollbar\.is-scrubbing\{scroll-behavior:auto;scroll-snap-type:none\}/);
  assert.match(mobileCategoriesCss, /scroll-snap-type:x proximity/);
  assert.match(mobileCategoriesCss, /\.category-rail>a\{scroll-snap-align:start\}/);

  assert.match(interactionsCss, /\.brand-list,\.category-rail,\.filters,\.brand-collection-links,\.detail-description>\.detail-tabs,\.account-filter-pills\{scroll-behavior:smooth\}/);
  assert.match(interactionsCss, /\.brand-list\.is-dragging,\.category-rail\.is-dragging,\.has-rail-scrollbar\.is-scrubbing\{scroll-behavior:auto\}/);
  assert.match(storefrontCss, /@media\(prefers-reduced-motion:reduce\)\{:root,\.brand-list\{scroll-behavior:auto\}\.category-rail,\.filters,\.brand-collection-links,\.detail-description>\.detail-tabs,\.account-filter-pills\{scroll-behavior:auto\}/);

  assert.match(navJs, /is-scrubbing/);
  assert.match(navJs, /behavior:\s*'smooth'/);
  assert.match(navJs, /addEventListener\('pagehide'/);
  assert.match(navJs, /prefers-reduced-motion:\s*reduce/);
});

test('header search drawer uses slide-down animations, backdrop exclusion, and reduced-motion fallbacks', async () => {
  const [headerBlade, navCss, storefrontJs] = await Promise.all([
    readFile(path.join(root, 'resources/views/partials/header.blade.php'), 'utf8'),
    readFile(path.join(cssDir, 'navigation.css'), 'utf8'),
    readFile(path.join(jsDir, 'storefront.js'), 'utf8'),
  ]);

  for (const cls of [
    'header-search-backdrop',
    'header-search-panel',
    'header-search-tags',
    'header-search-brands',
    'header-search-cards',
  ]) {
    assert.ok(headerBlade.includes(cls), `Missing ${cls} in header.blade.php`);
  }

  for (const token of [
    'search-drawer-enter',
    'search-drawer-exit',
    'search-backdrop-enter',
    'search-backdrop-exit',
    '.header-search.is-closing{pointer-events:none}',
    '#header-search .header-search-backdrop,#header-search .header-search-panel,#header-search .header-search-body{animation:none}',
  ]) {
    assert.ok(navCss.includes(token), `Missing ${token} in navigation.css`);
  }

  assert.match(storefrontJs, /--search-top/);
  assert.match(storefrontJs, /is-closing/);
  assert.match(storefrontJs, /data-search-backdrop/);
});

test('mobile navigation drawer removes chevrons and keeps clean grouped structure with reduced-motion fallback', async () => {
  const [mobileBlade, sectionSixCss] = await Promise.all([
    readFile(path.join(root, 'resources/views/partials/mobilemenu.blade.php'), 'utf8'),
    readFile(path.join(cssDir, 'section-six.css'), 'utf8'),
  ]);

  for (const chevronAsset of ['c51f4750746c4cb2.svg', '8b4fcf6a98a24fb4.svg', '5122571c53ed3799.svg']) {
    assert.ok(!mobileBlade.includes(chevronAsset), `Unexpected chevron asset ${chevronAsset} in mobilemenu.blade.php`);
  }
  assert.doesNotMatch(mobileBlade, /<details\b/);
  for (const token of [
    'mobile-nav-cta',
    'mobile-nav-chips',
    'mobile-nav-branches',
    'section-six-menu-footer',
    'data-branch-link="purwokerto"',
    'data-branch-link="purbalingga"',
    'data-mobile-language="id"',
    'data-mobile-language="en"',
  ]) {
    assert.ok(mobileBlade.includes(token), `Missing ${token} in mobilemenu.blade.php`);
  }

  assert.match(sectionSixCss, /@keyframes mobile-drawer-enter/);
  assert.match(sectionSixCss, /\.section-six-menu-drawer\[open\]\s*\{\s*animation:\s*none;\s*\}/);
});
