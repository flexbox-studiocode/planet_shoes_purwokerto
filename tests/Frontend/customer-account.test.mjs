import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile, readdir, stat } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
const accountIcons = [
  'e70d5fd012007fa8.svg',
  'd8afb3b78adaf270.svg',
  'ac9df774a1c4a52c.svg',
  '5e0662d3d8d412a3.svg',
  '7607a0e06bdac3a0.svg',
  'cfa96400cb7b6755.svg',
  'a68bbf7750d2b36c.svg',
];

test('all Figma customer account SVG icons exist and are non-empty valid SVGs', async () => {
  for (const icon of accountIcons) {
    const filePath = path.join(root, 'public/assets', icon);
    const info = await stat(filePath);
    assert.ok(info.isFile() && info.size > 0, `${icon} must be a non-empty file`);
    const content = (await readFile(filePath, 'utf8')).trim();
    assert.ok(content.startsWith('<svg'), `${icon} must start with <svg`);
  }
});

test('customer account views, CSS, and JS contain no temporary Figma asset URLs', async () => {
  const partialDir = path.join(root, 'resources/views/customer/partials');
  const partials = (await readdir(partialDir)).map(name => path.join('resources/views/customer/partials', name));
  const files = [
    'resources/views/customer/profile.blade.php',
    ...partials,
    'resources/css/account-hub.css',
    'resources/js/account-hub.js',
  ];

  for (const file of files) {
    const source = await readFile(path.join(root, file), 'utf8');
    assert.doesNotMatch(source, /https:\/\/www\.figma\.com\/api\/mcp\/asset/, `${file} must not reference temporary Figma URLs`);
  }
});

test('account-hub CSS avoids transition:all and is imported alongside lazy JS module', async () => {
  const [hubCss, appCss, profileCss, head, storefrontJs] = await Promise.all([
    readFile(path.join(root, 'resources/css/account-hub.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/app.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/profile.css'), 'utf8'),
    readFile(path.join(root, 'resources/views/partials/head.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/js/storefront.js'), 'utf8'),
  ]);

  assert.doesNotMatch(hubCss, /transition\s*:\s*all\b/i);
  assert.match(hubCss, /prefers-reduced-motion:\s*reduce/);
  assert.doesNotMatch(appCss, /@import\s+"\.\/account-hub\.css";/);
  assert.match(profileCss, /@import\s+"\.\/account-hub\.css";/);
  assert.match(head, /routeIs\('customer\.profile'\)[\s\S]*?resources\/css\/profile\.css/);
  assert.match(storefrontJs, /import\('\.\/account-hub\.js'\)/);
});
