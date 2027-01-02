import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
const read = file => readFile(path.join(root, file), 'utf8');

test('storefront chatbot popup uses one fixed bottom-right anchor across viewport and panel states', async () => {
  const [css, closeCss, blade] = await Promise.all([
    read('resources/css/ai-chatbot.css'),
    read('resources/css/close-buttons.css'),
    read('resources/views/partials/chatbot.blade.php'),
  ]);
  const widgetRules = [...css.matchAll(/\.chatbot-widget(?:\.[\w-]+|:has\([^{}]*\))?\s*\{([^}]+)\}/g)];
  const anchoredRules = widgetRules.filter(([, declarations]) => /\b(?:left|right|top|bottom|inset):/.test(declarations));
  assert.equal(anchoredRules.length, 1);
  const [, anchor] = anchoredRules[0];
  assert.match(anchor, /position:\s*fixed/);
  assert.match(anchor, /right:\s*calc\(16px \+ env\(safe-area-inset-right/);
  assert.match(anchor, /bottom:\s*calc\(16px \+ env\(safe-area-inset-bottom/);
  assert.match(anchor, /align-items:\s*flex-end/);
  assert.match(closeCss, /button\.chatbot-fab\[aria-expanded="true"\]:not\(:disabled\):active\s*\{[^}]*scale:\s*none/);
  assert.match(blade, /class="chatbot-launcher-row">[\s\S]*?data-chatbot-bubble[\s\S]*?<button[^>]*data-chatbot-toggle/);
  assert.match(css, /\.chatbot-panel\s*\{[^}]*width:\s*min\(400px/);
  assert.match(css, /\.chatbot-panel\s*\{[^}]*height:\s*min\(600px/);
  assert.match(css, /@media \(max-width: 760px\)[\s\S]*?\.chatbot-panel\s*\{[^}]*height:\s*min\(620px/);
});

test('storefront popup renders welcome message and six quick prompts from admin configuration', async () => {
  const [blade, model] = await Promise.all([
    read('resources/views/partials/chatbot.blade.php'),
    read('app/Models/ChatbotSetting.php'),
  ]);
  assert.match(blade, /welcome_message/);
  assert.match(blade, /quick_prompts/);
  assert.match(blade, /data-chatbot-widget/);
  // No intro form: the chat form exists but no signup/capture fields.
  assert.doesNotMatch(blade, /type="email"/);
  assert.doesNotMatch(blade, /type="tel"/);
  assert.doesNotMatch(blade, /name="phone"/);
  assert.match(model, /defaultQuickPrompts/);
  for (const prompt of ['Cari produk', 'Cek stok', 'Rekomendasi sepatu', 'Informasi ukuran', 'Pengiriman', 'Status pesanan']) {
    assert.match(model, new RegExp(prompt));
  }
});

test('chatbot JS sends AJAX with CSRF, guards against duplicate sends and never stores history in localStorage', async () => {
  const js = await read('resources/js/chatbot.js');
  assert.match(js, /fetch\(/);
  assert.match(js, /X-CSRF-TOKEN/);
  assert.match(js, /sessionStorage/);
  assert.doesNotMatch(js, /localStorage/);
  assert.match(js, /let busy = false/);
  assert.match(js, /if \(!message \|\| !aiEnabled \|\| busy\) return/);
});

test('chatbot widget never claims 24/7 availability', async () => {
  const [blade, js] = await Promise.all([
    read('resources/views/partials/chatbot.blade.php'),
    read('resources/js/chatbot.js'),
  ]);
  assert.doesNotMatch(blade, /Online 24 jam/i);
  assert.doesNotMatch(js, /Online 24 jam/i);
});

test('admin chatbot settings mask the API key and never echo it back', async () => {
  const blade = await read('resources/views/admin/ai/settings.blade.php');
  assert.doesNotMatch(blade, /encrypted_api_key/);
  assert.match(blade, /name="api_key"/);
  assert.match(blade, /type="password"/);
  assert.match(blade, /sudah tersimpan di server/);
  // Generation config fields inside the existing config accordion.
  for (const field of ['temperature', 'max_tokens', 'timeout_seconds', 'fallback_message']) {
    assert.match(blade, new RegExp(`name="${field}"`));
  }
  // Global "Simpan dan Aktifkan" action + preview panel.
  assert.match(blade, /Simpan dan Aktifkan/);
  assert.match(blade, /admin-ai-preview/);
  assert.match(blade, /admin\.ai\.settings\.simpan_aktifkan/);
});

test('admin settings controller validates provider connection before enabling and clears cache', async () => {
  const controller = await read('app/Http/Controllers/Admin/ChatbotSettingsController.php');
  assert.match(controller, /function simpanAktifkan/);
  assert.match(controller, /runVerification/);
  assert.match(controller, /forgetLauncherCache/);
  assert.match(controller, /function models/);
  assert.match(controller, /listModels/);
  // Model list endpoint uses the stored key server-side.
  assert.match(controller, /'models' => \$models/);
  assert.doesNotMatch(controller, /'api_key'\s*=>\s*\$setting/);
});

test('customer registration page has password policy checklist, toggles, inline errors and loading submit', async () => {
  const [blade, js, css] = await Promise.all([
    read('resources/views/customer/register.blade.php'),
    read('resources/js/account.js'),
    read('resources/css/account.css'),
  ]);
  assert.match(blade, /data-account-form="register"/);
  assert.match(blade, /account-password/);
  assert.match(blade, /data-password-toggle="account-password"/);
  assert.match(blade, /data-password-toggle="account-confirm"/);
  assert.match(blade, /account-field-error/);
  assert.match(blade, /policy-checklist|policy-strength/);
  assert.match(js, /is-loading/);
  assert.match(js, /disabled\s*=\s*true/);
  assert.match(css, /\.account-submit/);
});

test('email OTP verification renders six boxes with a hidden code field for the backend contract', async () => {
  const [blade, js] = await Promise.all([
    read('resources/views/customer/verify-email.blade.php'),
    read('resources/js/verify-otp.js'),
  ]);
  assert.match(blade, /data-otp-inputs/);
  assert.match(blade, /class="otp-digit"/);
  assert.match(blade, /name="code"/);
  assert.match(blade, /inputmode="numeric"/);
  assert.match(blade, /autocomplete="\{\{ \$i === 0 \? 'one-time-code' : 'off' \}\}"/);
  assert.match(js, /export function initOtpInputs/);
  assert.match(js, /export function initVerifyResend/);
  assert.match(js, /Backspace/);
  assert.match(js, /paste/);
  // digits-only sanitisation.
  assert.match(js, /replace\(\/\\D\/g/);
});

test('OTP and registration CSS is responsive at 390px and respects reduced motion', async () => {
  const css = await read('resources/css/account.css');
  assert.match(css, /\.otp-inputs/);
  assert.match(css, /\.otp-digit/);
  assert.match(css, /@media\(max-width:650px\)[\s\S]*?\.otp-digit\s*\{[^}]*height:\s*50px/);
  assert.match(css, /prefers-reduced-motion/);
});

test('chatbot widget is lazily initialised and makes no AI request on page load', async () => {
  const storefront = await read('resources/js/storefront.js');
  assert.match(storefront, /import\('\.\/chatbot\.js'\)/);
  const js = await read('resources/js/chatbot.js');
  // No status poll before the panel is opened; only on explicit open click.
  assert.doesNotMatch(js, /setInterval\([^)]*status/i);
});

test('chatbot popup uses spring bloom motion, FAB icon morph, and prefers-reduced-motion guards', async () => {
  const [blade, css, js] = await Promise.all([
    read('resources/views/partials/chatbot.blade.php'),
    read('resources/css/ai-chatbot.css'),
    read('resources/js/chatbot.js'),
  ]);

  // FAB renders stacked bot + close icons and accessible open/close labels.
  assert.match(blade, /chatbot-fab-icon-bot/);
  assert.match(blade, /chatbot-fab-icon-close/);
  assert.match(blade, /data-label-open="Butuh bantuan\?"/);
  assert.match(blade, /data-label-close="Tutup chat"/);
  assert.match(blade, /data-chatbot-toggle-sr/);

  // CSS defines bloom/rise keyframes, transform-origin, and zero transition: all.
  assert.match(css, /@keyframes chatbot-bloom-in/);
  assert.match(css, /@keyframes chatbot-bloom-out/);
  assert.match(css, /@keyframes chatbot-item-rise/);
  assert.match(css, /transform-origin:\s*calc\(100% - 28px\) calc\(100% \+ 28px\)/);
  assert.match(css, /@media \(prefers-reduced-motion: no-preference\)/);
  assert.match(css, /@media \(prefers-reduced-motion: reduce\)[\s\S]*?\.chatbot-fab-icon/);
  assert.match(css, /@media \(prefers-reduced-motion: reduce\)[\s\S]*?\.chatbot-panel\.is-entering/);
  assert.match(css, /@media \(prefers-reduced-motion: reduce\)[\s\S]*?\.chatbot-panel\.is-leaving/);
  assert.doesNotMatch(css, /transition\s*:\s*all\b/i);

  // JS orchestrates enter/exit classes, reduced-motion check, aria-label sync, focus restore, and pagehide cleanup.
  assert.match(js, /prefers-reduced-motion:\s*reduce/);
  assert.match(js, /is-entering/);
  assert.match(js, /is-leaving/);
  assert.match(js, /animationend/);
  assert.match(js, /aria-label/);
  assert.match(js, /restoreFocus/);
  assert.match(js, /addEventListener\('pagehide'/);
});

test('chatbot product cards render image, name, brand, price, stock state and product link', async () => {
  const js = await read('resources/js/chatbot.js');

  // Card is an anchor to the product page.
  assert.match(js, /card\.className = 'chatbot-product-card'/);
  assert.match(js, /card\.href = product\.url \|\| '#'/);

  // Thumbnail only when an actual image URL exists — no hardcoded placeholder
  // image, no broken img for products without a photo.
  assert.match(js, /if \(product\.image\) \{/);
  assert.match(js, /img\.className = 'chatbot-product-thumb'/);
  assert.match(js, /img\.loading = 'lazy'/);
  assert.doesNotMatch(js, /placeholder.*\.(svg|png|jpg)/i);

  // Name, brand + price meta, and stock label per card.
  assert.match(js, /chatbot-product-name/);
  assert.match(js, /chatbot-product-meta/);
  assert.match(js, /\[product\.brand, product\.price\]\.filter\(Boolean\)/);
  assert.match(js, /product\.in_stock \? ' is-in' : ' is-out'/);
  assert.match(js, /product\.stock_label \|\| \(product\.in_stock \? 'Tersedia' : 'Stok habis'\)/);
});

test('chatbot widget shows a loading state and never renders raw provider or exception text', async () => {
  const js = await read('resources/js/chatbot.js');

  // Typing indicator while a single request is in flight.
  assert.match(js, /chatbot-typing/);
  assert.match(js, /setBusy\(true\)/);
  assert.match(js, /setBusy\(false\)/);

  // Errors are always replaced by friendly copy.
  assert.match(js, /Maaf, terjadi kendala\. Coba lagi\./);
  assert.match(js, /Maaf, koneksi terputus\. Coba lagi\./);

  // One action = one request: busy guard + quick chips call the same guarded
  // sendMessage path, and the form submit handler does not fire a second send.
  const submitBlock = js.slice(js.indexOf("form?.addEventListener('submit'"));
  assert.match(submitBlock, /event\.preventDefault\(\)/);
  assert.match(js, /if \(btn\.disabled\) return;/);
  assert.match(js, /if \(!message \|\| !aiEnabled \|\| busy\) return;/);

  // No raw exception/provider error strings get interpolated into the bubble.
  assert.doesNotMatch(js, /error\.message/);
  assert.doesNotMatch(js, /exception\.message/);
});
