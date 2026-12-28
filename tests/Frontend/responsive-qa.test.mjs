import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
const read = rel => readFile(path.join(root, rel), 'utf8');

test('product card action grid uses intrinsic inline-size container queries and safe minmax tracks', async () => {
  const [storefrontCss, homeCss, sectionTwoCss, sectionSixCss, pagesCss] = await Promise.all([
    read('resources/css/storefront.css'),
    read('resources/css/home.css'),
    read('resources/css/section-two.css'),
    read('resources/css/section-six.css'),
    read('resources/css/pages.css'),
  ]);

  assert.match(storefrontCss, /\.product-actions\{[^}]*grid-template-columns:minmax\(0,1\.25fr\) minmax\(0,1fr\);[^}]*container-type:inline-size;container-name:product-actions\}/);
  assert.match(storefrontCss, /\.product-actions \.button\{[^}]*min-width:0;max-width:100%/);
  assert.match(homeCss, /\[data-page="home"\] \.product-actions\{[^}]*grid-template-columns:minmax\(0,1\.32fr\) minmax\(0,1fr\)\}/);
  assert.match(homeCss, /\[data-page="home"\] \.product-actions \.button\{[^}]*min-width:0;max-width:100%/);
  assert.match(sectionTwoCss, /\.brand-products \.product-card \.product-actions \.button \{[^}]*min-width: 0; max-width: 100%;/);
  assert.match(pagesCss, /\.product-actions\{grid-template-columns:minmax\(0,1fr\)\}/);

  assert.match(sectionSixCss, /@container product-actions \(max-width: 251px\) \{[\s\S]*?\.product-actions, \[data-page="home"\] \.product-actions, \.brand-products \.product-card \.product-actions \{ grid-template-columns: minmax\(0, 1fr\);/);
  assert.match(sectionSixCss, /@container product-actions \(max-width: 140px\) \{/);
});

test('header fitting refinements cover 941-1100px and 1101-1240px without transition: all', async () => {
  const [interactionsCss, sectionOneCss] = await Promise.all([
    read('resources/css/interactions.css'),
    read('resources/css/section-one.css'),
  ]);

  assert.match(interactionsCss, /@media\(min-width:941px\) and \(max-width:1100px\)\{\s*\.site-header>\.header-inner\{width:min\(calc\(100% - 32px\),1184px\);gap:8px\}/);
  assert.match(sectionOneCss, /@media \(min-width: 1101px\) and \(max-width: 1240px\) \{\s*\.site-header > \.header-inner \{/);
  assert.doesNotMatch(interactionsCss, /transition\s*:\s*all\b/i);
  assert.doesNotMatch(sectionOneCss, /transition\s*:\s*all\b/i);
});

test('category directory groups use minmax tracks and stack cleanly below 940px', async () => {
  const categoriesCss = await read('resources/css/categories.css');
  assert.match(categoriesCss, /\.category-directory-groups\{display:grid;grid-template-columns:minmax\(0,2fr\) minmax\(0,1fr\) minmax\(0,1fr\);gap:20px\}/);
  assert.match(categoriesCss, /\.category-directory-group\{min-width:0;/);
  assert.match(categoriesCss, /\.category-directory-group a\{[^}]*min-width:0;overflow-wrap:anywhere;/);
  assert.match(categoriesCss, /@media\(max-width:940px\)\{[\s\S]*?\.category-directory-groups\{grid-template-columns:minmax\(0,1fr\);gap:18px\}/);
});

test('selectable cart items reserve explicit checkbox column across desktop, tablet, and mobile', async () => {
  const [pagesCss, sectionSixCss] = await Promise.all([
    read('resources/css/pages.css'),
    read('resources/css/section-six.css'),
  ]);
  assert.match(pagesCss, /\.cart-item:has\(> \.cart-item-select\)\{grid-template-columns:auto 86px minmax\(0,1fr\) auto;align-items:start\}/);
  assert.match(pagesCss, /@media\(max-width:1000px\)\{[\s\S]*?\.cart-item:has\(> \.cart-item-select\)\{grid-template-columns:auto 65px minmax\(0,1fr\);gap:12px\}[\s\S]*?\.cart-item:has\(> \.cart-item-select\) > \.cart-item-price\{grid-column:3;/);
  assert.match(sectionSixCss, /@media \(max-width: 760px\)[\s\S]*?\[data-page="cart"\] \.cart-item:has\(> \.cart-item-select\) \{ grid-template-columns: auto 66px minmax\(0,1fr\);/);
  assert.match(sectionSixCss, /\[data-page="cart"\] \.cart-item:has\(> \.cart-item-select\) > \.cart-item-price \{ grid-column: 3; \}/);
});

test('brand mega-panel stays bounded at 941-1100px', async () => {
  const navCss = await read('resources/css/navigation.css');
  assert.match(navCss, /@media\(min-width:941px\) and \(max-width:1100px\)\{\.brand-dropdown \.mega-panel\{left:-220px;width:min\(760px,calc\(100vw - 48px\)\)\}\}/);
});

test('cookie banner and chatbot popup avoid overlap and viewport clipping', async () => {
  const [policiesCss, chatbotCss] = await Promise.all([
    read('resources/css/policies.css'),
    read('resources/css/ai-chatbot.css'),
  ]);
  assert.match(policiesCss, /\.cookie-banner\{[^}]*inset:auto auto 20px 20px;/);
  assert.match(policiesCss, /@media\(max-width:980px\)\{[\s\S]*?\.cookie-banner\{/);
  assert.match(chatbotCss, /\.chatbot-panel\s*\{[^}]*height:\s*min\(600px,\s*calc\(100dvh - 216px\)\)/);
  assert.match(chatbotCss, /@media \(max-width: 760px\)[\s\S]*?\.chatbot-panel\s*\{[^}]*height:\s*min\(620px,\s*calc\(100dvh - 256px - env\(safe-area-inset-bottom, 0px\)\)\)/);
  assert.match(chatbotCss, /@media \(max-width: 980px\)\s*\{\s*body:has\(#cookie-banner:not\(\[hidden\]\)\)\s+\.chatbot-widget\s*\{/);
  assert.doesNotMatch(policiesCss, /transition\s*:\s*all\b/i);
  assert.doesNotMatch(chatbotCss, /transition\s*:\s*all\b/i);
});

test('checkout promo box and 320px stepper prevent horizontal overflow and clipping', async () => {
  const [pagesCss, sectionOneCss, sectionSixCss] = await Promise.all([
    read('resources/css/pages.css'),
    read('resources/css/section-one.css'),
    read('resources/css/section-six.css'),
  ]);
  assert.match(pagesCss, /\.checkout-promo-box\{[^}]*grid-template-columns:minmax\(0,1fr\);[^}]*min-width:0\}/);
  assert.match(pagesCss, /\.checkout-promo-row\{[^}]*flex-wrap:wrap;[^}]*min-width:0;width:100%\}/);
  assert.match(pagesCss, /\.checkout-promo-row input\{[^}]*flex:1 1 120px;min-width:0;width:100%/);
  assert.match(sectionOneCss, /@media \(max-width: 375px\) \{[\s\S]*?\.section-one-stepper \{ padding: 18px 10px; \}[\s\S]*?\.section-one-stepper \.checkout-step-circle \{ width: 20px; height: 20px;/);
  assert.match(sectionSixCss, /@media \(max-width: 359px\) \{[\s\S]*?\.section-one-stepper \{ padding: 18px 10px; \}/);
});

test('order tracking panel and order items table isolate overflow safely', async () => {
  const [ordersShow, pagesCss, sectionOneCss] = await Promise.all([
    read('resources/views/orders/show.blade.php'),
    read('resources/css/pages.css'),
    read('resources/css/section-one.css'),
  ]);
  assert.match(ordersShow, /<div class="order-table-scroll"><table class="admin-table">/);
  assert.match(pagesCss, /\.order-table-scroll\{width:100%;max-width:100%;overflow-x:auto;/);
  assert.match(pagesCss, /\.status-box\{[^}]*grid-template-columns:minmax\(0,1fr\);[^}]*min-width:0\}/);
  assert.match(pagesCss, /\.status-box-head\{[^}]*flex-wrap:wrap;[^}]*min-width:0\}/);
  assert.match(sectionOneCss, /\.section-one-panel\s*\{[^}]*grid-template-columns:\s*minmax\(0,\s*1fr\);/);
  assert.match(sectionOneCss, /\.order-tracking-progress \.status-box-head\{[^}]*flex-wrap:wrap;/);
  assert.match(sectionOneCss, /\.section-one-status-details > div\s*\{[^}]*flex-wrap:\s*wrap;/);
});

test('auth layout, account hub panels, and fallback event poster wrap extreme copy cleanly', async () => {
  const [accountCss, accountHubCss, phaseFourCss, editorialCss] = await Promise.all([
    read('resources/css/account.css'),
    read('resources/css/account-hub.css'),
    read('resources/css/phase-four.css'),
    read('resources/css/editorial.css'),
  ]);
  assert.match(accountCss, /\.account-layout\{display:grid;grid-template-columns:minmax\(0,1fr\) minmax\(0,1fr\);/);
  assert.match(accountCss, /\.account-intro\{[^}]*overflow-wrap:anywhere\}/);
  assert.match(accountCss, /\.account-verify-change-email\{min-width:0\}/);
  assert.match(accountHubCss, /\.account-order-head\s*\{[^}]*flex-wrap:\s*wrap;/);
  assert.match(accountHubCss, /\.account-address-head\s*\{[^}]*flex-wrap:\s*wrap;/);
  assert.match(accountHubCss, /\.account-ticket-dialog\s*\{[^}]*overflow-y:\s*auto;/);
  assert.match(accountHubCss, /\.account-logout-identity-email\s*\{[^}]*overflow-wrap:\s*anywhere;/);
  assert.match(accountHubCss, /@media \(max-width: 480px\) \{[\s\S]*?\.account-ticket-dialog-actions\s*\{[\s\S]*?flex-direction:\s*column;/);
  assert.doesNotMatch(accountHubCss, /transition\s*:\s*all\b/i);
  assert.match(phaseFourCss, /\.phase-four-compact-orders \.account-order-head\s*\{\s*flex-wrap:\s*wrap;/);
  assert.match(editorialCss, /\.event-detail-layout \.event-visual-fallback \.event-poster-title\{[^}]*overflow-wrap:anywhere\}/);
  assert.doesNotMatch(editorialCss, /transition\s*:\s*all\b/i);
});
