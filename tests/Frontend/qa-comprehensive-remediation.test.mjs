import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
const read = rel => readFile(path.join(root, rel), 'utf8');

test('chatbot suppresses overlays, compacts on landscape, and hides bubble on narrow viewports (P1-01..P1-03)', async () => {
  const [chatbotCss, chatbotJs, policiesCss, cookieJs] = await Promise.all([
    read('resources/css/ai-chatbot.css'),
    read('resources/js/chatbot.js'),
    read('resources/css/policies.css'),
    read('resources/js/cookie-consent.js'),
  ]);

  assert.match(chatbotCss, /body:has\(#branch-dialog\[open\]\)\s+\.chatbot-widget/);
  assert.match(chatbotCss, /body\[data-page="checkout"\]\s+\.chatbot-widget/);
  assert.match(chatbotCss, /body\[data-page="login"\]\s+\.chatbot-widget/);
  assert.match(chatbotCss, /@media \(max-width: 1539px\)[\s\S]*?\.chatbot-launcher-bubble\s*\{\s*display:\s*none/);
  assert.match(chatbotCss, /@media \(max-height: 540px\)[\s\S]*?height:\s*calc\(100dvh - 24px\)/);
  assert.match(chatbotJs, /window\.addEventListener\('scroll'/);
  assert.match(policiesCss, /body:has\(#branch-dialog\[open\]\)\s+\.cookie-banner/);
  assert.match(cookieJs, /isBranchModalPending/);
  assert.match(cookieJs, /storefront:branch-changed/);
});

test('brand images render without global visibility hidden and initial tiles load eagerly (P1-04)', async () => {
  const [storefrontCss, storefrontJs, accountArt, accountCss] = await Promise.all([
    read('resources/css/storefront.css'),
    read('resources/js/storefront.js'),
    read('resources/views/partials/accountart.blade.php'),
    read('resources/css/account.css'),
  ]);

  assert.doesNotMatch(storefrontCss, /img\{display:block;max-width:100%;visibility:hidden\}/);
  assert.match(storefrontJs, /eager:\s*index\s*<\s*12/);
  assert.match(accountArt, /src="\/assets\/551d40425f15fd56\.webp"/);
  assert.match(accountCss, /\[data-page="login"\]\s+\.account-art\s+\.logo\{[^}]*font-size:16px/);
});

test('admin filter button, tablet tables, and sidebar logo stay bounded (P2-01..P2-03)', async () => {
  const [adminCss, orderTable] = await Promise.all([
    read('resources/css/admin.css'),
    read('resources/views/admin/partials/order-table.blade.php'),
  ]);

  assert.match(adminCss, /\.admin-orders-filters \.button \{ flex: 0 0 auto; white-space: nowrap; \}/);
  assert.match(adminCss, /@media \(max-width: 1100px\)[\s\S]*?\.admin-table-scroll \.admin-table \{ min-width: (?:740|820)px; \}/);
  assert.match(adminCss, /@media \(max-width: 1100px\)[\s\S]*?\.admin-sidebar \.admin-logo \{[^}]*max-width: 146px/);
  assert.match(orderTable, /class="admin-col-nowrap"/);
});

test('mobile hero CTA uses a separate row and PDP SSR matches hydrated landmarks (P2-04, P2-05)', async () => {
  const [mobileCss, productInitial] = await Promise.all([
    read('resources/css/mobile-refinement.css'),
    read('resources/views/partials/product-initial.blade.php'),
  ]);

  assert.match(mobileCss, /\.hero-art \{ grid-area: 1 \/ 1; \}/);
  assert.match(mobileCss, /\.hero-mobile-cta \{[^}]*grid-area: 2 \/ 1;[^}]*min-height: 44px/);
  assert.match(productInitial, /class="detail-buy"/);
  assert.match(productInitial, /class="button detail-buy-now"/);
  assert.match(productInitial, /class="detail-description"/);
  assert.match(productInitial, /class="detail-tabs"/);
});

test('P3 polish covers collapsible bulk bar, placeholders, date cues, and catalog alignment', async () => {
  const [bulkBar, adminJs, sectionTwoCss, accountHubCss, dashboardBlade] = await Promise.all([
    read('resources/views/admin/partials/bulk-bar.blade.php'),
    read('resources/js/admin.js'),
    read('resources/css/section-two.css'),
    read('resources/css/account-hub.css'),
    read('resources/views/admin/dashboard.blade.php'),
  ]);

  assert.match(bulkBar, /data-bulk-bar hidden/);
  assert.match(adminJs, /bulkBar\.hidden\s*=\s*checked === 0/);
  assert.match(adminJs, /function initDateInputs/);
  assert.match(sectionTwoCss, /-webkit-line-clamp:\s*2/);
  assert.match(accountHubCss, /\.account-date-placeholder/);
  assert.match(dashboardBlade, /translatedFormat\('d M Y'\)/);
});
