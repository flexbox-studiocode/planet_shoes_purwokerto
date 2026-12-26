import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { handlePreviewRequest } from '../../scripts/preview.mjs';

const root = fileURLToPath(new URL('../../', import.meta.url));

async function request(url, method = 'GET') {
  const result = { status: 200, headers: {}, body: '' };
  await handlePreviewRequest({ url, method }, {
    setHeader(name, value) { result.headers[name.toLowerCase()] = value; },
    writeHead(status, headers = {}) {
      result.status = status;
      for (const [name, value] of Object.entries(headers)) this.setHeader(name, value);
    },
    end(chunk) { result.body = chunk === undefined ? '' : chunk.toString(); },
  });
  return result;
}

test('storefront.js assigns --category-column and --category-row for both home and categories pages', async () => {
  const storefrontJs = await readFile(path.join(root, 'resources/js/storefront.js'), 'utf8');
  const elseIdx = storefrontJs.indexOf("for (const category of remaining.filter(item => extraCategoryArtwork[item.value]))");
  const replaceIdx = storefrontJs.indexOf('grid.replaceChildren(fragment);', elseIdx);
  const colIdx = storefrontJs.indexOf("link.style.setProperty('--category-column', column);", elseIdx);
  const rowIdx = storefrontJs.indexOf("link.style.setProperty('--category-row', row);", elseIdx);

  assert.ok(elseIdx !== -1, 'Expected categories else branch in storefront.js');
  assert.ok(colIdx > elseIdx && colIdx < replaceIdx, 'Expected --category-column assignment after home/else branch');
  assert.ok(rowIdx > elseIdx && rowIdx < replaceIdx, 'Expected --category-row assignment after home/else branch');
});

test('categories.css configures a two-row horizontal rail for [data-page="categories"] across breakpoints', async () => {
  const categoriesCss = await readFile(path.join(root, 'resources/css/categories.css'), 'utf8');

  assert.match(categoriesCss, /\[data-page="categories"\] \.category-rail>a\{grid-column:var\(--category-column\);grid-row:var\(--category-row\)\}/);
  assert.match(
    categoriesCss,
    /@media\(min-width:761px\)\{[\s\S]*?\[data-page="categories"\] \.category-carousel \.category-rail\{grid-template-columns:repeat\(5,calc\(\(100% - 84px\)\/5\)\);grid-auto-columns:calc\(\(100% - 84px\)\/5\);grid-template-rows:auto auto;overflow-x:auto;overflow-y:hidden\}/,
  );
  assert.match(
    categoriesCss,
    /@media\(max-width:760px\)\{[\s\S]*?\[data-page="categories"\] \.category-carousel \.category-rail\{grid-template-columns:repeat\(5,calc\(\(100% - 42px\)\/3\)\);grid-auto-columns:calc\(\(100% - 42px\)\/3\);grid-template-rows:auto auto;overflow-x:auto;overflow-y:hidden\}/,
  );
  assert.match(
    categoriesCss,
    /@media\(max-width:650px\)\{[\s\S]*?\[data-page="categories"\] \.category-carousel \.category-rail\{grid-template-columns:repeat\(5,44%\);grid-auto-columns:44%\}/,
  );
});

test('/kategori renders data-page="categories" with #category-grid and #category-scrollbar', async () => {
  const res = await request('/kategori');
  assert.equal(res.status, 200);
  assert.match(res.body, /data-page="categories"/);
  assert.match(res.body, /id="category-grid"/);
  assert.match(res.body, /id="category-scrollbar"/);
});
