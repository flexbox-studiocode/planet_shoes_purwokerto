import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { handlePreviewRequest } from '../../scripts/preview.mjs';
import { translate } from '../../resources/js/language.js';

const root = fileURLToPath(new URL('../../', import.meta.url));
const read = (rel) => readFile(path.join(root, rel), 'utf8');

async function request(url, seoOptions = {}) {
  let status = 200;
  let body = '';
  await handlePreviewRequest({ url, method: 'GET' }, {
    setHeader() {},
    writeHead(code) { status = code; },
    end(chunk) { body = chunk === undefined ? '' : chunk.toString(); },
  }, seoOptions);
  return { status, body };
}

test('header.blade.php implements Concept 4 yellow auth ring and popover without floating .header-logout', async () => {
  const header = await read('resources/views/partials/header.blade.php');
  assert.doesNotMatch(header, /class="icon-button header-logout"/);
  assert.match(header, /class="account-menu-dropdown" data-account-dropdown/);
  assert.match(header, /class="icon-button account-auth-trigger is-authenticated\{\{ \$headerIsMember[^}]*\}\}"\s+id="open-account"\s+type="button"\s+data-account-toggle="header-account-menu"/);
  assert.match(header, /id="open-account"[^>]*@if \(request\(\)->routeIs\('customer\.profile'\)\) aria-current="page"@endif/);
  assert.match(header, /class="account-auth-ring"/);
  assert.match(header, /class="account-auth-check"/);
  assert.match(header, /id="header-account-menu" class="account-popover" role="menu"/);
  assert.match(header, /Profil &amp; Akun Saya/);
  assert.match(header, /Pesanan Saya/);
  assert.match(header, /class="account-popover-item account-popover-logout" role="menuitem" href="\{\{ route\('customer\.profile'\) \}\}#keluar"/);
  assert.match(header, /Keluar dari akun/);
  assert.match(header, /<a class="icon-button account-guest-link" id="open-account" href="\{\{ route\('customer\.login'\) \}\}"/);
});

test('mobilemenu.blade.php renders account and logout section for authenticated and guest states', async () => {
  const mobileMenu = await read('resources/views/partials/mobilemenu.blade.php');
  assert.match(mobileMenu, /class="mobile-nav-section mobile-nav-account-section"/);
  assert.match(mobileMenu, /class="mobile-nav-account-card is-authenticated"/);
  assert.match(mobileMenu, /class="mobile-nav-account-logout" href="\{\{ route\('customer\.profile'\) \}\}#keluar"/);
  assert.match(mobileMenu, /Belum masuk/);
  assert.match(mobileMenu, /Masuk untuk pantau pesanan/);
  assert.match(mobileMenu, /class="mobile-nav-account-login" href="\{\{ route\('customer\.login'\) \}\}"/);
});

test('preview server keeps / as guest and supports local-only ?preview_auth=1 inspection', async () => {
  const guest = await request('/');
  assert.equal(guest.status, 200);
  assert.match(guest.body, /class="icon-button account-guest-link" id="open-account"/);
  assert.doesNotMatch(guest.body, /id="header-account-menu"/);
  assert.doesNotMatch(guest.body, /class="account-auth-ring"/);
  assert.match(guest.body, /class="mobile-nav-account-card"/);
  assert.doesNotMatch(guest.body, /class="mobile-nav-account-card is-authenticated"/);

  const auth = await request('/?preview_auth=1');
  assert.equal(auth.status, 200);
  assert.match(auth.body, /class="icon-button account-auth-trigger is-authenticated"\s+id="open-account"/);
  assert.match(auth.body, /class="account-auth-ring"/);
  assert.match(auth.body, /id="header-account-menu" class="account-popover"/);
  assert.match(auth.body, /class="account-popover-item account-popover-logout"/);
  assert.match(auth.body, /class="mobile-nav-account-card is-authenticated"/);
  assert.match(auth.body, /class="account-popover-avatar" aria-hidden="true">RS</);
  assert.doesNotMatch(auth.body, /@auth|@endauth|@else|\{\{/);

  // When indexable (production), preview_auth must be ignored.
  const prod = await request('/?preview_auth=1', { appEnv: 'production', canonicalUrl: 'https://planetshoes.id', indexable: true });
  assert.equal(prod.status, 200);
  assert.doesNotMatch(prod.body, /id="header-account-menu"/);
  assert.match(prod.body, /class="icon-button account-guest-link" id="open-account"/);
});

test('interactions.css and section-six.css style Concept 4 ring, popover, and mobile drawer cleanly without transition: all', async () => {
  const [interactionsCss, sectionSixCss] = await Promise.all([
    read('resources/css/interactions.css'),
    read('resources/css/section-six.css'),
  ]);

  assert.match(interactionsCss, /\.account-auth-ring\{[^}]*background:var\(--yellow\);border:2px solid #171717/);
  assert.match(interactionsCss, /\.account-auth-check\{[^}]*background:#171717;color:var\(--yellow\)/);
  assert.match(interactionsCss, /\.account-popover\{[^}]*border-radius:18px/);
  assert.match(interactionsCss, /\.account-popover\{[^}]*width:min\(340px,calc\(100vw - 24px\)\)/);
  assert.match(interactionsCss, /\.account-popover\{[^}]*max-width:calc\(100vw - 24px\)/);
  assert.match(interactionsCss, /\.account-popover-item\{[^}]*min-height:44px/);
  assert.match(interactionsCss, /\.account-popover-item\{[^}]*gap:12px/);
  assert.match(interactionsCss, /\.account-popover-item:hover,\.account-popover-item:focus-visible\{background:#fffbd2/);
  assert.match(interactionsCss, /\.account-popover-logout:hover/);
  assert.doesNotMatch(interactionsCss, /right:-60px/);
  assert.match(interactionsCss, /@media\(prefers-reduced-motion:no-preference\)\{\s*\.account-auth-ring\{[^}]*\}\s*\.account-popover\.is-open\{animation:account-popover-enter 180ms var\(--ease-enter\) both\}\s*\.account-popover\.is-closing\{animation:account-popover-exit 160ms var\(--ease-exit\) both\}/);
  assert.match(sectionSixCss, /\.mobile-nav-account-card\s*\{/);
  assert.match(sectionSixCss, /\.mobile-nav-account-logout:hover/);
  assert.doesNotMatch(interactionsCss, /transition\s*:\s*all\b/);
  assert.doesNotMatch(sectionSixCss, /transition\s*:\s*all\b/);
});

test('navigation.js wires account popover toggle, keyboard navigation, and close handlers', async () => {
  const navJs = await read('resources/js/navigation.js');
  assert.match(navJs, /querySelector\('\[data-account-toggle\]'\)/);
  assert.match(navJs, /function closeAccount\(\)/);
  assert.match(navJs, /function positionAccountPanel\(\)/);
  assert.match(navJs, /function scheduleAccountPosition\(\)/);
  assert.match(navJs, /addEventListener\('resize', scheduleAccountPosition/);
  assert.match(navJs, /querySelectorAll\('\[role="menuitem"\]'\)/);
  assert.match(navJs, /accountDropdown && !accountDropdown\.contains\(event\.target\)/);
});

test('language.js translates new Concept 4 account and drawer strings', () => {
  assert.equal(translate('Profil', 'en'), 'Profile');
  assert.equal(translate('Profil & Akun Saya', 'en'), 'Profile & My account');
  assert.equal(translate('Keluar dari akun', 'en'), 'Sign out');
  assert.equal(translate('Belum masuk', 'en'), 'Not signed in');
  assert.equal(translate('Masuk untuk pantau pesanan', 'en'), 'Sign in to track orders');
});
