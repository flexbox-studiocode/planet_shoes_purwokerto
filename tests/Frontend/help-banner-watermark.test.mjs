import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (rel) => fs.readFileSync(path.join(root, rel), 'utf8');

test('help banner renders Planet and Shoes watermarks without stray SVG overlays', () => {
  const home = read('resources/views/home.blade.php');
  const sectionMatch = home.match(/<section class="contact home-original" id="bantuan">([\s\S]*?)<\/section>/);
  assert.ok(sectionMatch, 'help banner section #bantuan must exist');

  const artMatch = sectionMatch[1].match(/<div class="contact-art"[^>]*>([\s\S]*?)<\/div>/);
  assert.ok(artMatch, '.contact-art container must exist inside #bantuan');

  const artHtml = artMatch[1];
  assert.match(artHtml, /<span>Planet<\/span>/);
  assert.match(artHtml, /<span>Shoes<\/span>/);
  assert.doesNotMatch(artHtml, /<img\b/i, '.contact-art must not render opaque overlay images');
  assert.doesNotMatch(artHtml, /c27184c006b84eb2\.svg/);
  assert.doesNotMatch(artHtml, /6d1d6b5570774684\.svg/);
});

test('help banner CSS keeps Planet watermark visible on desktop and mobile', () => {
  const pagesCss = read('resources/css/pages.css');

  assert.doesNotMatch(pagesCss, /\.contact-art>img\b/, 'obsolete .contact-art>img rules must be removed');

  const firstChildRules = [...pagesCss.matchAll(/\.contact-art>span:first-child\{([^}]+)\}/g)];
  assert.equal(firstChildRules.length, 2, 'desktop and mobile .contact-art>span:first-child rules must exist');

  const desktopTop = Number(firstChildRules[0][1].match(/top:\s*(-?\d+)px/)?.[1]);
  const desktopRight = Number(firstChildRules[0][1].match(/right:\s*(-?\d+)px/)?.[1]);
  assert.ok(Number.isFinite(desktopTop) && desktopTop >= -36, `desktop Planet top offset (${desktopTop}px) clips the wordmark`);
  assert.ok(Number.isFinite(desktopRight) && desktopRight >= -16, `desktop Planet right offset (${desktopRight}px) clips the wordmark`);

  const mobileTop = Number(firstChildRules[1][1].match(/top:\s*(-?\d+)px/)?.[1]);
  const mobileRight = Number(firstChildRules[1][1].match(/right:\s*(-?\d+)px/)?.[1]);
  assert.ok(Number.isFinite(mobileTop) && mobileTop >= -18, `mobile Planet top offset (${mobileTop}px) clips the wordmark`);
  assert.ok(Number.isFinite(mobileRight) && mobileRight >= -8, `mobile Planet right offset (${mobileRight}px) clips the wordmark`);
});
