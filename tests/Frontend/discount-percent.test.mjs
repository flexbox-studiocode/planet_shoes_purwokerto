import assert from 'node:assert/strict';
import test from 'node:test';
import { createCartSummary } from '../../resources/js/components/cart/CartSummary.js';
import { createOrderSummary } from '../../resources/js/components/checkout/OrderSummary.js';

function withFakeDocument(run) {
  const previous = globalThis.document;
  const makeNode = (tag) => {
    const node = {
      tagName: tag.toUpperCase(),
      className: '',
      textContent: '',
      children: [],
      attributes: {},
      classList: { toggle() {}, add() {}, remove() {} },
      setAttribute(name, value) { this.attributes[name] = value; },
      removeAttribute(name) { delete this.attributes[name]; },
      addEventListener() {},
      append(...nodes) { this.children.push(...nodes.filter(Boolean)); },
    };
    return node;
  };
  globalThis.document = { createElement: makeNode };
  try {
    return run();
  } finally {
    globalThis.document = previous;
  }
}

function findDiscountLabel(aside) {
  const dl = aside.children.find(child => child.tagName === 'DL');
  const row = dl?.children.find(child => child.className === 'cart-discount');
  return row?.children.find(child => child.tagName === 'DT')?.textContent;
}

test('cart and order summaries display floored product discount percentage', () => {
  withFakeDocument(() => {
    assert.equal(
      findDiscountLabel(createCartSummary({ quantity: 1, retail: 400000, discount: 150000, subtotal: 250000 })),
      'Diskon produk (37%)',
    );
    assert.equal(
      findDiscountLabel(createOrderSummary({ totals: { quantity: 1, retail: 400000, discount: 280000, subtotal: 120000 } })),
      'Diskon produk (70%)',
    );
    assert.equal(
      findDiscountLabel(createCartSummary({ quantity: 1, retail: 400000, discount: 0, subtotal: 400000 })),
      'Diskon produk',
    );
    assert.equal(
      findDiscountLabel(createOrderSummary({ totals: { quantity: 1, retail: 500000, discount: 1000, subtotal: 499000 } })),
      'Diskon produk',
    );
    assert.equal(
      findDiscountLabel(createCartSummary({ quantity: 1, retail: 400000, discount: 150000, subtotal: 250000, discountPercent: 38 })),
      'Diskon produk (38%)',
    );
  });
});
