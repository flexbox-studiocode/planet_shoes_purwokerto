function defaultFormatPrice(value) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

/**
 * Reusable Cart Item Row component aligned with Figma 05/06 Keranjang.
 * Always shows the qty stepper; shows a selection checkbox when `selectable`.
 */
export function createCartItemRow(line, options = {}) {
  const {
    createImage = null,
    formatPrice = defaultFormatPrice,
    productUrl = '/katalog',
    maxQuantity = 99,
    onQuantityChange = null,
    onRemove = null,
    selectable = true,
    selected = false,
  } = options;

  const row = document.createElement('article');
  row.className = 'cart-item';
  const lineKey = line.key || `${line.id}:${line.size}`;
  row.dataset.cartKey = lineKey;

  const parts = [];
  if (selectable) {
    const selectLabel = document.createElement('label');
    selectLabel.className = 'cart-item-select';
    const selectInput = document.createElement('input');
    selectInput.type = 'checkbox';
    selectInput.dataset.id = lineKey;
    selectInput.checked = selected;
    selectInput.setAttribute('aria-label', 'Pilih ' + line.name);
    selectInput.addEventListener('change', () => {
      row.dispatchEvent(new CustomEvent('cart-select-change', {
        bubbles: true,
        detail: { id: lineKey, checked: selectInput.checked },
      }));
    });
    selectLabel.append(selectInput);
    parts.push(selectLabel);
  }

  const imageLink = document.createElement('a');
  imageLink.className = 'cart-item-image';
  imageLink.href = productUrl;
  imageLink.setAttribute('aria-label', line.name);
  const img = typeof createImage === 'function' ? createImage(line, 'thumbnail') : null;
  if (img) imageLink.append(img);
  parts.push(imageLink);

  const info = document.createElement('div');
  info.className = 'cart-item-info';

  const heading = document.createElement('h2');
  const titleLink = document.createElement('a');
  titleLink.href = productUrl;
  titleLink.textContent = line.name;
  heading.append(titleLink);

  const sizeLabel = /^\d+(?:[.,]\d+)?$/.test(line.size) ? `EU ${line.size}` : line.size;
  const variantLine = document.createElement('p');
  variantLine.className = 'muted';
  variantLine.textContent = [line.color || line.brand, sizeLabel].filter(Boolean).join(' · ');

  const qtyWrap = document.createElement('div');
  qtyWrap.className = 'quantity';

  const decBtn = document.createElement('button');
  decBtn.type = 'button';
  decBtn.dataset.change = '-1';
  decBtn.setAttribute('aria-label', 'Kurangi ' + line.name);
  decBtn.textContent = '−';
  decBtn.disabled = maxQuantity === 0;
  decBtn.addEventListener('click', () => onQuantityChange?.(-1, decBtn));

  const qtyVal = document.createElement('span');
  qtyVal.textContent = String(line.quantity);

  const incBtn = document.createElement('button');
  incBtn.type = 'button';
  incBtn.dataset.change = '1';
  incBtn.setAttribute('aria-label', 'Tambah ' + line.name);
  incBtn.textContent = '+';
  incBtn.disabled = line.quantity >= maxQuantity;
  incBtn.addEventListener('click', () => onQuantityChange?.(1, incBtn));

  qtyWrap.append(decBtn, qtyVal, incBtn);
  info.append(heading, variantLine, qtyWrap);
  if (line.quantity > maxQuantity) {
    const stock = document.createElement('p');
    stock.className = 'section-one-stock-warning';
    stock.textContent = maxQuantity === 0 ? 'Ukuran habis atau tidak tersedia' : 'Stok berubah · tersedia ' + maxQuantity;
    const choose = document.createElement('a');
    choose.href = productUrl;
    choose.className = 'button section-one-change-size';
    choose.textContent = 'Pilih ukuran lain';
    info.append(stock, choose);
  }
  parts.push(info);

  const priceCol = document.createElement('div');
  priceCol.className = 'cart-item-price';

  const priceTop = document.createElement('div');
  priceTop.className = 'cart-item-price-row';
  const totalStrong = document.createElement('strong');
  totalStrong.textContent = formatPrice(line.price * line.quantity);
  priceTop.append(totalStrong);

  if (line.oldPrice > line.price) {
    const oldDel = document.createElement('del');
    oldDel.textContent = formatPrice(line.oldPrice * line.quantity);
    priceTop.append(oldDel);
  }

  const removeBtn = document.createElement('button');
  removeBtn.type = 'button';
  removeBtn.className = 'text-button';
  removeBtn.dataset.remove = '';
  removeBtn.textContent = 'Hapus';
  removeBtn.addEventListener('click', () => onRemove?.(removeBtn));

  priceCol.append(priceTop, removeBtn);
  parts.push(priceCol);

  row.append(...parts);
  return row;
}
