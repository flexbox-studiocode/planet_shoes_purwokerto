import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile, stat, readdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
test('every homepage image reference resolves to a non-empty local export', async () => {
  const sources = await Promise.all(['resources/views/home.blade.php', 'resources/views/events.blade.php', 'resources/views/event.blade.php', 'resources/views/partials/eventposter.blade.php', 'resources/css/editorial.css', 'resources/views/partials/header.blade.php', 'resources/views/partials/footer.blade.php', 'resources/js/storefront.js', 'resources/js/catalog.js']
    .map(file => readFile(path.join(root, file), 'utf8')));
  const images = new Set(sources.flatMap(source => [...source.matchAll(/[a-f0-9]{16}\.(?:png|svg)/g)].map(match => match[0])));
  assert.ok(images.size > 0);
  for (const image of images) {
    const entry = await stat(path.join(root, 'public/assets', image));
    assert.ok(entry.isFile() && entry.size > 0, image);
  }
  assert.ok((await readdir(path.join(root, 'public/assets'))).length >= 106);
});

test('runtime source does not load temporary Figma URLs', async () => {
  for (const file of ['resources/views/home.blade.php', 'resources/js/storefront.js', 'resources/css/storefront.css']) {
    const source = await readFile(path.join(root, file), 'utf8');
    assert.doesNotMatch(source, /https:\/\/www\.figma\.com\/api\/mcp\/asset/);
  }
});

test('storefront uses the Vite entrypoints and no longer shows a catalog notice', async () => {
  const template = await readFile(path.join(root, 'resources/views/partials/head.blade.php'), 'utf8');
  assert.match(template, /@vite\(\['resources\/css\/app\.css', 'resources\/js\/app\.js'\]\)/);
  assert.doesNotMatch(template, /asset\('(?:app\.js|styles\.css)'\)/);
  const home = await readFile(path.join(root, 'resources/views/home.blade.php'), 'utf8');
  assert.doesNotMatch(home, /Info katalog|partials\.notice/);
});

test('every illustrated category card asset has both PNG and WebP exports', async () => {
  const storefront = await readFile(path.join(root, 'resources/js/storefront.js'), 'utf8');
  const primaryBlock = storefront.match(/const categories = \[([\s\S]*?)\];/)?.[1] || '';
  const extraBlock = storefront.match(/const extraCategoryArtwork = \{([\s\S]*?)\};/)?.[1] || '';
  const pngFiles = [...`${primaryBlock}\n${extraBlock}`.matchAll(/[a-f0-9]{16}\.png/g)].map(match => match[0]);
  assert.equal(pngFiles.length, 21);
  assert.equal(new Set(pngFiles).size, 21);
  for (const png of pngFiles) {
    const webp = png.replace(/\.png$/, '.webp');
    const [pngStat, webpStat] = await Promise.all([
      stat(path.join(root, 'public/assets', png)),
      stat(path.join(root, 'public/assets', webp)),
    ]);
    assert.ok(pngStat.isFile() && pngStat.size > 0, png);
    assert.ok(webpStat.isFile() && webpStat.size > 0, webp);
  }
});
