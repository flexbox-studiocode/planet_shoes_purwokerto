import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';
import { translate } from '../../resources/js/language.js';

const root = process.cwd();
const dialogsHtml = fs.readFileSync(path.join(root, 'resources/views/partials/dialogs.blade.php'), 'utf8');
const pagesCss = fs.readFileSync(path.join(root, 'resources/css/pages.css'), 'utf8');

test('login required dialog keeps required hooks and renders centered colorful structure', () => {
  const match = dialogsHtml.match(/<dialog id="login-required-dialog"[\s\S]*?<\/dialog>/);
  assert.ok(match, '#login-required-dialog should exist in dialogs.blade.php');
  const modal = match[0];

  assert.match(modal, /class="info-dialog login-required-dialog"/);
  assert.match(modal, /id="login-required-title"/);
  assert.match(modal, /id="login-required-desc"/);
  assert.match(modal, /href="\/checkout\/masuk" data-login-required-login/);
  assert.match(modal, /href="\/daftar" data-login-required-register/);
  assert.match(modal, /class="icon-button login-dialog-close"/);
  assert.match(modal, /class="login-dialog-badge"/);
  assert.match(modal, /class="login-dialog-reassurance"/);
});

test('login required dialog CSS uses red close button, Concept A palette, and zero gradients', () => {
  const rules = pagesCss
    .split(/\r?\n/)
    .filter((line) => line.includes('login-required-dialog') || line.includes('login-dialog-'));
  assert.ok(rules.length >= 10, 'Expected login dialog CSS rules in pages.css');

  const combined = rules.join('\n');
  assert.match(combined, /\.login-dialog-close\{[^}]*background:#dc2626/i);
  assert.match(combined, /\.login-dialog-close:hover\{[^}]*background:#b91c1c/i);
  assert.match(combined, /\.login-dialog-badge\{[^}]*background:#ffea00/i);
  assert.match(combined, /\.login-dialog-btn-register\{[^}]*background:#ffea00/i);
  assert.match(combined, /\.login-dialog-btn-login\{[^}]*background:#111111/i);
  assert.doesNotMatch(combined, /gradient\(/i);
});

test('login required dialog updated Indonesian copy translates cleanly to English', () => {
  assert.equal(
    translate('Masuk ke akun Planet Shoes atau buat akun baru untuk menyelesaikan pesananmu.', 'en'),
    'Sign in to your Planet Shoes account or create a new one to complete your order.',
  );
  assert.equal(
    translate('Keranjang & pilihan ukuranmu tetap tersimpan otomatis.', 'en'),
    'Your bag and size selection stay saved automatically.',
  );
});
