import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile, stat, readdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

function readPngDimensions(buf) {
  assert.equal(buf.subarray(0, 8).toString('hex'), '89504e470d0a1a0a', 'Invalid PNG signature');
  return { width: buf.readUInt32BE(16), height: buf.readUInt32BE(20) };
}

function readWebpDimensions(buf) {
  assert.equal(buf.subarray(0, 4).toString('ascii'), 'RIFF', 'Invalid RIFF header');
  assert.equal(buf.subarray(8, 12).toString('ascii'), 'WEBP', 'Invalid WEBP signature');
  const chunk = buf.subarray(12, 16).toString('ascii');
  if (chunk === 'VP8X') {
    return {
      width: buf.readUIntLE(24, 3) + 1,
      height: buf.readUIntLE(27, 3) + 1,
    };
  }
  if (chunk === 'VP8L') {
    const bits = buf.readUInt32LE(21);
    return {
      width: (bits & 0x3fff) + 1,
      height: ((bits >> 14) & 0x3fff) + 1,
    };
  }
  if (chunk === 'VP8 ') {
    return {
      width: buf.readUInt16LE(26) & 0x3fff,
      height: buf.readUInt16LE(28) & 0x3fff,
    };
  }
  throw new Error(`Unsupported WebP chunk: ${chunk}`);
}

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
  assert.equal(pngFiles.length, 23);
  assert.equal(new Set(pngFiles).size, 23);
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

test('socks and bags category artwork exports maintain matching PNG (660x660) and WebP (440x440) dimensions', async () => {
  for (const stem of ['f858cb4836a129c1', '97932a27e61111fe']) {
    const [pngBuf, webpBuf] = await Promise.all([
      readFile(path.join(root, 'public/assets', `${stem}.png`)),
      readFile(path.join(root, 'public/assets', `${stem}.webp`)),
    ]);
    assert.deepEqual(readPngDimensions(pngBuf), { width: 660, height: 660 }, `${stem}.png dimensions`);
    assert.deepEqual(readWebpDimensions(webpBuf), { width: 440, height: 440 }, `${stem}.webp dimensions`);
  }
});
