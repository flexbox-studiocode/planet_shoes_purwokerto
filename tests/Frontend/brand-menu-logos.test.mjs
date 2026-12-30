import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { baseBrandLogos, additionalBrandLogos } from '../../resources/js/brand-logos.js';

const root = fileURLToPath(new URL('../../', import.meta.url));

test('header brand dropdown wires CMS logos with bundled logo fallback and clean CSS sizing', async () => {
  const [headerBlade, navJs, brandMenuCss] = await Promise.all([
    readFile(path.join(root, 'resources/views/partials/header.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/js/navigation.js'), 'utf8'),
    readFile(path.join(root, 'resources/css/brand-menu.css'), 'utf8'),
  ]);

  assert.match(headerBlade, /<script id="brand-logo-data" type="application\/json">\{!!\s*json_encode\(/, 'brand-logo-data must emit unescaped JSON');
  assert.match(headerBlade, /<script id="brand-menu-data" type="application\/json">\{!!\s*json_encode\(/, 'brand-menu-data must emit unescaped JSON');
  assert.match(navJs, /readBrandMenuData/);
  assert.match(navJs, /baseBrandLogos/);
  assert.match(navJs, /additionalBrandLogos/);
  assert.match(navJs, /brand-choice-mark--logo/);
  assert.match(navJs, /brand-choice-logo--cropped/);
  assert.match(brandMenuCss, /\.brand-choice-mark--logo/);
  assert.match(brandMenuCss, /\.brand-choice-logo\s*\{[^}]*object-fit:\s*contain/);
  assert.match(brandMenuCss, /\.brand-choice-logo--cropped\s*\{[^}]*object-fit:\s*cover/);

  // Core flagship brands all resolve to existing bundled assets.
  for (const name of ['Adidas', 'Nike', 'Puma', 'Specs', 'Ortuseight', 'Mills']) {
    assert.ok(baseBrandLogos[name], `${name} should have a bundled logo`);
  }
  assert.ok(additionalBrandLogos.Asics && additionalBrandLogos.Yonex && additionalBrandLogos.Ardiles);
});
