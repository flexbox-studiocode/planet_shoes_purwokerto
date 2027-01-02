import test from 'node:test';
import assert from 'node:assert/strict';
import { readdir, readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));

test('region and background JSON fetches send X-Requested-With so Laravel previous URL stays intact', async () => {
  const [checkoutBlade, accountHubJs, chatbotJs, mapPickerJs, branchJs] = await Promise.all([
    readFile(path.join(root, 'resources/views/checkout.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/js/account-hub.js'), 'utf8'),
    readFile(path.join(root, 'resources/js/chatbot.js'), 'utf8'),
    readFile(path.join(root, 'resources/js/map-picker.js'), 'utf8'),
    readFile(path.join(root, 'resources/js/branch.js'), 'utf8'),
  ]);

  assert.match(checkoutBlade, /fetch\(url,\s*\{[^}]*'X-Requested-With':\s*'XMLHttpRequest'/);
  assert.match(accountHubJs, /fetch\(full,\s*\{[^}]*'X-Requested-With':\s*'XMLHttpRequest'/);
  assert.match(accountHubJs, /fetch\(regionEndpoints\.addresses,\s*\{[^}]*'X-Requested-With':\s*'XMLHttpRequest'/);
  assert.match(chatbotJs, /fetch\(historyUrl,\s*\{[^}]*'X-Requested-With':\s*'XMLHttpRequest'/s);
  assert.match(mapPickerJs, /fetch\(url,\s*\{[^}]*'X-Requested-With':\s*'XMLHttpRequest'/s);
  assert.match(branchJs, /fetch\(form\.dataset\.statusUrl,\s*\{[^}]*'X-Requested-With':\s*'XMLHttpRequest'/s);
});

test('account popover and notification toast anchor cleanly inside narrow mobile viewports', async () => {
  const [interactionsCss, memberCleanCss, navigationJs] = await Promise.all([
    readFile(path.join(root, 'resources/css/interactions.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/member-clean.css'), 'utf8'),
    readFile(path.join(root, 'resources/js/navigation.js'), 'utf8'),
  ]);

  assert.match(interactionsCss, /\.account-popover\{[^}]*grid-template-columns:minmax\(0,1fr\)/);
  assert.match(memberCleanCss, /@media \(max-width: 940px\)[\s\S]*\.account-menu-dropdown\s*\{[^}]*position:\s*static/);
  assert.match(memberCleanCss, /@media \(max-width: 940px\)[\s\S]*\.account-popover\s*\{[^}]*inset-inline:\s*0/);
  assert.match(memberCleanCss, /@media \(max-width: 760px\)[\s\S]*\.ps-notif-toast\s*\{[^}]*inset-inline:\s*12px/);
  assert.match(navigationJs, /matchMedia\('\(max-width: 940px\)'\)/);
  assert.match(navigationJs, /addEventListener\('resize',\s*scheduleAccountPosition/);
});

test('birth-date picker dialog shrinks cleanly at 320px and scrolls on short screens', async () => {
  const accountHubCss = await readFile(path.join(root, 'resources/css/account-hub.css'), 'utf8');

  assert.match(accountHubCss, /\.ps-date-dialog\s*\{[^}]*max-height:\s*calc\(100dvh - 24px\)/);
  assert.match(accountHubCss, /\.ps-date-controls\s*\{[^}]*grid-template-columns:\s*36px minmax\(0, 1fr\) 36px/);
  assert.match(accountHubCss, /\.ps-date-selects\s*\{[^}]*grid-template-columns:\s*minmax\(0, 1\.3fr\) minmax\(0, 1fr\)/);
  assert.match(accountHubCss, /\.ps-date-select\s*\{[^}]*min-width:\s*0/);
});

test('chatbot launcher stays fixed bottom-right on catalog and product pages and hides over delete-account modal', async () => {
  const [chatbotJs, aiChatbotCss] = await Promise.all([
    readFile(path.join(root, 'resources/js/chatbot.js'), 'utf8'),
    readFile(path.join(root, 'resources/css/ai-chatbot.css'), 'utf8'),
  ]);

  assert.doesNotMatch(chatbotJs, /trail\.append\(widget\)/);
  assert.doesNotMatch(aiChatbotCss, /:is\(\.breadcrumbs,\s*\.account-hub-breadcrumb\)\s*>\s*\.chatbot-widget/);
  assert.match(aiChatbotCss, /body:has\(#delete-account-modal:not\(\[hidden\]\)\)\s*\.chatbot-widget/);
});

test('no Blade view or storefront JS emits raw U+2197 arrow that iOS renders as Apple Color Emoji', async () => {
  async function walk(dir, ext) {
    const entries = await readdir(dir, { withFileTypes: true });
    const files = [];
    for (const entry of entries) {
      const full = path.join(dir, entry.name);
      if (entry.isDirectory()) files.push(...await walk(full, ext));
      else if (entry.name.endsWith(ext)) files.push(full);
    }
    return files;
  }
  const files = [
    ...await walk(path.join(root, 'resources/views'), '.blade.php'),
    ...await walk(path.join(root, 'resources/js'), '.js'),
  ];
  assert.ok(files.length > 50);
  for (const file of files) {
    const content = await readFile(file, 'utf8');
    assert.doesNotMatch(content, /\u2197/, `${path.relative(root, file)} must use inline SVG or → instead of U+2197 (↗) to avoid iOS emoji fallback`);
  }
});
