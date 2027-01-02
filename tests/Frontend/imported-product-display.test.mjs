import test from 'node:test';
import assert from 'node:assert/strict';
import { normalizeProduct } from '../../resources/js/catalog.js';
import { swatchBackground, createProductDescription } from '../../resources/js/components/product/ProductDescription.js';

test('imported multicolor variants keep both colors and never guess black for unknown names', () => {
  const product = normalizeProduct({id: 31, variants: [
    {color: 'BIRU TUA/TOSCA', color_hex: '#172753', color_swatches: ['#172753', '#2fb8ac']},
    {color: 'PUTIH /ABU', color_hex: '#ffffff', color_swatches: ['#ffffff', '#9c9c9c']},
    {color: 'Nama khusus', color_hex: null},
  ]});
  assert.equal(swatchBackground(product.colorOptions[0]), 'linear-gradient(135deg, #172753 0% 50%, #2fb8ac 50% 100%)');
  assert.equal(swatchBackground(product.colorOptions[1]), 'linear-gradient(135deg, #ffffff 0% 50%, #9c9c9c 50% 100%)');
  assert.equal(swatchBackground(product.colorOptions[2]), 'transparent');
  assert.equal(swatchBackground({hex: 'url(https://example.test)', swatches: ['red;display:none']}), 'transparent');
  assert.equal(swatchBackground({hex: '#abc'}), '#abc');
});

test('description retains sections and bullets as text without interpreting imported HTML', () => {
  const previous = globalThis.document;
  globalThis.document = {createElement: tag => ({tag, children: [], append(...items){this.children.push(...items);}})};
  try {
    const product = normalizeProduct({id: 31, description: 'Fallback', description_blocks: [
      {type: 'paragraph', text: 'Sepatu anak.'},
      {type: 'heading', text: 'Spesifikasi'},
      {type: 'list', items: ['Ukuran: 33–37', '<img src=x onerror=alert(1)>']},
    ]});
    const content = createProductDescription(product);
    assert.deepEqual(content.children.map(x => x.tag), ['p', 'h3', 'ul']);
    assert.equal(content.children[2].children[1].textContent, '<img src=x onerror=alert(1)>');
    assert.equal(content.children[2].children[1].innerHTML, undefined);
  } finally { globalThis.document = previous; }
});
