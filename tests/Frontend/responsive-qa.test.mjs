import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
const read = rel => readFile(path.join(root, rel), 'utf8');

test('product card action grid uses intrinsic inline-size container queries and safe minmax tracks', async () => {
  const [storefrontCss, homeCss, sectionTwoCss, sectionSixCss, pagesCss] = await Promise.all([
    read('resources/css/storefront.css'),
    read('resources/css/home.css'),
    read('resources/css/section-two.css'),
    read('resources/css/section-six.css'),
    read('resources/css/pages.css'),
  ]);

  assert.match(storefrontCss, /\.product-actions\{[^}]*grid-template-columns:minmax\(0,1\.25fr\) minmax\(0,1fr\);[^}]*container-type:inline-size;container-name:product-actions\}/);
  assert.match(storefrontCss, /\.product-actions \.button\{[^}]*min-width:0;max-width:100%/);
  assert.match(homeCss, /\[data-page="home"\] \.product-actions\{[^}]*grid-template-columns:minmax\(0,1\.32fr\) minmax\(0,1fr\)\}/);
  assert.match(homeCss, /\[data-page="home"\] \.product-actions \.button\{[^}]*min-width:0;max-width:100%/);
  assert.match(sectionTwoCss, /\.brand-products \.product-card \.product-actions \.button \{[^}]*min-width: 0; max-width: 100%;/);
  assert.match(pagesCss, /\.product-actions\{grid-template-columns:minmax\(0,1fr\)\}/);

  assert.match(sectionSixCss, /@container product-actions \(max-width: 251px\) \{[\s\S]*?\.product-actions, \[data-page="home"\] \.product-actions, \.brand-products \.product-card \.product-actions \{ grid-template-columns: minmax\(0, 1fr\);/);
  assert.match(sectionSixCss, /@container product-actions \(max-width: 140px\) \{/);
});

test('header fitting refinements cover 941-1100px and 1101-1240px without transition: all', async () => {
  const [interactionsCss, sectionOneCss] = await Promise.all([
    read('resources/css/interactions.css'),
    read('resources/css/section-one.css'),
  ]);

  assert.match(interactionsCss, /@media\(min-width:941px\) and \(max-width:1100px\)\{\s*\.site-header>\.header-inner\{width:min\(calc\(100% - 32px\),1184px\);gap:8px\}/);
  assert.match(sectionOneCss, /@media \(min-width: 1101px\) and \(max-width: 1240px\) \{\s*\.site-header > \.header-inner \{/);
  assert.doesNotMatch(interactionsCss, /transition\s*:\s*all\b/i);
  assert.doesNotMatch(sectionOneCss, /transition\s*:\s*all\b/i);
});

test('category directory groups use minmax tracks and stack cleanly below 940px', async () => {
  const categoriesCss = await read('resources/css/categories.css');
  assert.match(categoriesCss, /\.category-directory-groups\{display:grid;grid-template-columns:minmax\(0,2fr\) minmax\(0,1fr\) minmax\(0,1fr\);gap:20px\}/);
  assert.match(categoriesCss, /\.category-directory-group\{min-width:0;/);
  assert.match(categoriesCss, /\.category-directory-group a\{[^}]*min-width:0;overflow-wrap:anywhere;/);
  assert.match(categoriesCss, /@media\(max-width:940px\)\{[\s\S]*?\.category-directory-groups\{grid-template-columns:minmax\(0,1fr\);gap:18px\}/);
});
