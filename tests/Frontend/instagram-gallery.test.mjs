import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile, stat } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { handlePreviewRequest } from '../../scripts/preview.mjs';
import { initTouchSocialGallery } from '../../resources/js/home-interactions.js';

const root = fileURLToPath(new URL('../../', import.meta.url));
const PNG_SIGNATURE = Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]);

function readPngHeader(buffer) {
  assert.ok(buffer.length >= 26, 'PNG buffer too short');
  assert.ok(buffer.subarray(0, 8).equals(PNG_SIGNATURE), 'Invalid PNG signature');
  assert.equal(buffer.subarray(12, 16).toString('ascii'), 'IHDR');
  return {
    width: buffer.readUInt32BE(16),
    height: buffer.readUInt32BE(20),
    colorType: buffer[25],
  };
}

async function getHomeHtml() {
  let body = '';
  let status = 200;
  await handlePreviewRequest({ url: '/', method: 'GET' }, {
    setHeader() {},
    writeHead(code) { status = code; },
    end(chunk) { body = chunk === undefined ? '' : chunk.toString(); },
  });
  return { status, body };
}

test('all 12 Instagram gallery assets exist as non-grayscale RGB/RGBA PNGs with WebP siblings', async () => {
  const homeBlade = await readFile(path.join(root, 'resources/views/home.blade.php'), 'utf8');
  const sectionMatch = homeBlade.match(/<section class="social-wall"[\s\S]*?<\/section>/);
  assert.ok(sectionMatch, 'Missing .social-wall section in home.blade.php');

  const assetMatches = [...sectionMatch[0].matchAll(/<a class="social-tile"[^>]*><img data-asset="([a-f0-9]{16}\.png)"/g)].map(m => m[1]);
  assert.equal(assetMatches.length, 12);

  for (const pngName of assetMatches) {
    const pngPath = path.join(root, 'public/assets', pngName);
    const webpPath = path.join(root, 'public/assets', pngName.replace(/\.png$/, '.webp'));
    const [pngBuffer, pngStat, webpStat] = await Promise.all([
      readFile(pngPath),
      stat(pngPath),
      stat(webpPath),
    ]);
    assert.ok(pngStat.isFile() && pngStat.size > 0, pngName);
    assert.ok(webpStat.isFile() && webpStat.size > 0, pngName.replace(/\.png$/, '.webp'));

    const header = readPngHeader(pngBuffer);
    assert.ok(header.width > 0 && header.height > 0, pngName);
    assert.ok([2, 6].includes(header.colorType), `${pngName} must use RGB/RGBA color type (got ${header.colorType})`);
  }
});

test('rendered homepage Instagram gallery uses 12 external anchor tiles and valid CSS hover transitions', async () => {
  const { status, body } = await getHomeHtml();
  assert.equal(status, 200);

  const tiles = [...body.matchAll(/<a class="social-tile" href="https:\/\/www\.instagram\.com\/planetshoespwt\.id\/" target="_blank" rel="noopener noreferrer" aria-label="[^"]+">/g)];
  assert.equal(tiles.length, 12);
  assert.match(body, /<a class="social-link" href="https:\/\/www\.instagram\.com\/planetshoespwt\.id\/" target="_blank" rel="noopener noreferrer">/);
  assert.doesNotMatch(body, /data-social-tile/);

  const interactionsCss = await readFile(path.join(root, 'resources/css/interactions.css'), 'utf8');
  assert.match(interactionsCss, /\.social-tile\{[^}]*cursor:pointer/);
  assert.match(interactionsCss, /\.social-grid \.social-tile img\{[^}]*filter:grayscale\(1\) brightness\(\.58\)/);
  assert.doesNotMatch(interactionsCss, /\.social-tile:first-child/);
  assert.match(interactionsCss, /@media\(hover:hover\) and \(pointer:fine\)\{[\s\S]*?\.social-grid \.social-tile:hover img\{filter:grayscale\(0\) brightness\(1\)\}[\s\S]*?\.social-tile:hover::after\{opacity:1\}[\s\S]*?\.social-tile:hover\{z-index:1\}/);
  assert.match(interactionsCss, /\.social-grid \.social-tile:focus-visible img\{filter:grayscale\(0\) brightness\(1\)\}/);
  assert.match(interactionsCss, /@media\(prefers-reduced-motion:no-preference\)\{[\s\S]*?\.social-tile img\{transition:filter \.25s ease\}[\s\S]*?\.social-tile::after\{transition:opacity \.25s ease\}/);
  assert.match(interactionsCss, /\.social-panel\{[^}]*pointer-events:none/);
  assert.match(interactionsCss, /\.social-panel \.social-link\{[^}]*pointer-events:auto/);
});

test('mobile gallery is colored by default and wide touch screens can reveal tiles', async () => {
  const homeInteractions = await readFile(path.join(root, 'resources/js/home-interactions.js'), 'utf8');
  const interactionsCss = await readFile(path.join(root, 'resources/css/interactions.css'), 'utf8');

  assert.match(homeInteractions, /export function initTouchSocialGallery/);
  assert.match(homeInteractions, /window\.matchMedia\('\(min-width: 761px\) and \(hover: none\) and \(pointer: coarse\)'\)/);
  assert.match(interactionsCss, /@media \(max-width:760px\)\{\s*\.social-grid \.social-tile img\{filter:none\}/);
  assert.match(homeInteractions, /event\.preventDefault\(\)/);
  assert.match(homeInteractions, /tile\.classList\.contains\('is-color-revealed'\)/);
  assert.match(homeInteractions, /Ketuk lagi untuk membuka Instagram/);
  assert.match(interactionsCss, /@media\(hover:none\) and \(pointer:coarse\)\{[\s\S]*?\.social-tile\.is-color-revealed img\{filter:grayscale\(0\) brightness\(1\)\}/);
});

test('touch social tile needs a second tap to open while keyboard activation remains direct', () => {
  const createTile = label => {
    const listeners = new Map();
    const classes = new Set();
    const attributes = new Map([['aria-label', label]]);
    return {
      classList: {
        add: value => classes.add(value),
        remove: value => classes.delete(value),
        contains: value => classes.has(value),
      },
      addEventListener: (name, callback) => listeners.set(name, callback),
      getAttribute: name => attributes.get(name) || null,
      setAttribute: (name, value) => attributes.set(name, value),
      click(detail) {
        let prevented = false;
        listeners.get('click')({ detail, preventDefault: () => { prevented = true; } });
        return prevented;
      },
    };
  };
  const firstTile = createTile('Foto 1');
  const secondTile = createTile('Foto 2');
  const thirdTile = createTile('Foto 3');
  const originalWindow = globalThis.window;
  globalThis.window = { matchMedia: () => ({ matches: true }) };

  try {
    initTouchSocialGallery({ querySelectorAll: () => [firstTile, secondTile, thirdTile] });

    assert.equal(firstTile.click(1), true);
    assert.equal(firstTile.classList.contains('is-color-revealed'), true);
    assert.match(firstTile.getAttribute('aria-label'), /Ketuk lagi/);
    assert.equal(firstTile.click(1), false);

    assert.equal(secondTile.click(1), true);
    assert.equal(firstTile.classList.contains('is-color-revealed'), false);
    assert.equal(firstTile.getAttribute('aria-label'), 'Foto 1');
    assert.equal(secondTile.classList.contains('is-color-revealed'), true);
    assert.equal(thirdTile.click(0), false);
    assert.equal(thirdTile.classList.contains('is-color-revealed'), false);
  } finally {
    if (originalWindow === undefined) delete globalThis.window;
    else globalThis.window = originalWindow;
  }
});
