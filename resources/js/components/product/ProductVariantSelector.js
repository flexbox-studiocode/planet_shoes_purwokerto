import { swatchBackground } from './ProductDescription.js';

/**
 * Reusable Product Variant Selector (color swatches, size grid, stock line, size guide trigger).
 */
export function createProductVariantSelector(product, options = {}) {
  const {
    onColorChange = null,
    onSizeChange = null,
  } = options;

  const container = document.createElement('div');
  container.className = 'detail-variants';

  const colors = Array.isArray(product.colorOptions) ? product.colorOptions : [];
  const colorName = variant => String(variant.color_name || variant.color || '').trim().toLowerCase();
  const inStock = variant => Number(variant.inventory?.quantity_on_hand ?? variant.stock ?? variant.quantity ?? 1) > 0;
  let selectedColor = colors.find(color => product.variants?.some(variant =>
    colorName(variant) === color.name.toLowerCase() && inStock(variant))) || colors[0] || null;

  let colorLabelEl = null;
  if (colors.length > 0) {
    const colorBlock = document.createElement('div');
    colorBlock.className = 'detail-color-block';

    colorLabelEl = document.createElement('p');
    colorLabelEl.className = 'detail-color-label';
    colorLabelEl.textContent = 'Warna · ' + selectedColor.name;
    colorBlock.append(colorLabelEl);

    if (colors.length > 1) {
      const colorList = document.createElement('div');
      colorList.className = 'detail-colors';
      colorList.setAttribute('role', 'group');
      colorList.setAttribute('aria-label', 'Pilih warna');

      for (const color of colors) {
        const swatchBtn = document.createElement('button');
        swatchBtn.type = 'button';
        swatchBtn.className = 'detail-color-swatch';
        swatchBtn.dataset.colorName = color.name;
        swatchBtn.setAttribute('aria-label', 'Warna ' + color.name);
        swatchBtn.setAttribute('aria-pressed', String(color === selectedColor));
        swatchBtn.title = color.name;
        const bg = swatchBackground(color);
        if (bg !== 'transparent') {
          const dot = document.createElement('span');
          dot.setAttribute('aria-hidden', 'true');
          dot.style.setProperty('--swatch', bg);
          swatchBtn.append(dot);
        }
        swatchBtn.append(color.name);
        swatchBtn.addEventListener('click', () => {
          selectedColor = color;
          colorLabelEl.textContent = 'Warna · ' + color.name;
          for (const btn of colorList.querySelectorAll('.detail-color-swatch')) {
            btn.setAttribute('aria-pressed', String(btn === swatchBtn));
          }
          onColorChange?.(color);
          refreshSizes();
        });
        colorList.append(swatchBtn);
      }
      colorBlock.append(colorList);
    }

    container.append(colorBlock);
  }

  const sizeFieldset = document.createElement('fieldset');
  sizeFieldset.className = 'size-options';

  const sizeHead = document.createElement('div');
  sizeHead.className = 'size-head';

  const legend = document.createElement('legend');
  const euSizes = product.sizes.length > 0 && product.sizes.every(size => /^\d+(?:[.,]\d+)?$/.test(size));
  legend.textContent = euSizes ? 'Pilih ukuran (EU)' : 'Pilih ukuran';

  const helpBtn = document.createElement('button');
  helpBtn.type = 'button';
  helpBtn.className = 'text-button size-help';
  helpBtn.setAttribute('data-size-guide', '');
  helpBtn.textContent = 'Panduan ukuran';

  sizeHead.append(legend);
  if (euSizes) sizeHead.append(helpBtn);

  const sizeButtons = document.createElement('div');
  sizeButtons.className = 'size-buttons';

  const sizeStock = product.sizeStock;
  const getVariant = size => (product.variants || []).find(variant =>
    String(variant.size) === String(size) &&
    (!selectedColor || colorName(variant) === selectedColor.name.toLowerCase()) && inStock(variant)
  );
  const isSizeAvailable = size => {
    if (product.soldOut) return false;
    if (product.variants?.length) return Boolean(getVariant(size));
    if (!sizeStock || typeof sizeStock !== 'object') return true;
    const count = sizeStock[size];
    return count === undefined ? true : Number(count) > 0;
  };

  let defaultSelectedSize = null;
  if (!product.soldOut) {
    defaultSelectedSize = product.sizes.find(isSizeAvailable) || null;
  }

  for (const size of product.sizes) {
    const label = document.createElement('label');
    const available = isSizeAvailable(size);
    if (!available) label.classList.add('is-unavailable');

    const input = document.createElement('input');
    input.type = 'radio';
    input.name = 'size';
    input.value = size;
    input.required = true;
    input.disabled = !available;
    if (available && size === defaultSelectedSize) input.checked = true;

    const span = document.createElement('span');
    span.textContent = size;

    label.append(input, span);
    sizeButtons.append(label);
  }

  sizeFieldset.append(sizeHead, sizeButtons);

  const stockNote = document.createElement('p');
  stockNote.className = 'muted detail-caption';
  stockNote.setAttribute('role', 'status');
  stockNote.setAttribute('aria-live', 'polite');

  function getSelectedSize() {
    const checked = sizeButtons.querySelector('input[name="size"]:checked:not(:disabled)');
    return checked ? checked.value : '';
  }

  function getStockForSize(size) {
    if (product.soldOut) return 0;
    if (!size) return 0;
    const variant = getVariant(size);
    if (product.variants?.length) return Number(variant?.inventory?.quantity_on_hand ?? variant?.stock ?? variant?.quantity ?? 0);
    if (sizeStock && typeof sizeStock === 'object' && Object.hasOwn(sizeStock, size)) {
      return Math.max(0, Math.floor(Number(sizeStock[size]) || 0));
    }
    return 99;
  }

  function refreshSizes() {
    const previous = getSelectedSize();
    for (const input of sizeButtons.querySelectorAll('input[name="size"]')) {
      input.disabled = !isSizeAvailable(input.value);
      input.closest('label').classList.toggle('is-unavailable', input.disabled);
      input.checked = !input.disabled && input.value === previous;
    }
    if (!getSelectedSize()) {
      const first = sizeButtons.querySelector('input:not(:disabled)');
      if (first) first.checked = true;
    }
    syncStockNote();
    onSizeChange?.(getSelectedSize(), getStockForSize(getSelectedSize()), getVariant(getSelectedSize()));
  }

  function syncStockNote() {
    if (product.soldOut) {
      stockNote.textContent = 'Stok habis untuk produk ini.';
      return;
    }
    const currentSize = getSelectedSize();
    if (!currentSize) {
      stockNote.textContent = selectedColor ? 'Warna ini habis. Pilih warna lain.' : 'Pilih ukuran untuk melihat ketersediaan stok.';
      return;
    }
    const sizeLabel = euSizes ? `EU ${currentSize}` : currentSize;
    if (sizeStock && Object.hasOwn(sizeStock, currentSize)) {
      const count = getStockForSize(currentSize);
      stockNote.textContent = count > 0
        ? `Ukuran dipilih: ${sizeLabel} · Stok tersedia: ${count} pasang.`
        : `Ukuran ${sizeLabel} sedang habis.`;
      return;
    }
    stockNote.textContent = `Ukuran dipilih: ${sizeLabel}.`;
  }

  sizeButtons.addEventListener('change', () => {
    syncStockNote();
    const size = getSelectedSize();
    onSizeChange?.(size, getStockForSize(size), getVariant(size));
  });

  syncStockNote();
  container.append(sizeFieldset, stockNote);

  return {
    element: container,
    selectColor(name) {
      if (!name || selectedColor?.name === name) return;
      const button = [...container.querySelectorAll('[data-color-name]')].find(el => el.dataset.colorName === name);
      button?.click();
    },
    getSelection() {
      const size = getSelectedSize();
      return {
        size,
        color: selectedColor?.name || '',
        colorHex: selectedColor?.hex || '',
        stock: getStockForSize(size),
        variant: getVariant(size),
      };
    },
    getMaxQuantity() {
      const size = getSelectedSize();
      return Math.max(1, getStockForSize(size));
    },
  };
}
