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

test('section-one.css scales desktop header above 1101px and keeps hero copy clear of prev arrow', async () => {
  const css = await read('resources/css/section-one.css');
  assert.match(css, /@media \(min-width: 1101px\)[\s\S]*?\.customer-section-one \.header-inner\s*\{[^}]*clamp\(/);
  assert.match(css, /\.customer-section-one \.navigation nav > a,[\s\S]*?font-size:\s*clamp\(14px,\s*1\.28vw,\s*16px\)/);
  assert.match(css, /\.customer-section-one \.header-actions\s*\{\s*gap:\s*clamp\(/);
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
