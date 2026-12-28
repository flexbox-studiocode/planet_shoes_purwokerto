import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { brandNames, navigationCategories, shoppingCategoryGroups, filterBrands, catalogLink, categoryContext, catalogContext } from '../../resources/js/taxonomy.js';

test('brand catalog pages retain the selected brand and category in their heading', () => {
  assert.equal(catalogContext({ brand: 'Adidas' }).title, 'Adidas');
  assert.equal(catalogContext({ brand: 'Adidas', category: 'Running' }).title, 'Adidas · Running');
  assert.equal(catalogContext({ brand: 'Adidas', category: 'Running' }).breadcrumb, 'Adidas · Running');
  assert.equal(catalogContext({ brand: 'unknown', category: 'Running' }).title, 'Running');
});

test('category pages resolve the selected heading and copy without accepting unknown categories', () => {
  for (const value of ['Lifestyle', 'Running', 'Aksesoris']) {
    assert.equal(categoryContext(value).title, value);
    assert.equal(categoryContext(value).category, value);
    assert.ok(categoryContext(value).description.length > 20);
  }
  assert.equal(categoryContext('unknown').title, 'Semua produk');
  assert.equal(categoryContext().category, '');
});

test('navigation preserves all brands and categories supplied in the workbook', async () => {
  const source = JSON.parse((await readFile(new URL('../Fixtures/navigation-source.json', import.meta.url), 'utf8')).replace(/^\uFEFF/, ''));
  assert.deepEqual(brandNames, source.brands);
  assert.equal(brandNames.length, 49);
  assert.equal(navigationCategories.length, 23);
  assert.deepEqual(navigationCategories.map(item => item.source).sort(), [...source.categories].sort());
  assert.equal(new Set(brandNames).size, brandNames.length);
  assert.equal(new Set(navigationCategories.map(item => item.value)).size, navigationCategories.length);
});

test('brand search handles case and whitespace and returns an empty result when unmatched', () => {
  assert.deepEqual(filterBrands('  kAnKy '), ['KANKY']);
  assert.deepEqual(filterBrands('ning'), ['Li-Ning']);
  assert.deepEqual(filterBrands('not-a-brand'), []);
});

test('shopping groups expose every canonical filter once with sandals alongside footwear', () => {
  const groups = shoppingCategoryGroups();
  const categories = groups.flatMap(group => group.categories);
  assert.deepEqual(categories.map(item => item.value).sort(), navigationCategories.map(item => item.value).sort());
  assert.equal(new Set(categories.map(item => item.value)).size, categories.length);
  assert.ok(groups[0].categories.some(item => item.value === 'Sandal'));
  assert.ok(groups.every(group => group.description && group.icon && group.categories.length));
  for (const category of categories) {
    assert.equal(new URL(catalogLink({ category: category.value }), 'https://example.test').searchParams.get('category'), category.value);
  }
});

test('every nested category link preserves both selected filters', () => {
  for (const brand of brandNames) {
    for (const category of navigationCategories) {
      const url = new URL(catalogLink({ brand, category: category.value }), 'https://example.test');
      assert.equal(url.pathname, '/katalog');
      assert.equal(url.searchParams.get('brand'), brand);
      assert.equal(url.searchParams.get('category'), category.value);
      assert.equal([...url.searchParams.keys()].length, 2);
    }
  }
  assert.equal(catalogLink(), '/katalog');
  assert.throws(() => catalogLink({ brand: 'unknown' }), RangeError);
  assert.throws(() => catalogLink({ category: 'unknown' }), RangeError);
});
