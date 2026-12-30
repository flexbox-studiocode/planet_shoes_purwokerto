import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { translate } from '../../resources/js/language.js';

const root = fileURLToPath(new URL('../../', import.meta.url));
const read = (rel) => readFile(path.join(root, rel), 'utf8');

test('editorial.css removes the double diagonal stripe from the fitting event card', async () => {
  const editorialCss = await read('resources/css/editorial.css');
  assert.doesNotMatch(editorialCss, /\.event-visual-fitting::before/);
  assert.match(editorialCss, /\.event-visual-fitting\{background:linear-gradient/);
});

test('checkout displays courier estimates when available and marks courier and service logos visible', async () => {
  const [checkoutBlade, pagesCss, cataloguePhp] = await Promise.all([
    read('resources/views/checkout.blade.php'),
    read('resources/css/pages.css'),
    read('app/Services/Shipping/RateMapper/ServiceCatalogue.php'),
  ]);

  assert.match(checkoutBlade, /class="svc-etd"[^>]*>\$\{etd\}/);
  assert.match(checkoutBlade, /Estimasi \{\{\s*\$rate\['etd'\]\s*\}\}/);
  assert.match(checkoutBlade, /Estimasi belum tersedia dari kurir/);
  assert.match(checkoutBlade, /<img class="is-loaded" src="\$\{safeSrc\}"/);
  assert.match(checkoutBlade, /class="service-badge-icon"><img class="is-loaded" src="\$\{esc\(iconSrc\)\}"/);
  assert.match(pagesCss, /\.logo-box img\{[^}]*visibility:visible/);
  assert.match(pagesCss, /\.service-badge-icon img\{[^}]*visibility:visible/);

  assert.match(cataloguePhp, /'grab'\s*=>\s*\[[^\]]*'name'\s*=>\s*'GrabExpress'/);
  assert.match(cataloguePhp, /'jnt'\s*=>\s*\[[^\]]*'name'\s*=>\s*'J&T Express'/);
  assert.match(cataloguePhp, /'jne'\s*=>\s*\[[^\]]*'name'\s*=>\s*'JNE'/);
});

test('all courier and service SVG logos exist, are valid, and match clean display labels', async () => {
  const expectedSvgs = [
    ['courier-grab.svg', 'GrabExpress'],
    ['courier-jnt.svg', 'J&amp;T Express'],
    ['courier-jne.svg', 'JNE'],
    ['courier-gosend.svg', 'GoSend'],
    ['courier-pos.svg', 'POS Indonesia'],
    ['courier-instant.svg', 'Instant Planet Shoes'],
    ['service-grab-instant.svg', 'Instant'],
    ['service-grab-same-day.svg', 'Same Day'],
    ['service-grab-instant-car.svg', 'Instant Car'],
    ['service-jnt-ez.svg', 'EZ'],
    ['service-jnt-jnd.svg', 'JND'],
    ['service-jne-reg.svg', 'REG'],
    ['service-jne-yes.svg', 'YES'],
    ['service-jne-oke.svg', 'OKE'],
    ['service-jne-jtr.svg', 'JTR'],
    ['service-instant-planet-shoes.svg', 'Instant Planet Shoes'],
  ];

  for (const [filename, expectedLabel] of expectedSvgs) {
    const svg = await read(`public/assets/${filename}`);
    assert.match(svg, /^<svg\b[\s\S]*<\/svg>\s*$/, `${filename} must be valid SVG`);
    assert.match(svg, new RegExp(`<title>${expectedLabel}</title>`), `${filename} title must match ${expectedLabel}`);
    assert.doesNotMatch(svg, />same_day</, `${filename} must not expose raw snake_case`);
    assert.doesNotMatch(svg, />Instant-Car</, `${filename} must not use hyphenated Instant-Car`);
  }

  for (const filename of ['courier-grab.svg', 'courier-jnt.svg', 'courier-jne.svg', 'courier-gosend.svg', 'courier-pos.svg']) {
    const svg = await read(`public/assets/${filename}`);
    assert.match(svg, /<path\b/i, `${filename} must use official vector path geometry`);
    assert.doesNotMatch(svg, /<text\b/i, `${filename} must not use fake <text> placeholders`);
  }

  for (const filename of ['courier-instant.svg', 'service-instant-planet-shoes.svg']) {
    const svg = await read(`public/assets/${filename}`);
    assert.match(svg, /<image\b[^>]*href="data:image\/png;base64,/i, `${filename} must embed the official Planet Shoes artwork`);
    assert.doesNotMatch(svg, />PS</, `${filename} must not use fake PS text placeholder`);
  }

  for (const filename of [
    'service-grab-instant.svg',
    'service-grab-same-day.svg',
    'service-grab-instant-car.svg',
    'service-jnt-ez.svg',
    'service-jnt-jnd.svg',
    'service-jne-reg.svg',
    'service-jne-yes.svg',
    'service-jne-oke.svg',
    'service-jne-jtr.svg',
  ]) {
    const svg = await read(`public/assets/${filename}`);
    assert.match(svg, /<path\b/i, `${filename} must embed official courier vector logo geometry`);
  }
});

test('customer-facing payment copy removes DOIT branding while keeping gateway flow intact', async () => {
  const [paymentService, doitGateway, orderShow, privacyBlade, languageJs] = await Promise.all([
    read('app/Services/Payment/PaymentService.php'),
    read('app/Services/Payment/DoitPaymentGateway.php'),
    read('resources/views/orders/show.blade.php'),
    read('resources/views/policies/privacy.blade.php'),
    read('resources/js/language.js'),
  ]);

  assert.doesNotMatch(paymentService, /\.\s*'\s*\(DOIT\.id\)'/);
  assert.doesNotMatch(doitGateway, /\$parts\[\]\s*=\s*'Bayar melalui: '/);
  assert.doesNotMatch(doitGateway, /QRIS tersedia di halaman pembayaran DOIT\.id/);
  assert.match(doitGateway, /QRIS tersedia di halaman pembayaran\. Gunakan tombol "Lanjutkan pembayaran"/);

  assert.match(orderShow, /@if\(\$record->provider === 'doit'\)/);
  assert.match(orderShow, /Lanjutkan pembayaran/);
  assert.match(orderShow, /QRIS tersedia pada halaman pembayaran resmi\./);
  assert.doesNotMatch(orderShow, /QRIS tersedia pada halaman pembayaran DOIT\.id/);

  assert.doesNotMatch(privacyBlade, /\bDoit\b/i);
  assert.doesNotMatch(languageJs, /DOIT\.id/);
  assert.equal(
    translate('QRIS tersedia pada halaman pembayaran resmi.', 'en'),
    'QRIS is available on the official payment page.',
  );
  assert.equal(
    translate('QRIS tersedia di halaman pembayaran. Gunakan tombol "Lanjutkan pembayaran" untuk membuka halaman pembayaran lengkap.', 'en'),
    'QRIS is available on the payment page. Use the "Continue payment" button to open the full payment page.',
  );
});

test('checkout renders terms checkbox and submit button below total inside order summary', async () => {
  const checkoutBlade = await read('resources/views/checkout.blade.php');
  assert.match(checkoutBlade, /<form[^>]*class="checkout-layout section-one-checkout-grid"[^>]*id="checkout-form"/);
  const asideMatch = checkoutBlade.match(/<aside class="cart-summary section-one-checkout-summary">([\s\S]*?)<\/aside>/);
  assert.ok(asideMatch, 'checkout order summary aside must exist');
  const aside = asideMatch[1];
  const totalIndex = aside.indexOf('id="checkout-estimate"');
  const termsIndex = aside.indexOf('name="terms"');
  const submitIndex = aside.indexOf('Lanjut ke pembayaran');
  assert.ok(totalIndex >= 0, 'total estimate must live inside order summary');
  assert.ok(termsIndex > totalIndex, 'terms checkbox must render after total estimate');
  assert.ok(submitIndex > termsIndex, 'submit button must render after terms checkbox');
});
