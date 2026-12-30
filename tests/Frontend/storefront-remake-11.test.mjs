import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (rel) => fs.readFileSync(path.join(root, rel), 'utf8');

test('storefront dialogs keep their hooks and accessible close buttons', () => {
  const dialogs = read('resources/views/partials/dialogs.blade.php');
  const pagesCss = read('resources/css/pages.css');

  for (const id of ['account-help-dialog', 'size-dialog', 'cart-success-dialog', 'buy-now-dialog']) {
    const match = dialogs.match(new RegExp(`<dialog id="${id}"[\\s\\S]*?<\\/dialog>`));
    assert.ok(match, `#${id} must exist`);
    assert.match(match[0], id === 'buy-now-dialog' ? /buy-now-close" aria-label="Tutup pilihan"/ : /dialog-close-red/);
  }
  assert.match(dialogs, /data-success-cart-link/);
  assert.match(dialogs, /data-success-continue/);
  assert.match(dialogs, /data-buy-confirm>Beli sekarang/);
  assert.match(dialogs, /class="button dialog-btn-outline" data-success-cancel/);
  assert.match(dialogs, /size-quick-table/);
  assert.match(dialogs, /customer\.password\.request/);
  assert.doesNotMatch(dialogs, /Pemulihan kata sandi belum diaktifkan/);
  assert.match(pagesCss, /\.dialog-close-red\{[^}]*background:#dc2626/i);
});

test('cookie banner uses dark brand bottom strip and dialog uses toggle switch with red close', () => {
  const cookieBlade = read('resources/views/partials/cookieconsent.blade.php');
  const policiesCss = read('resources/css/policies.css');

  assert.match(cookieBlade, /class="cookie-switch"/);
  assert.match(cookieBlade, /id="cookie-analytics"/);
  assert.match(cookieBlade, /data-cookie-choice="accept"/);
  assert.match(cookieBlade, /data-cookie-choice="reject"/);
  assert.match(cookieBlade, /data-cookie-choice="custom"/);
  assert.match(policiesCss, /section\.cookie-banner\{[^}]*background:#111111/i);
  assert.match(policiesCss, /dialog\.cookie-dialog \.cookie-close\{[^}]*background:#dc2626/i);
  assert.match(policiesCss, /\.cookie-switch input:checked\+\.cookie-switch-track\{background:#ffea00\}/i);
  assert.doesNotMatch(policiesCss, /gradient\(/i);
});

test('checkout login uses split brand panel, chatbot compacts offline with red close, and empty cart adds shortcuts', () => {
  const checkoutLogin = read('resources/views/customer/checkout-login.blade.php');
  const sectionOneCss = read('resources/css/section-one.css');
  const chatbotBlade = read('resources/views/partials/chatbot.blade.php');
  const chatbotJs = read('resources/js/chatbot.js');
  const chatbotCss = read('resources/css/ai-chatbot.css');
  const cartEmpty = read('resources/views/partials/cart-initial.blade.php');

  assert.match(checkoutLogin, /checkout-login-split/);
  assert.match(checkoutLogin, /Wajib masuk untuk membuat pesanan\./);
  assert.doesNotMatch(checkoutLogin, /Lanjut sebagai tamu/);
  assert.match(sectionOneCss, /\.checkout-login-split\s*\{/);

  assert.match(chatbotBlade, /chatbot-panel-close-red/);
  assert.match(chatbotBlade, /chatbot-offline-card/);
  assert.match(chatbotJs, /classList\.toggle\('is-offline'/);
  assert.match(chatbotCss, /\.chatbot-panel-close-red\s*\{[^}]*background:\s*#dc2626/i);
  assert.match(chatbotCss, /\.chatbot-panel\.is-offline\s*\{[^}]*height:\s*auto/i);

  assert.match(cartEmpty, /cart-empty-badge/);
  assert.match(cartEmpty, /cart-empty-shortcuts/);
  assert.match(cartEmpty, /\/katalog\?category=Sepatu%20Running/);
});

test('non-member card uses dark VIP styling and account hub clears floating FAB', () => {
  const memberBlade = read('resources/views/customer/partials/section-member.blade.php');
  const accountCss = read('resources/css/account-hub.css');

  assert.match(memberBlade, /account-member-vip-card/);
  assert.match(memberBlade, /Belum Aktif/);
  assert.match(accountCss, /\.account-member-vip-card\s*\{[^}]*background:\s*#111111/i);
  assert.match(accountCss, /\.account-hub\s*\{[^}]*padding:\s*32px 48px 96px/i);
  assert.match(accountCss, /\.account-action-bar\s*\{[^}]*padding-right:\s*76px/i);
});
