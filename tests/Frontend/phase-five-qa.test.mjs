import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
const read = rel => readFile(path.join(root, rel), 'utf8');

test('header marks #open-account with aria-current="page" only on the customer profile route', async () => {
  const header = await read('resources/views/partials/header.blade.php');
  const match = header.match(/id="open-account"[^>]*>/g) || [];
  assert.ok(match.length >= 2, 'expected authenticated and guest #open-account links');
  assert.match(header, /id="open-account"[^>]*@if \(request\(\)->routeIs\('customer\.profile'\)\) aria-current="page"@endif/);
  assert.doesNotMatch(header, /id="open-account"[^>]*aria-label="Akun Saya" aria-current="page">/);
});

test('section-one.css unifies desktop header sizing above 1101px and keeps hero copy clear of prev arrow', async () => {
  const css = await read('resources/css/section-one.css');
  assert.match(css, /@media \(min-width: 1101px\)[\s\S]*?\.site-header > \.header-inner\s*\{[^}]*width:\s*min\(calc\(100% - 2 \* var\(--gutter\)\), 1184px\);[^}]*min-height:\s*80px;[^}]*clamp\(/);
  assert.match(css, /\.site-header \.navigation nav\s*\{\s*gap:\s*clamp\(18px, 2\.2vw, 28px\);/);
  assert.match(css, /\.site-header \.navigation nav > a,[\s\S]*?font-size:\s*14px;[^}]*line-height:\s*20px;/);
  assert.match(css, /\.site-header \.header-actions\s*\{\s*gap:\s*clamp\(/);
  assert.doesNotMatch(css, /\.customer-section-one \.navigation nav/);
  assert.match(css, /\[data-page="home"\] \.collection-copy\s*\{[^}]*padding:\s*68px 40px 68px 76px/);
});

test('home.css wraps mobile category filter pills cleanly on narrow screens', async () => {
  const css = await read('resources/css/home.css');
  assert.match(css, /@media\(max-width:760px\)\s*\{\s*\[data-page="home"\] \.filters\s*\{[^}]*flex-wrap:\s*wrap;\s*overflow:\s*visible/);
  assert.doesNotMatch(css, /\[data-page="home"\] \.filters\s*\{[^}]*flex-wrap:\s*nowrap/);
});

test('admin.css respects reduced motion for modals, unclips promoted sr-only flash text, and wraps bulk bar', async () => {
  const css = await read('resources/css/admin.css');
  assert.match(css, /@media \(prefers-reduced-motion: reduce\)\s*\{\s*\.button\s*\{\s*transition:\s*none;\s*\}\s*\.admin-modal-content\s*\{\s*animation:\s*none;\s*\}\s*\}/);
  assert.match(css, /\.admin-bulk-bar\s*\{[^}]*flex-wrap:\s*wrap;/);
  assert.match(css, /\.admin-bulk-bar \.admin-flash \.sr-only\s*\{[^}]*clip-path:\s*none;[^}]*white-space:\s*normal;/);
  const mobileOverride = css.lastIndexOf('@media (max-width: 760px)');
  const bulkBase = css.indexOf('.admin-bulk-bar {');
  const modalBase = css.indexOf('.admin-modal-content {');
  assert.ok(mobileOverride > bulkBase && mobileOverride > modalBase, 'mobile override must follow base rules in cascade');
});

test('section-six.css avoids duplicate trailing .section-six-brand-logo declarations', async () => {
  const css = await read('resources/css/section-six.css');
  const occurrences = css.match(/\.section-six-brand-logo\s*\{/g) || [];
  assert.equal(occurrences.length, 2, 'expected one base hidden declaration and one mobile display block declaration');
});

test('admin dashboard uses action list, top-aligned activity header, and localized order statuses', async () => {
  const dashboard = await read('resources/views/admin/dashboard.blade.php');
  const orderShow = await read('resources/views/admin/orders/show.blade.php');
  assert.match(dashboard, /class="admin-action-list"/);
  assert.doesNotMatch(dashboard, /class="admin-totals"/);
  assert.match(dashboard, /class="admin-panel-head"[\s\S]*?Aktivitas terbaru[\s\S]*?Lihat log/);
  assert.match(dashboard, /OrderStatus::tryFrom\(\$history->to_status\)\?->label\(\)/);
  assert.match(orderShow, /OrderStatus::tryFrom\(\$history->to_status\)\?->label\(\)/);
});

test('admin.css hides details disclosure marker on admin login and styles action list and order filters without transition: all', async () => {
  const css = await read('resources/css/admin.css');
  const ordersIndex = await read('resources/views/admin/orders/index.blade.php');
  assert.match(css, /\.admin-login-options summary\s*\{[^}]*list-style:\s*none;/);
  assert.match(css, /\.admin-login-options summary::-webkit-details-marker\s*\{\s*display:\s*none;\s*\}/);
  assert.match(css, /\.admin-action-list li\s*\{/);
  assert.match(css, /\.admin-orders-filters\s*\{/);
  assert.match(ordersIndex, /class="admin-filters admin-orders-filters"/);
  assert.doesNotMatch(css, /transition:\s*all\b/);
});

test('checkout and order templates filter empty variant color parts and avoid double middle dots', async () => {
  const show = await read('resources/views/orders/show.blade.php');
  const detail = await read('resources/views/orders/detail.blade.php');
  const checkout = await read('resources/views/checkout.blade.php');
  for (const [name, content] of [['orders/show', show], ['orders/detail', detail], ['checkout', checkout]]) {
    assert.doesNotMatch(content, /·\s*\{\{\s*\$(?:item->variant_color|line\['color'\])\s*\}\}\s*·/, `${name} still interpolates empty color unconditionally`);
    assert.match(content, /->filter\(fn \(\$part\) => filled\(\$part\)\)->implode\(' · '\)/, `${name} should filter empty parts before joining with middle dot`);
  }
});

test('section-one.css defines yellow tracking accent badge and removes duplicate order summary divider', async () => {
  const css = await read('resources/css/section-one.css');
  const show = await read('resources/views/orders/show.blade.php');
  assert.match(css, /\.section-one-badge-accent\s*\{[^}]*background:\s*var\(--yellow\)/);
  assert.match(css, /\.section-one-status \.status-box \.checkout-summary-items,\s*\.section-six-tracking-extra \.checkout-summary-items\s*\{[^}]*border-bottom:\s*0;/);
  assert.match(show, /\$trackingBadgeClass\s*=\s*\\App\\Support\\StatusPresentation::storefrontOrderBadge\(\$order->order_status\)/);
});

test('brand controls sit in a shared toolbar row and mobile account nav uses #f7f7f7 container', async () => {
  const brands = await read('resources/views/brands.blade.php');
  const s2 = await read('resources/css/section-two.css');
  const s6 = await read('resources/css/section-six.css');
  assert.match(brands, /class="brand-controls-bar"[\s\S]*?id="brand-collection-links"[\s\S]*?class="brand-products-toolbar"/);
  assert.match(s2, /\.brand-controls-bar\s*\{[^}]*display:\s*flex;/);
  assert.match(s6, /\.brands-page \.brand-controls-bar\s*\{[^}]*flex-direction:\s*column;/);
  assert.match(s6, /\.account-hub:not\(\.phase-four-compact-addresses\) \.account-hub-nav\s*\{[^}]*background:\s*#f7f7f7;/);
});

test('148-frame pixel audit fixes: commerce footer accent, search discount pill, stock warning pill, sort select', async () => {
  const s1 = await read('resources/css/section-one.css');
  const s2 = await read('resources/css/section-two.css');
  assert.doesNotMatch(s1, /\.site-footer\s+\.footer-accent\s*\{\s*display:\s*none;\s*\}/);
  assert.doesNotMatch(s2, /\.footer-accent\s*\{\s*display:\s*none;\s*\}/);
  assert.match(s1, /\.section-one-stock-warning\s*\{[^}]*background:\s*#fff0ed;[^}]*border-radius:\s*4px;/);
  assert.match(s1, /\.section-one-status \.status-deadline-note\s*\{[^}]*background:\s*#fff9db;[^}]*border-radius:\s*6px;/);
  assert.match(s2, /\.catalog-page\.is-search-results \.product-card \.discount\s*\{[^}]*background:\s*#171717;[^}]*transform:\s*none;/);
  assert.match(s2, /\.section-two-page \.catalog-topline \.sort select\s*\{[^}]*min-height:\s*40px;[^}]*border-radius:\s*6px;/);
  assert.doesNotMatch(s1, /transition:\s*all\b/);
  assert.doesNotMatch(s2, /transition:\s*all\b/);
});

test('148-frame pixel audit fixes: mobile filter close button, menu language divider, auth banner, compact tabs', async () => {
  const s6 = await read('resources/css/section-six.css');
  const p4 = await read('resources/css/phase-four.css');
  assert.match(s6, /\.section-six-filter-drawer \.section-six-drawer-close\s*\{[^}]*background:\s*#f3f3f3;/);
  assert.doesNotMatch(s6, /\.section-six-menu-language\s*\{[^}]*border-top:/);
  assert.match(s6, /\[data-page="register"\] \.account-art, \[data-page="forgot-password"\] \.account-art\s*\{[^}]*min-height:\s*380px;/);
  assert.match(p4, /\.phase-four-compact-orders \.account-filter-pills \.account-pill\s*\{[^}]*font-size:\s*11\.5px;/);
  assert.doesNotMatch(s6, /transition:\s*all\b/);
  assert.doesNotMatch(p4, /transition:\s*all\b/);
});

test('148-frame pixel audit fixes: admin integrations status layout and member benefit switcher', async () => {
  const integrations = await read('resources/views/admin/operations/integrations.blade.php');
  const discount = await read('resources/views/admin/operations/member-discount.blade.php');
  const accessories = await read('resources/views/admin/operations/member-accessories.blade.php');
  const adminCss = await read('resources/css/admin.css');
  assert.match(integrations, /class="admin-integration-status"/);
  assert.match(integrations, /'biteship'\s*=>\s*'Biteship'/);
  assert.doesNotMatch(integrations, /kontrak API belum tersedia/);
  assert.match(discount, /class="admin-benefit-switch"/);
  assert.match(accessories, /class="admin-benefit-switch"/);
  assert.match(adminCss, /\.admin-integration-status\s*\{[^}]*justify-content:\s*space-between;/);
  assert.match(adminCss, /\.admin-benefit-switch\s*\{[^}]*justify-content:\s*flex-start;/);
});
