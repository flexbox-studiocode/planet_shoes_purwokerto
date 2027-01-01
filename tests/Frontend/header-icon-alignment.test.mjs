import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import test from 'node:test';

const read = path => fs.readFile(new URL(`../../${path}`, import.meta.url), 'utf8');

test('notification bell and profile avatar share consistent visual ring dimensions across breakpoints', async () => {
  const [header, memberCss] = await Promise.all([
    read('resources/views/partials/header.blade.php'),
    read('resources/css/member-clean.css'),
  ]);

  assert.match(header, /class="icon-button notif-bell-trigger"[\s\S]*?<span class="notif-bell-ring" aria-hidden="true">/);
  assert.match(memberCss, /\.site-header \.header-actions \.notif-bell-trigger\s*\{[^}]*border:\s*0;[^}]*background:\s*transparent;/);
  assert.match(memberCss, /\.notif-bell-ring\s*\{[^}]*width:\s*36px;[^}]*height:\s*36px;/);
  assert.match(memberCss, /@media \(min-width: 941px\) and \(max-width: 1100px\)\s*\{[\s\S]*?\.account-member-crown-avatar\s*\{[^}]*width:\s*34px;[^}]*height:\s*34px;/);
  assert.match(memberCss, /@media \(min-width: 941px\) and \(max-width: 1100px\)\s*\{[\s\S]*?\.notif-bell-ring\s*\{[^}]*width:\s*34px;[^}]*height:\s*34px;/);
  assert.match(memberCss, /@media \(max-width: 760px\)\s*\{[\s\S]*?\.notif-bell-ring\s*\{[^}]*width:\s*32px;[^}]*height:\s*32px;/);
  assert.match(memberCss, /@media \(max-width: 359px\)\s*\{[\s\S]*?\.notif-bell-ring\s*\{[^}]*width:\s*30px;[^}]*height:\s*30px;/);
});
