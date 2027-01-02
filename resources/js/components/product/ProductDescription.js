export function swatchBackground(color) {
  const validHex = value => typeof value === 'string' && /^#[0-9a-f]{3}(?:[0-9a-f]{3})?$/i.test(value);
  const colors = [...new Set((Array.isArray(color.swatches) ? color.swatches : []).filter(validHex))];
  if (!colors.length && validHex(color.hex)) colors.push(color.hex);
  if (colors.length < 2) return colors[0] || 'transparent';
  const stops = colors.map((hex, index) => `${hex} ${+(index * 100 / colors.length).toFixed(3)}% ${+((index + 1) * 100 / colors.length).toFixed(3)}%`);
  return `linear-gradient(135deg, ${stops.join(', ')})`;
}

export function createProductDescription(product) {
  const content = document.createElement('div');
  content.className = 'product-description-copy';
  const blocks = product.descriptionBlocks?.length ? product.descriptionBlocks : [{
    type: 'paragraph', text: product.description || 'Informasi produk tersedia melalui layanan pelanggan Planet Shoes.',
  }];
  for (const block of blocks) {
    if (!block || typeof block !== 'object') continue;
    if (block.type === 'list' && Array.isArray(block.items)) {
      const list = document.createElement('ul');
      for (const text of block.items) {
        const item = document.createElement('li');
        item.textContent = String(text);
        list.append(item);
      }
      content.append(list);
    } else {
      const element = document.createElement(block.type === 'heading' ? 'h3' : 'p');
      element.textContent = String(block.text || '');
      content.append(element);
    }
  }
  return content;
}
