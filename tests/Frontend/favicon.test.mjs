import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { inflateSync } from 'node:zlib';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { handlePreviewRequest } from '../../scripts/preview.mjs';

const root = fileURLToPath(new URL('../../', import.meta.url));
const PNG_SIGNATURE = Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]);

function paethPredictor(a, b, c) {
  const p = a + b - c;
  const pa = Math.abs(p - a);
  const pb = Math.abs(p - b);
  const pc = Math.abs(p - c);
  if (pa <= pb && pa <= pc) return a;
  if (pb <= pc) return b;
  return c;
}

function decodeRgbaPng(buffer) {
  assert.ok(buffer.length >= 33, 'PNG buffer too short');
  assert.ok(buffer.subarray(0, 8).equals(PNG_SIGNATURE), 'Invalid PNG signature');

  let offset = 8;
  let width = 0;
  let height = 0;
  let bitDepth = 0;
  let colorType = 0;
  const idatChunks = [];

  while (offset + 8 <= buffer.length) {
    const length = buffer.readUInt32BE(offset);
    const type = buffer.subarray(offset + 4, offset + 8).toString('ascii');
    const dataStart = offset + 8;
    const dataEnd = dataStart + length;
    assert.ok(dataEnd + 4 <= buffer.length, `Truncated PNG chunk: ${type}`);

    if (type === 'IHDR') {
      width = buffer.readUInt32BE(dataStart);
      height = buffer.readUInt32BE(dataStart + 4);
      bitDepth = buffer[dataStart + 8];
      colorType = buffer[dataStart + 9];
    } else if (type === 'IDAT') {
      idatChunks.push(buffer.subarray(dataStart, dataEnd));
    } else if (type === 'IEND') {
      break;
    }
    offset = dataEnd + 4;
  }

  assert.equal(bitDepth, 8, `Expected 8-bit PNG, got ${bitDepth}`);
  assert.equal(colorType, 6, `Expected RGBA PNG (colorType 6), got ${colorType}`);

  const bpp = 4;
  const stride = width * bpp;
  const raw = inflateSync(Buffer.concat(idatChunks));
  assert.equal(raw.length, height * (stride + 1), 'Unexpected inflated PNG scanline length');

  const pixels = Buffer.alloc(height * stride);
  for (let y = 0; y < height; y++) {
    const filter = raw[y * (stride + 1)];
    const srcStart = y * (stride + 1) + 1;
    const dstStart = y * stride;
    const prevStart = (y - 1) * stride;

    for (let x = 0; x < stride; x++) {
      const value = raw[srcStart + x];
      const left = x >= bpp ? pixels[dstStart + x - bpp] : 0;
      const up = y > 0 ? pixels[prevStart + x] : 0;
      const upLeft = y > 0 && x >= bpp ? pixels[prevStart + x - bpp] : 0;

      let recon;
      if (filter === 0) recon = value;
      else if (filter === 1) recon = (value + left) & 0xff;
      else if (filter === 2) recon = (value + up) & 0xff;
      else if (filter === 3) recon = (value + ((left + up) >> 1)) & 0xff;
      else if (filter === 4) recon = (value + paethPredictor(left, up, upLeft)) & 0xff;
      else assert.fail(`Unsupported PNG filter type: ${filter}`);

      pixels[dstStart + x] = recon;
    }
  }

  const getPixel = (x, y) => {
    const i = (y * width + x) * bpp;
    return [pixels[i], pixels[i + 1], pixels[i + 2], pixels[i + 3]];
  };

  return { width, height, colorType, getPixel };
}

function assertTransparentCornersAndBrandYellow(png, label) {
  const { width, height, getPixel } = png;
  const corners = [
    getPixel(0, 0),
    getPixel(width - 1, 0),
    getPixel(0, height - 1),
    getPixel(width - 1, height - 1),
  ];
  for (const [r, g, b, a] of corners) {
    assert.equal(a, 0, `${label} corner must be transparent (alpha=0), got rgba(${r},${g},${b},${a})`);
  }

  const yMin = Math.floor(height * 0.25);
  const yMax = Math.ceil(height * 0.75);
  const xMin = Math.floor(width * 0.1);
  const xMax = Math.ceil(width * 0.9);
  let yellowCount = 0;
  for (let y = yMin; y < yMax; y++) {
    for (let x = xMin; x < xMax; x++) {
      const [r, g, b, a] = getPixel(x, y);
      if (a === 255 && r > 200 && g > 180 && b < 60) yellowCount++;
    }
  }
  assert.ok(yellowCount > 0, `${label} must contain opaque Planet Shoes yellow brand pixels in center`);
}

async function requestPreview(url, method = 'GET') {
  let status = 200;
  let body = '';
  await handlePreviewRequest({ url, method }, {
    setHeader() {},
    writeHead(code) { status = code; },
    end(chunk) { body = chunk === undefined ? '' : chunk.toString(); },
  });
  return { status, body };
}

test('PNG favicons are RGBA with transparent corners and brand yellow pixels', async () => {
  const favicon32 = decodeRgbaPng(await readFile(path.join(root, 'public/assets/favicon-32.png')));
  assert.equal(favicon32.width, 32);
  assert.equal(favicon32.height, 32);
  assertTransparentCornersAndBrandYellow(favicon32, 'favicon-32.png');

  const appleIcon = decodeRgbaPng(await readFile(path.join(root, 'public/assets/apple-touch-icon.png')));
  assert.equal(appleIcon.width, 180);
  assert.equal(appleIcon.height, 180);
  assertTransparentCornersAndBrandYellow(appleIcon, 'apple-touch-icon.png');
});

test('favicon.ico contains multi-size 16/32/48 transparent PNG entries', async () => {
  const ico = await readFile(path.join(root, 'public/favicon.ico'));
  assert.ok(ico.length >= 6 + 16 * 3, 'ICO buffer too short');
  assert.equal(ico.readUInt16LE(0), 0, 'ICO reserved must be 0');
  assert.equal(ico.readUInt16LE(2), 1, 'ICO type must be 1');
  const count = ico.readUInt16LE(4);
  assert.ok(count >= 3, `Expected at least 3 ICO entries, got ${count}`);

  const sizes = [];
  for (let i = 0; i < count; i++) {
    const entryOffset = 6 + i * 16;
    const width = ico[entryOffset] === 0 ? 256 : ico[entryOffset];
    const height = ico[entryOffset + 1] === 0 ? 256 : ico[entryOffset + 1];
    const size = ico.readUInt32LE(entryOffset + 8);
    const dataOffset = ico.readUInt32LE(entryOffset + 12);
    const chunk = ico.subarray(dataOffset, dataOffset + size);
    sizes.push(`${width}x${height}`);
    if (chunk.subarray(0, 8).equals(PNG_SIGNATURE)) {
      const png = decodeRgbaPng(chunk);
      assert.equal(png.width, width);
      assert.equal(png.height, height);
      assertTransparentCornersAndBrandYellow(png, `favicon.ico (${width}x${height})`);
    }
  }

  for (const expected of ['16x16', '32x32', '48x48']) {
    assert.ok(sizes.includes(expected), `favicon.ico must include ${expected}, got ${sizes.join(', ')}`);
  }
});

test('favicon links use ?v=2 cache busting across storefront, 404, and admin templates', async () => {
  const home = await requestPreview('/');
  assert.equal(home.status, 200);
  assert.match(home.body, /<link rel="icon" href="\/favicon\.ico\?v=2" sizes="any">/);
  assert.match(home.body, /<link rel="icon" type="image\/png" sizes="32x32" href="\/assets\/favicon-32\.png\?v=2">/);
  assert.match(home.body, /<link rel="apple-touch-icon" sizes="180x180" href="\/assets\/apple-touch-icon\.png\?v=2">/);

  const notFound = await requestPreview('/tidak-ada-halaman-ini');
  assert.equal(notFound.status, 404);
  assert.match(notFound.body, /<link rel="icon" href="\/favicon\.ico\?v=2" sizes="any">/);
  assert.match(notFound.body, /<link rel="icon" type="image\/png" sizes="32x32" href="\/assets\/favicon-32\.png\?v=2">/);

  const [adminLayout, adminLogin] = await Promise.all([
    readFile(path.join(root, 'resources/views/admin/layout.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/admin/login.blade.php'), 'utf8'),
  ]);
  assert.match(adminLayout, /<link rel="icon" href="\{\{ asset\('favicon\.ico'\) \}\}\?v=2" sizes="any">/);
  assert.match(adminLogin, /<link rel="icon" href="\{\{ asset\('favicon\.ico'\) \}\}\?v=2">/);

  for (const url of ['/favicon.ico?v=2', '/assets/favicon-32.png?v=2', '/assets/apple-touch-icon.png?v=2']) {
    const res = await requestPreview(url, 'HEAD');
    assert.equal(res.status, 200, url);
  }
});
