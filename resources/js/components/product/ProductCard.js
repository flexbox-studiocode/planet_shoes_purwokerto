const CART_ICON_SVG = '<svg class="button-icon" viewBox="0 0 15 14.5" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 2.5H14.5L13 9H4M13 11H4.5L2 0.5H0.5"/><circle cx="12" cy="13" r="1"/><circle cx="5.5" cy="13" r="1"/></svg>';

function defaultCreateImage(product) {
  const img = document.createElement('img');
  img.alt = product.name;
  img.loading = 'lazy';
  img.decoding = 'async';
  if (product.imageUrl) img.src = product.imageUrl;
  if (img.complete && img.naturalWidth) img.classList.add('is-loaded');
  else img.addEventListener('load', () => { if (img.naturalWidth) img.classList.add('is-loaded'); }, { once: true });
  return img;
}

function defaultFormatPrice(value) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

export function createProductCard(product, options = {}) {
  const {
    createImage = defaultCreateImage,
    formatPrice = defaultFormatPrice,
    getProductUrl = item => '/produk/' + encodeURIComponent(item.slug || item.id),
    onPreviewOpen = null,
    onPreviewAction = null,
  } = options;

  const isPreview = Boolean(product.isPreview);
  const card = document.createElement('article');
  card.className = 'product-card' + (product.soldOut ? ' sold-out' : '') + (isPreview ? ' is-preview-card' : '');
  card.dataset.product = product.id;

  const media = document.createElement('div');
  media.className = 'product-media';

  const img = createImage(product);
  if (img) media.append(img);

  if (isPreview) {
    const mediaTrigger = document.createElement('button');
    mediaTrigger.type = 'button';
    mediaTrigger.className = 'product-image-link product-image-trigger';
    mediaTrigger.setAttribute('aria-label', 'Pratinjau ' + product.name);
    mediaTrigger.addEventListener('click', () => onPreviewOpen?.(product, mediaTrigger));
    media.append(mediaTrigger);
  } else {
    const mediaLink = document.createElement('a');
    mediaLink.className = 'product-image-link';
    mediaLink.href = getProductUrl(product);
    mediaLink.setAttribute('aria-label', 'Lihat ' + product.name);
    media.append(mediaLink);
  }

  if (product.soldOut) {
    const stock = document.createElement('span');
    stock.className = 'stock';
    stock.innerHTML = 'STOK<br>HABIS';
    media.append(stock);
  } else if (product.discount) {
    const discount = document.createElement('span');
    discount.className = 'discount' + (product.badgeVariant === 'tag' ? ' discount-tag' : '');
    discount.textContent = product.discount;
    media.append(discount);
  }

  if (!product.soldOut && product.quickView) {
    const quickViewBtn = document.createElement('button');
    quickViewBtn.type = 'button';
    quickViewBtn.className = 'product-open';
    quickViewBtn.setAttribute('aria-label', 'Pratinjau cepat ' + product.name);
    quickViewBtn.textContent = '+';
    quickViewBtn.addEventListener('click', event => {
      event.stopPropagation();
      onPreviewOpen?.(product, quickViewBtn);
    });
    media.append(quickViewBtn);
  }

  const body = document.createElement('div');
  body.className = 'product-body';

  const meta = document.createElement('div');
  meta.className = 'product-meta';
  const metaText = document.createElement('p');
  metaText.textContent = [product.brand, product.category].filter(Boolean).join(' · ');
  meta.append(metaText);

  if (Array.isArray(product.swatches) && product.swatches.length > 0) {
    const swatches = document.createElement('div');
    swatches.className = 'swatches';
    swatches.setAttribute('aria-hidden', 'true');
    for (const color of product.swatches) {
      if (typeof color !== 'string' || !/^#[0-9a-f]{3,8}$/i.test(color.trim())) continue;
      const dot = document.createElement('span');
      dot.style.setProperty('--swatch', color);
      swatches.append(dot);
    }
    if (swatches.childElementCount > 0) meta.append(swatches);
  }

  const heading = document.createElement('h3');
  if (isPreview) {
    const titleTrigger = document.createElement('button');
    titleTrigger.type = 'button';
    titleTrigger.className = 'product-title-trigger';
    titleTrigger.textContent = product.name;
    titleTrigger.addEventListener('click', () => onPreviewOpen?.(product, titleTrigger));
    heading.append(titleTrigger);
  } else {
    const titleLink = document.createElement('a');
    titleLink.href = getProductUrl(product);
    titleLink.textContent = product.name;
    heading.append(titleLink);
  }

  const prices = document.createElement('p');
  prices.className = 'prices';
  if (product.oldPrice > product.price) {
    const del = document.createElement('del');
    del.textContent = formatPrice(product.oldPrice);
    prices.append(del);
  }
  const strong = document.createElement('strong');
  strong.textContent = formatPrice(product.price);
  prices.append(strong);

  const actions = document.createElement('div');
  actions.className = 'product-actions';

  if (isPreview) {
    const cartBtn = document.createElement('button');
    cartBtn.type = 'button';
    cartBtn.className = 'button';
    cartBtn.dataset.previewAction = 'cart';
    cartBtn.disabled = Boolean(product.soldOut);
    cartBtn.innerHTML = '<span class="button-plus" aria-hidden="true">+</span> <span>Tambah Keranjang</span>';
    cartBtn.addEventListener('click', () => onPreviewAction?.(product, 'cart', cartBtn));

    const buyBtn = document.createElement('button');
    buyBtn.type = 'button';
    buyBtn.className = 'button dark';
    buyBtn.dataset.previewAction = 'buy';
    buyBtn.disabled = Boolean(product.soldOut);
    buyBtn.innerHTML = CART_ICON_SVG + '<span>Beli Sekarang</span>';
    buyBtn.addEventListener('click', () => onPreviewAction?.(product, 'buy', buyBtn));

    actions.append(cartBtn, buyBtn);
  } else {
    const url = getProductUrl(product);
    const cartLink = document.createElement('a');
    cartLink.className = 'button';
    cartLink.href = url;
    if (product.soldOut) {
      cartLink.textContent = 'Lihat Produk';
    } else {
      cartLink.innerHTML = '<span class="button-plus" aria-hidden="true">+</span> <span>Tambah Keranjang</span>';
    }

    const buyLink = document.createElement('a');
    buyLink.className = 'button dark';
    buyLink.href = url + '?action=buy';
    if (product.soldOut) {
      buyLink.textContent = 'Detail';
    } else {
      buyLink.innerHTML = CART_ICON_SVG + '<span>Beli Sekarang</span>';
    }

    actions.append(cartLink, buyLink);
  }

  body.append(meta, heading, prices, actions);
  card.append(media, body);
  return card;
}
