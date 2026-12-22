import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

function read(path) {
  return readFileSync(path, 'utf8');
}

function relativeLuminance(hex) {
  const clean = hex.replace('#', '');
  const full = clean.length === 3 ? clean.split('').map(c => c + c).join('') : clean;
  const [r, g, b] = [0, 2, 4].map(i => {
    const s = parseInt(full.slice(i, i + 2), 16) / 255;
    return s <= 0.03928 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4);
  });
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function contrastRatio(a, b) {
  const l1 = relativeLuminance(a);
  const l2 = relativeLuminance(b);
  return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
}

test('storefront discount ribbon meets WCAG AA 4.5:1 contrast with white text', () => {
  const css = read('resources/css/storefront.css');
  const match = css.match(/\.discount\{[^}]*background:\s*(#[0-9a-fA-F]{3,6})/);
  assert.ok(match, 'Expected .discount background color in storefront.css');
  assert.ok(contrastRatio(match[1], '#ffffff') >= 4.5, `Expected ${match[1]} on #ffffff >= 4.5:1`);
});

test('admin sidebar section labels meet WCAG AA 4.5:1 contrast on dark sidebar', () => {
  const css = read('resources/css/admin.css');
  const match = css.match(/\.admin-nav-label\s*\{[^}]*color:\s*(#[0-9a-fA-F]{3,6})/);
  assert.ok(match, 'Expected .admin-nav-label color in admin.css');
  assert.ok(contrastRatio(match[1], '#141414') >= 4.5, `Expected ${match[1]} on #141414 >= 4.5:1`);
});

test('disabled size chip base text color meets WCAG AA 4.5:1 contrast', () => {
  const css = read('resources/css/pages.css');
  const match = css.match(/\.size-buttons input:disabled\+span\{[^}]*color:\s*(#[0-9a-fA-F]{3,6})/);
  assert.ok(match, 'Expected disabled size chip color in pages.css');
  assert.ok(contrastRatio(match[1], '#f5f5f2') >= 4.5, `Expected ${match[1]} on #f5f5f2 >= 4.5:1`);
});

test('catalog heading hierarchy, admin login skip link, and home main focus target are defined', () => {
  const catalog = read('resources/views/catalog.blade.php');
  assert.match(catalog, /<h2 class="sr-only">Daftar produk<\/h2>/);
  assert.match(catalog, /<main id="main" tabindex="-1"/);

  const adminLogin = read('resources/views/admin/login.blade.php');
  assert.match(adminLogin, /class="admin-skip" href="#main"/);
  assert.match(adminLogin, /<main class="admin-login-main" id="main" tabindex="-1">/);

  const home = read('resources/views/home.blade.php');
  assert.match(home, /<main id="main" tabindex="-1">/);
});

test('mobile policy links and footer/size-guide buttons meet 24px WCAG 2.5.8 target height', () => {
  const policies = read('resources/css/policies.css');
  assert.match(policies, /\.footer-policies a,\.footer-policies button\{[^}]*min-height:\s*24px/);

  const sectionSix = read('resources/css/section-six.css');
  assert.match(sectionSix, /\.site-footer \.footer-grid button\s*\{[^}]*min-height:\s*24px/);
  assert.match(sectionSix, /\[data-page="product"\]\s*\[data-size-guide\]\s*\{[^}]*min-height:\s*24px/);
});
