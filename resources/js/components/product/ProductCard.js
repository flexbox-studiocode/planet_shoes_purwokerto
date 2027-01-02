import { createProductPlaceholder } from './ProductPlaceholder.js';
import { swatchBackground } from './ProductDescription.js';

const CART_ICON_SVG = '<svg class="button-icon" viewBox="0 0 15 14.5" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 2.5H14.5L13 9H4M13 11H4.5L2 0.5H0.5"/><circle cx="12" cy="13" r="1"/><circle cx="5.5" cy="13" r="1"/></svg>';

function defaultCreateImage(product) {
  if (!product?.imageUrl) return createProductPlaceholder('card');
  const img = document.createElement('img');
  const photo = product.storefrontImage;
  img.alt = photo?.alt || product.name;
  img.width = Number(photo?.width) || 640;
  img.height = Number(photo?.height) || 640;
  img.loading = 'lazy';
  img.decoding = 'async';
  img.src = photo?.src || product.imageUrl;
  if (photo?.srcset) {
    img.srcset = photo.srcset;
    img.sizes = '(max-width: 760px) 45vw, 248px';
  }
  img.addEventListener('error', () => {
    img.replaceWith(createProductPlaceholder('card'));
  }, { once: true });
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
    getProductUrl = item => item.storefrontUrl || '/produk/' + encodeURIComponent(item.slug || item.id),
    onQuickView = null,
    detailed = false,
    searchResult = false,
  } = options;

  const url = getProductUrl(product);
  const card = document.createElement('article');
  card.className = 'product-card' + (product.soldOut ? ' sold-out' : '');
  card.dataset.product = product.id;

  const media = document.createElement('div');
  media.className = 'product-media';

  const img = createImage(product);
  if (img) media.append(img);

  const mediaLink = document.createElement('a');
  mediaLink.className = 'product-image-link';
  mediaLink.href = url;
  mediaLink.setAttribute('aria-label', 'Lihat detail ' + product.name);
  media.append(mediaLink);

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

  if (!product.soldOut && product.quickView && typeof onQuickView === 'function') {
    const quickViewBtn = document.createElement('button');
    quickViewBtn.type = 'button';
    quickViewBtn.className = 'product-open';
    quickViewBtn.setAttribute('aria-label', 'Pratinjau cepat ' + product.name);
    quickViewBtn.textContent = '+';
    quickViewBtn.addEventListener('click', event => {
      event.preventDefault();
      event.stopPropagation();
      onQuickView(product, quickViewBtn);
    });
    media.append(quickViewBtn);
  }

  const body = document.createElement('div');
  body.className = 'product-body';

  const meta = document.createElement('div');
  meta.className = 'product-meta';
  const metaText = document.createElement('p');
  metaText.textContent = detailed || searchResult ? product.brand : [product.brand, product.category].filter(Boolean).join(' · ');
  meta.append(metaText);

  const cardSwatchBgs = [];
  if (Array.isArray(product.colorOptions) && product.colorOptions.length > 0) {
    for (const opt of product.colorOptions) {
      const bg = swatchBackground(opt);
      if (bg && bg !== 'transparent' && !cardSwatchBgs.includes(bg)) cardSwatchBgs.push(bg);
    }
  } else if (Array.isArray(product.swatches) && product.swatches.length > 0) {
    for (const color of product.swatches) {
      if (typeof color === 'string' && /^#[0-9a-f]{3,8}$/i.test(color.trim()) && !cardSwatchBgs.includes(color.trim())) {
        cardSwatchBgs.push(color.trim());
      }
    }
  }
  if (cardSwatchBgs.length > 0) {
    const swatches = document.createElement('div');
    swatches.className = 'swatches';
    swatches.setAttribute('aria-hidden', 'true');
    for (const bg of cardSwatchBgs.slice(0, 6)) {
      const dot = document.createElement('span');
      dot.style.setProperty('--swatch', bg);
      swatches.append(dot);
    }
    if (swatches.childElementCount > 0) meta.append(swatches);
  }

  const heading = document.createElement('h3');
  const titleLink = document.createElement('a');
  titleLink.href = url;
  titleLink.textContent = product.name;
  heading.append(titleLink);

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

  const priceRow = document.createElement('div');
  priceRow.className = 'product-price-row';
  priceRow.append(prices);
  const metrics = document.createElement('div');
  metrics.className = 'product-metrics';
  const sold = document.createElement('span');
  sold.className = 'product-sales';
  sold.textContent = 'Terjual ' + Math.max(0, product.soldUnits || 0).toLocaleString('id-ID');
  metrics.append(sold);
  if (product.rating != null) {
    const rating = document.createElement('span');
    rating.className = 'product-rating';
    rating.setAttribute('aria-label', 'Rating ' + product.rating.toFixed(1) + ' / 5');
    const star = document.createElement('img');
    star.className = 'is-loaded';
    star.src = '/assets/aff6a3b94c2387d9.png';
    star.alt = '';
    star.width = 9;
    star.height = 9;
    star.loading = 'lazy';
    rating.append(star, document.createTextNode(product.rating.toFixed(1)));
    metrics.append(rating);
  }
  priceRow.append(metrics);

  const actions = document.createElement('div');
  actions.className = 'product-actions';

  if (product.soldOut) {
    const disabledCart = document.createElement('button');
    disabledCart.type = 'button';
    disabledCart.className = 'button';
    disabledCart.disabled = true;
    disabledCart.innerHTML = '<span class="button-plus" aria-hidden="true">+</span> <span>Tambah Keranjang</span>';

    const disabledBuy = document.createElement('button');
    disabledBuy.type = 'button';
    disabledBuy.className = 'button dark';
    disabledBuy.disabled = true;
    disabledBuy.innerHTML = CART_ICON_SVG + '<span>Beli Sekarang</span>';

    actions.append(disabledCart, disabledBuy);
  } else {
    const cartLink = document.createElement('a');
    cartLink.className = 'button';
    cartLink.href = url;
    cartLink.innerHTML = '<span class="button-plus" aria-hidden="true">+</span> <span>Tambah Keranjang</span>';

    const buyLink = document.createElement('a');
    buyLink.className = 'button dark';
    buyLink.href = url + (url.includes('?') ? '&' : '?') + 'action=buy';
    buyLink.innerHTML = CART_ICON_SVG + '<span>Beli Sekarang</span>';

    actions.append(cartLink, buyLink);
  }

  body.append(meta, heading);
  if (detailed || searchResult) {
    const info = document.createElement('p');
    info.className = 'product-card-detail muted';
    info.textContent = [product.category, product.colorOptions?.map(option => option.name).join(' / ')].filter(Boolean).join(' · ');
    body.append(info);
    const sizes = document.createElement('p');
    sizes.className = 'product-card-detail muted';
    sizes.textContent = product.sizes.length ? 'Ukuran ' + product.sizes.join(' · ') : 'Ukuran belum tersedia';
    body.append(sizes);
  }
  body.append(priceRow);
  if (!searchResult) body.append(actions);
  card.append(media, body);
  return card;
}
