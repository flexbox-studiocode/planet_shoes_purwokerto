import { createProductImageGallery } from './ProductImageGallery.js';
import { createProductVariantSelector } from './ProductVariantSelector.js';
import { createProductQuantitySelector } from './ProductQuantitySelector.js';

function defaultFormatPrice(value) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

const SHIPPING_ICON = '<svg viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 4.5h10v9h-10z"/><path d="M12.5 7.5h3.2l2 2.5v3.5h-5.2z"/><circle cx="6" cy="14.5" r="1.5"/><circle cx="15" cy="14.5" r="1.5"/></svg>';
const HELP_ICON = '<svg viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10" cy="10" r="7.5"/><path d="M7.8 7.8a2.2 2.2 0 0 1 4.2.7c0 1.3-2 1.7-2 3"/><circle cx="10" cy="14.2" r=".6" fill="currentColor"/></svg>';

/**
 * Reusable Figma-aligned Product Detail Page component (data-source independent).
 */
export function renderProductDetail(container, product, options = {}) {
  if (!container) return;

  const {
    createImage = null,
    formatPrice = defaultFormatPrice,
    onZoom = null,
    onAddToCart = null,
    onBuyNow = null,
    focusBuyNow = false,
  } = options;

  const layout = document.createElement('div');
  layout.className = 'product-detail-layout';

  const gallery = createProductImageGallery(product, { createImage, onZoom });

  const info = document.createElement('section');
  info.className = 'detail-info';

  const eyebrow = document.createElement('p');
  eyebrow.className = 'eyebrow';
  eyebrow.textContent = [product.brand, product.category].filter(Boolean).join(' / ');

  const title = document.createElement('h1');
  title.textContent = product.name;

  const priceRow = document.createElement('p');
  priceRow.className = 'detail-price';
  const currentPrice = document.createElement('strong');
  currentPrice.textContent = formatPrice(product.price);
  priceRow.append(currentPrice);
  const oldPriceEl = document.createElement('del');
  priceRow.append(oldPriceEl);

  info.append(eyebrow, title, priceRow);

  const saving = document.createElement('p');
  saving.className = 'saving-note';
  info.append(saving);
  function displayPrice(variant) {
    const price = Number(variant?.price ?? product.price);
    const retail = Number(variant ? variant.compare_at_price : product.oldPrice);
    currentPrice.textContent = formatPrice(price);
    oldPriceEl.hidden = !(retail > price);
    oldPriceEl.textContent = retail > price ? formatPrice(retail) : '';
    saving.hidden = !(retail > price);
    saving.textContent = retail > price ? `Hemat ${formatPrice(retail - price)} dari harga retail.` : '';
  }

  const form = document.createElement('form');
  form.id = 'detail-form';

  let specColorDd = null;

  const quantitySelector = createProductQuantitySelector({
    initial: 1,
    max: 99,
    disabled: Boolean(product.soldOut),
  });

  const variantSelector = createProductVariantSelector(product, {
    onColorChange(color) {
      gallery.setCaption(color.name);
      if (specColorDd) specColorDd.textContent = color.name;
    },
    onSizeChange(size, stock, variant) {
      quantitySelector.setMax(stock > 0 ? stock : 99);
      displayPrice(variant);
      addToCartBtn.disabled = !size || product.soldOut;
      buyNowBtn.disabled = !size || product.soldOut;
    },
  });

  const initialSelection = variantSelector.getSelection();
  displayPrice(initialSelection.variant);
  if (initialSelection.stock > 0) {
    quantitySelector.setMax(initialSelection.stock);
  }
  if (initialSelection.color) {
    gallery.setCaption(initialSelection.color);
  }

  const buyRow = document.createElement('div');
  buyRow.className = 'detail-buy';

  const addToCartBtn = document.createElement('button');
  addToCartBtn.type = 'submit';
  addToCartBtn.className = 'button';
  addToCartBtn.dataset.action = 'add-to-cart';
  addToCartBtn.disabled = Boolean(product.soldOut) || !initialSelection.size;
  addToCartBtn.textContent = product.soldOut ? 'Stok Habis' : 'Tambah ke keranjang';

  buyRow.append(quantitySelector.element, addToCartBtn);

  const buyNowBtn = document.createElement('button');
  buyNowBtn.type = 'button';
  buyNowBtn.className = 'button detail-buy-now';
  buyNowBtn.dataset.action = 'buy-now';
  buyNowBtn.disabled = Boolean(product.soldOut) || !initialSelection.size;
  buyNowBtn.textContent = 'Beli sekarang';

  form.append(variantSelector.element, buyRow, buyNowBtn);

  info.append(form);

  const serviceBox = document.createElement('div');
  serviceBox.className = 'detail-service';

  const shippingLine = document.createElement('p');
  shippingLine.className = 'detail-service-row';
  shippingLine.innerHTML = SHIPPING_ICON + '<img class="section-six-service-icon is-loaded" src="/assets/5e57336b3870681c.svg" alt="" width="22" height="22"><span>Pengiriman dihitung saat checkout.</span>';

  const helpLine = document.createElement('p');
  helpLine.className = 'detail-service-row';
  helpLine.innerHTML = HELP_ICON + '<img class="section-six-service-icon is-loaded" src="/assets/676de284f18e522e.svg" alt="" width="22" height="22"><span>Perlu bantuan memilih ukuran?<br><a class="text-link" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Hubungi layanan pelanggan ↗</a></span>';

  serviceBox.append(shippingLine, helpLine);
  info.append(serviceBox);

  layout.append(gallery.element, info);

  const descriptionSection = document.createElement('section');
  descriptionSection.className = 'detail-description';

  const tablist = document.createElement('div');
  tablist.className = 'detail-tabs';
  tablist.setAttribute('role', 'tablist');
  tablist.setAttribute('aria-label', 'Informasi produk');

  const tabsMeta = [
    { id: 'tab-description', panelId: 'panel-description', label: 'Deskripsi' },
    { id: 'tab-details', panelId: 'panel-details', label: 'Detail produk' },
    { id: 'tab-shipping', panelId: 'panel-shipping', label: 'Pengiriman & retur' },
  ];

  const tabButtons = tabsMeta.map((tab, index) => {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.setAttribute('role', 'tab');
    btn.id = tab.id;
    btn.setAttribute('aria-controls', tab.panelId);
    btn.setAttribute('aria-selected', String(index === 0));
    btn.tabIndex = index === 0 ? 0 : -1;
    btn.textContent = tab.label;
    tablist.append(btn);
    return btn;
  });

  const panelDescription = document.createElement('div');
  panelDescription.id = 'panel-description';
  panelDescription.className = 'detail-tab-panel';
  panelDescription.setAttribute('role', 'tabpanel');
  panelDescription.setAttribute('aria-labelledby', 'tab-description');
  panelDescription.tabIndex = 0;

  const aboutCol = document.createElement('div');
  const aboutHeading = document.createElement('h2');
  aboutHeading.textContent = 'Tentang produk';
  const aboutBody = document.createElement('p');
  aboutBody.textContent = product.description || 'Informasi produk tersedia melalui layanan pelanggan Planet Shoes.';
  aboutCol.append(aboutHeading, aboutBody);

  const specList = document.createElement('dl');
  const specRows = [
    ['Brand', product.brand || '-'],
    ['Kategori', product.category || '-'],
  ];
  if (product.sku) specRows.push(['Kode produk', product.sku]);
  specRows.push(['Warna', initialSelection.color || '-']);

  for (const [term, desc] of specRows) {
    const row = document.createElement('div');
    const dt = document.createElement('dt');
    dt.textContent = term;
    const dd = document.createElement('dd');
    dd.textContent = desc;
    if (term === 'Warna') specColorDd = dd;
    row.append(dt, dd);
    specList.append(row);
  }
  panelDescription.append(aboutCol, specList);

  const panelDetails = document.createElement('div');
  panelDetails.id = 'panel-details';
  panelDetails.className = 'detail-tab-panel';
  panelDetails.setAttribute('role', 'tabpanel');
  panelDetails.setAttribute('aria-labelledby', 'tab-details');
  panelDetails.tabIndex = 0;
  panelDetails.hidden = true;
  const detailsText = document.createElement('p');
  detailsText.textContent = product.details
    || `Pilihan ukuran: ${product.sizes.join(', ')}. Hubungi layanan pelanggan Planet Shoes untuk detail bahan dan kecocokan ukuran.`;
  panelDetails.append(detailsText);

  const panelShipping = document.createElement('div');
  panelShipping.id = 'panel-shipping';
  panelShipping.className = 'detail-tab-panel';
  panelShipping.setAttribute('role', 'tabpanel');
  panelShipping.setAttribute('aria-labelledby', 'tab-shipping');
  panelShipping.tabIndex = 0;
  panelShipping.hidden = true;
  const shippingText = document.createElement('p');
  shippingText.textContent = product.shippingNote
    || 'Ongkos kirim dihitung berdasarkan alamat dan layanan pengiriman pada halaman checkout. Kebijakan retur mengikuti ketentuan resmi Planet Shoes.';
  panelShipping.append(shippingText);

  descriptionSection.append(tablist, panelDescription, panelDetails, panelShipping);
  container.replaceChildren(layout, descriptionSection);

  const panelsById = {
    'panel-description': panelDescription,
    'panel-details': panelDetails,
    'panel-shipping': panelShipping,
  };

  function selectTab(targetBtn) {
    for (const btn of tabButtons) {
      const selected = btn === targetBtn;
      btn.setAttribute('aria-selected', String(selected));
      btn.tabIndex = selected ? 0 : -1;
      const panel = panelsById[btn.getAttribute('aria-controls')];
      if (panel) panel.hidden = !selected;
    }
  }

  for (const btn of tabButtons) {
    btn.addEventListener('click', () => selectTab(btn));
    btn.addEventListener('keydown', event => {
      let nextIndex = -1;
      if (event.key === 'ArrowRight') nextIndex = (tabButtons.indexOf(btn) + 1) % tabButtons.length;
      else if (event.key === 'ArrowLeft') nextIndex = (tabButtons.indexOf(btn) + tabButtons.length - 1) % tabButtons.length;
      else if (event.key === 'Home') nextIndex = 0;
      else if (event.key === 'End') nextIndex = tabButtons.length - 1;
      if (nextIndex < 0) return;
      event.preventDefault();
      selectTab(tabButtons[nextIndex]);
      tabButtons[nextIndex].focus();
    });
  }

  function readValidatedSelection() {
    if (product.soldOut) return null;
    if (!form.reportValidity()) return null;
    const { size, color, colorHex, stock, variant } = variantSelector.getSelection();
    if (!size || !product.sizes.includes(size)) return null;
    const quantity = quantitySelector.getValue();
    if (!Number.isSafeInteger(quantity) || quantity < 1 || (stock > 0 && quantity > stock)) return null;
    return { product, size, color, colorHex, quantity, variant };
  }

  form.addEventListener('submit', event => {
    event.preventDefault();
    const selection = readValidatedSelection();
    if (!selection) return;
    onAddToCart?.(selection);
  });

  buyNowBtn.addEventListener('click', () => {
    const selection = readValidatedSelection();
    if (!selection) return;
    onBuyNow?.(selection);
  });

  if (focusBuyNow && !product.soldOut) {
    buyNowBtn.classList.add('is-highlighted');
  }
}
