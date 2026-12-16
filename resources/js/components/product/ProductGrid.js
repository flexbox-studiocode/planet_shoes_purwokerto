import { createProductCard } from './ProductCard.js';

export function renderProductGrid(container, items, cardOptions = {}) {
  if (!container) return 0;
  const list = Array.isArray(items) ? items : [];
  const fragment = document.createDocumentFragment();
  for (const item of list) {
    fragment.append(createProductCard(item, cardOptions));
  }
  container.replaceChildren(fragment);
  return list.length;
}
