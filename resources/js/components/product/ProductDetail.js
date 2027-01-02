import { createProductImageGallery } from './ProductImageGallery.js';
import { createProductVariantSelector } from './ProductVariantSelector.js';
import { createProductQuantitySelector } from './ProductQuantitySelector.js';
import { createProductDescription } from './ProductDescription.js';

function defaultFormatPrice(value) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

const SHIPPING_ICON = '<svg viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 4.5h10v9h-10z"/><path d="M12.5 7.5h3.2l2 2.5v3.5h-5.2z"/><circle cx="6" cy="14.5" r="1.5"/><circle cx="15" cy="14.5" r="1.5"/></svg>';
const HELP_ICON = '<svg viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10" cy="10" r="7.5"/><path d="M7.8 7.8a2.2 2.2 0 0 1 4.2.7c0 1.3-2 1.7-2 3"/><circle cx="10" cy="14.2" r=".6" fill="currentColor"/></svg>';
const AVATAR_ICON = '<svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true"><circle cx="12" cy="8.5" r="4"/><path d="M4.5 19.5c0-3.5 3.4-6 7.5-6s7.5 2.5 7.5 6"/></svg>';
const DOTS_ICON = '<svg viewBox="0 0 16 16" width="16" height="16" fill="currentColor" aria-hidden="true"><circle cx="8" cy="3" r="1.4"/><circle cx="8" cy="8" r="1.4"/><circle cx="8" cy="13" r="1.4"/></svg>';
const STAR_PATH = 'M10 1.8l2.5 5.1 5.6.8-4.05 3.95.95 5.6L10 14.6l-5 2.65.95-5.6L1.9 7.7l5.6-.8L10 1.8z';

function createStarsElement(rating, size = 13) {
  const wrap = document.createElement('div');
  wrap.className = 'review-stars';
  const safeRating = Math.max(0, Math.min(5, Math.round(Number(rating) || 0)));
  wrap.setAttribute('aria-label', `Rating ${safeRating} dari 5`);
  for (let i = 1; i <= 5; i += 1) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 20 20');
    svg.setAttribute('width', String(size));
    svg.setAttribute('height', String(size));
    svg.setAttribute('aria-hidden', 'true');
    if (i <= safeRating) svg.classList.add('is-filled');
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute('d', STAR_PATH);
    svg.append(path);
    wrap.append(svg);
  }
  return wrap;
}

function createReviewCard(review, { compact = false } = {}) {
  const card = document.createElement('article');
  card.className = compact ? 'review-card' : 'review-card is-full';

  const head = document.createElement('div');
  head.className = 'review-card-head';

  const avatar = document.createElement('span');
  avatar.className = 'review-avatar';
  avatar.setAttribute('aria-hidden', 'true');
  avatar.innerHTML = AVATAR_ICON;

  const authorBox = document.createElement('div');
  authorBox.className = 'review-card-author';
  const authorName = document.createElement('strong');
  authorName.textContent = review.author_name || 'Pelanggan';
  const timeMeta = document.createElement('span');
  timeMeta.textContent = [
    review.created_label || '',
    !compact && review.verified_purchase ? 'Pembelian terverifikasi' : '',
  ].filter(Boolean).join(' · ');
  authorBox.append(authorName, timeMeta);

  head.append(avatar, authorBox);

  if (compact) {
    const dots = document.createElement('span');
    dots.className = 'review-card-dots';
    dots.setAttribute('aria-hidden', 'true');
    dots.innerHTML = DOTS_ICON;
    head.append(dots);
  }

  const stars = createStarsElement(review.rating, compact ? 13 : 15);
  const body = document.createElement('p');
  body.className = 'review-card-comment';
  body.textContent = review.comment || '';

  card.append(head, stars, body);
  return card;
}

function normalizeReviewsData(raw) {
  if (!raw || typeof raw !== 'object') {
    return {
      items: [],
      summary: { average: null, count: 0, breakdown: { 5: 0, 4: 0, 3: 0, 2: 0, 1: 0 } },
      viewer: {
        authenticated: false,
        verified: false,
        can_review: false,
        eligible_orders: [],
        existing_reviews: [],
        reason: 'guest',
      },
    };
  }
  const items = Array.isArray(raw.items) ? raw.items : [];
  const breakdown = raw.summary?.breakdown || { 5: 0, 4: 0, 3: 0, 2: 0, 1: 0 };
  return {
    items,
    summary: {
      average: raw.summary?.average != null ? Number(raw.summary.average) : null,
      count: Number(raw.summary?.count ?? items.length),
      breakdown,
    },
    viewer: raw.viewer || {
      authenticated: false,
      verified: false,
      can_review: false,
      eligible_orders: [],
      existing_reviews: [],
      reason: 'guest',
    },
  };
}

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
    onSubmitReview = null,
    reviewsData = null,
    initialTab = null,
    focusBuyNow = false,
  } = options;

  let currentReviews = normalizeReviewsData(reviewsData);

  const layout = document.createElement('div');
  layout.className = 'product-detail-layout';

  let refreshSummary;
  const gallery = createProductImageGallery(product, {
    createImage, onZoom,
    onPhotoColor: name => variantSelector.selectColor(name),
    onPhotoChange: () => refreshSummary?.(),
  });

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
      gallery.showColor(color.name);
      if (specColorDd) specColorDd.textContent = color.name;
    },
    onSizeChange(size, stock, variant) {
      quantitySelector.setMax(stock > 0 ? stock : 99);
      displayPrice(variant);
      addToCartBtn.disabled = !size || product.soldOut;
      quantitySelector.setDisabled(!size || product.soldOut);
      updateBuySummary();
    },
  });

  const initialSelection = variantSelector.getSelection();
  displayPrice(initialSelection.variant);
  if (initialSelection.stock > 0) {
    quantitySelector.setMax(initialSelection.stock);
  }
  if (initialSelection.color) {
    gallery.showColor(initialSelection.color);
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
  buyNowBtn.disabled = Boolean(product.soldOut) || !product.sizes.length;
  buyNowBtn.setAttribute('aria-haspopup', 'dialog');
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
  helpLine.innerHTML = HELP_ICON + '<img class="section-six-service-icon is-loaded" src="/assets/676de284f18e522e.svg" alt="" width="22" height="22"><span>Perlu bantuan memilih ukuran?<br><a class="text-link" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Hubungi layanan pelanggan <svg class="inline-arrow-icon" viewBox="0 0 16 16" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 11.5 11.5 4.5M6 4.5h5.5V10"/></svg></a></span>';

  serviceBox.append(shippingLine, helpLine);
  info.append(serviceBox);

  layout.append(gallery.element, info);

  const reviewStrip = document.createElement('section');
  reviewStrip.className = 'detail-review-strip';
  reviewStrip.setAttribute('aria-label', 'Ringkasan ulasan pelanggan');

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
    { id: 'tab-reviews', panelId: 'panel-reviews', label: 'Ulasan' },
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

  const reviewsTabBtn = tabButtons[3];

  const panelDescription = document.createElement('div');
  panelDescription.id = 'panel-description';
  panelDescription.className = 'detail-tab-panel';
  panelDescription.setAttribute('role', 'tabpanel');
  panelDescription.setAttribute('aria-labelledby', 'tab-description');
  panelDescription.tabIndex = 0;

  const aboutCol = document.createElement('div');
  const aboutHeading = document.createElement('h2');
  aboutHeading.textContent = 'Tentang produk';
  const aboutBody = createProductDescription(product);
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

  const detailsCopyCol = document.createElement('div');
  const detailsHeading = document.createElement('h2');
  detailsHeading.textContent = 'Spesifikasi produk';
  const detailsText = document.createElement('p');
  detailsText.textContent = product.details
    || `Pilihan ukuran tersedia: ${(product.sizes || []).join(', ') || 'Hubungi admin'}. Hubungi layanan pelanggan Planet Shoes untuk detail bahan dan kecocokan ukuran.`;
  const sizeGuideBtn = document.createElement('button');
  sizeGuideBtn.type = 'button';
  sizeGuideBtn.className = 'text-link detail-inline-action';
  sizeGuideBtn.dataset.sizeGuide = '';
  sizeGuideBtn.textContent = 'Buka panduan ukuran';
  detailsCopyCol.append(detailsHeading, detailsText, sizeGuideBtn);

  const detailsSpecList = document.createElement('dl');
  const weightVariant = Array.isArray(product.variants) ? product.variants.find(v => Number(v?.weight_grams) > 0) : null;
  const detailRows = [
    ['Brand', product.brand || '-'],
    ['Kategori', product.category || '-'],
    ['Varian warna', (product.colorOptions || []).map(c => c.name).filter(Boolean).join(', ') || '-'],
    ['Ukuran', (product.sizes || []).join(', ') || '-'],
  ];
  if (weightVariant) detailRows.push(['Berat paket', `${weightVariant.weight_grams} gram`]);
  for (const [term, desc] of detailRows) {
    const row = document.createElement('div');
    const dt = document.createElement('dt');
    dt.textContent = term;
    const dd = document.createElement('dd');
    dd.textContent = desc;
    row.append(dt, dd);
    detailsSpecList.append(row);
  }
  panelDetails.append(detailsCopyCol, detailsSpecList);

  const panelShipping = document.createElement('div');
  panelShipping.id = 'panel-shipping';
  panelShipping.className = 'detail-tab-panel';
  panelShipping.setAttribute('role', 'tabpanel');
  panelShipping.setAttribute('aria-labelledby', 'tab-shipping');
  panelShipping.tabIndex = 0;
  panelShipping.hidden = true;

  const shippingCopyCol = document.createElement('div');
  const shippingHeading = document.createElement('h2');
  shippingHeading.textContent = 'Pengiriman & retur';
  const shippingText = document.createElement('p');
  shippingText.textContent = product.shippingNote
    || 'Ongkos kirim dihitung berdasarkan alamat dan layanan pengiriman pada halaman checkout. Pengajuan retur atau pengembalian dana (refund) diproses manual oleh admin melalui halaman pengaduan dan WhatsApp resmi.';
  shippingCopyCol.append(shippingHeading, shippingText);

  const shippingLinksList = document.createElement('dl');
  for (const [label, text, href] of [
    ['Pengiriman', 'Informasi Pengiriman', '/kebijakan-pengiriman'],
    ['Retur', 'Informasi Return', '/kebijakan-retur'],
    ['Garansi', 'Informasi Garansi', '/kebijakan-garansi'],
    ['Bantuan admin', 'Ajukan pengaduan', '/pengaduan?topik=refund'],
  ]) {
    const row = document.createElement('div');
    const dt = document.createElement('dt');
    dt.textContent = label;
    const dd = document.createElement('dd');
    const link = document.createElement('a');
    link.className = 'text-link';
    link.href = href;
    link.textContent = text;
    dd.append(link);
    row.append(dt, dd);
    shippingLinksList.append(row);
  }
  panelShipping.append(shippingCopyCol, shippingLinksList);

  const panelReviews = document.createElement('div');
  panelReviews.id = 'panel-reviews';
  panelReviews.className = 'detail-tab-panel detail-reviews-panel';
  panelReviews.setAttribute('role', 'tabpanel');
  panelReviews.setAttribute('aria-labelledby', 'tab-reviews');
  panelReviews.tabIndex = 0;
  panelReviews.hidden = true;

  const panelsById = {
    'panel-description': panelDescription,
    'panel-details': panelDetails,
    'panel-shipping': panelShipping,
    'panel-reviews': panelReviews,
  };

  function selectTab(targetBtn, { scroll = false } = {}) {
    reviewStrip.hidden = targetBtn === reviewsTabBtn && currentReviews.summary.count === 0;
    for (const btn of tabButtons) {
      const selected = btn === targetBtn;
      btn.setAttribute('aria-selected', String(selected));
      btn.tabIndex = selected ? 0 : -1;
      const panel = panelsById[btn.getAttribute('aria-controls')];
      if (panel) panel.hidden = !selected;
    }
    if (scroll) {
      descriptionSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }

  let formFeedbackMessage = null;

  function renderReviewStrip() {
    const items = currentReviews.items;
    if (items.length > 0) {
      const grid = document.createElement('div');
      grid.className = 'review-strip-grid';
      for (const item of items.slice(0, 3)) {
        grid.append(createReviewCard(item, { compact: true }));
      }
      reviewStrip.replaceChildren(grid);
      if (items.length > 3) {
        const moreBtn = document.createElement('button');
        moreBtn.type = 'button';
        moreBtn.className = 'text-link review-strip-more';
        moreBtn.textContent = `Lihat semua ${currentReviews.summary.count} ulasan`;
        moreBtn.addEventListener('click', () => {
          selectTab(reviewsTabBtn, { scroll: true });
          reviewsTabBtn.focus({ preventScroll: true });
        });
        reviewStrip.append(moreBtn);
      }
    } else {
      const empty = document.createElement('div');
      empty.className = 'review-strip-empty';
      const emptyText = document.createElement('p');
      emptyText.textContent = 'Belum ada ulasan yang dipublikasikan untuk produk ini.';
      const actionBtn = document.createElement('button');
      actionBtn.type = 'button';
      actionBtn.className = 'text-link';
      actionBtn.textContent = currentReviews.viewer.can_review ? 'Tulis ulasan' : 'Lihat cara memberi ulasan';
      actionBtn.addEventListener('click', () => {
        selectTab(reviewsTabBtn, { scroll: true });
        reviewsTabBtn.focus({ preventScroll: true });
      });
      empty.append(emptyText, actionBtn);
      reviewStrip.replaceChildren(empty);
    }
  }

  function buildReviewComposer() {
    const box = document.createElement('div');
    box.className = 'review-composer';
    const viewer = currentReviews.viewer;

    if (formFeedbackMessage) {
      const banner = document.createElement('div');
      banner.className = `review-feedback is-${formFeedbackMessage.type}`;
      banner.setAttribute('role', formFeedbackMessage.type === 'error' ? 'alert' : 'status');
      banner.textContent = formFeedbackMessage.text;
      box.append(banner);
    }

    if (Array.isArray(viewer.existing_reviews) && viewer.existing_reviews.length > 0) {
      const ownWrap = document.createElement('div');
      ownWrap.className = 'review-own-list';
      const ownTitle = document.createElement('h3');
      ownTitle.textContent = 'Ulasan kamu';
      ownWrap.append(ownTitle);
      for (const own of viewer.existing_reviews) {
        const row = document.createElement('div');
        row.className = 'review-own-item';
        const top = document.createElement('div');
        top.className = 'review-own-top';
        const badge = document.createElement('span');
        badge.className = own.is_approved ? 'review-status-pill is-approved' : 'review-status-pill is-pending';
        badge.textContent = own.is_approved ? 'Sudah tayang' : 'Menunggu moderasi admin';
        const orderMeta = document.createElement('span');
        orderMeta.className = 'review-own-order';
        orderMeta.textContent = own.order_number ? `Pesanan ${own.order_number}` : '';
        top.append(createStarsElement(own.rating, 13), badge, orderMeta);
        const text = document.createElement('p');
        text.textContent = own.comment || '';
        row.append(top, text);
        ownWrap.append(row);
      }
      box.append(ownWrap);
    }

    if (viewer.can_review && Array.isArray(viewer.eligible_orders) && viewer.eligible_orders.length > 0) {
      const heading = document.createElement('h3');
      heading.textContent = 'Tulis ulasan produk';
      box.append(heading);

      const reviewForm = document.createElement('form');
      reviewForm.className = 'review-form';
      reviewForm.noValidate = true;

      if (viewer.eligible_orders.length > 1) {
        const orderField = document.createElement('label');
        orderField.className = 'review-field';
        const orderLabel = document.createElement('span');
        orderLabel.textContent = 'Pilih pesanan yang selesai';
        const orderSelect = document.createElement('select');
        orderSelect.name = 'order_id';
        for (const ord of viewer.eligible_orders) {
          const opt = document.createElement('option');
          opt.value = String(ord.id);
          opt.textContent = `${ord.order_number}${ord.placed_label ? ` (${ord.placed_label})` : ''}`;
          orderSelect.append(opt);
        }
        orderField.append(orderLabel, orderSelect);
        reviewForm.append(orderField);
      } else {
        const hiddenOrder = document.createElement('input');
        hiddenOrder.type = 'hidden';
        hiddenOrder.name = 'order_id';
        hiddenOrder.value = String(viewer.eligible_orders[0].id);
        reviewForm.append(hiddenOrder);
      }

      const ratingFieldset = document.createElement('fieldset');
      ratingFieldset.className = 'review-star-picker';
      const ratingLegend = document.createElement('legend');
      ratingLegend.textContent = 'Pilih rating';
      ratingFieldset.append(ratingLegend);

      const starRow = document.createElement('div');
      starRow.className = 'review-star-options';
      let selectedRating = 5;
      const starInputs = [];
      for (let value = 1; value <= 5; value += 1) {
        const label = document.createElement('label');
        label.className = 'review-star-option';
        const input = document.createElement('input');
        input.type = 'radio';
        input.name = 'rating';
        input.value = String(value);
        input.checked = value === selectedRating;
        input.setAttribute('aria-label', `${value} bintang`);
        const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        icon.setAttribute('viewBox', '0 0 20 20');
        icon.setAttribute('width', '24');
        icon.setAttribute('height', '24');
        icon.setAttribute('aria-hidden', 'true');
        const p = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        p.setAttribute('d', STAR_PATH);
        icon.append(p);
        label.append(input, icon);
        starInputs.push({ value, input, label });
        starRow.append(label);
      }
      const ratingLabel = document.createElement('span');
      ratingLabel.className = 'review-star-caption';
      const syncStars = () => {
        for (const item of starInputs) {
          item.label.classList.toggle('is-active', item.value <= selectedRating);
        }
        ratingLabel.textContent = `${selectedRating} / 5 bintang`;
      };
      for (const item of starInputs) {
        item.input.addEventListener('change', () => {
          selectedRating = item.value;
          syncStars();
        });
      }
      syncStars();
      ratingFieldset.append(starRow, ratingLabel);

      const commentField = document.createElement('label');
      commentField.className = 'review-field';
      const commentLabel = document.createElement('span');
      commentLabel.textContent = 'Ulasanmu';
      const textarea = document.createElement('textarea');
      textarea.name = 'comment';
      textarea.rows = 4;
      textarea.minLength = 10;
      textarea.maxLength = 1000;
      textarea.required = true;
      textarea.placeholder = 'Bagikan pengalamanmu tentang ukuran, kenyamanan, dan kualitas produk (minimal 10 karakter)...';
      const counter = document.createElement('small');
      counter.className = 'review-char-count';
      counter.textContent = '0 / 1000';
      textarea.addEventListener('input', () => {
        counter.textContent = `${textarea.value.length} / 1000`;
      });
      commentField.append(commentLabel, textarea, counter);

      const inlineErr = document.createElement('p');
      inlineErr.className = 'review-form-error';
      inlineErr.setAttribute('role', 'alert');
      inlineErr.hidden = true;

      const submitBtn = document.createElement('button');
      submitBtn.type = 'submit';
      submitBtn.className = 'button review-submit-btn';
      submitBtn.textContent = 'Kirim ulasan';

      const note = document.createElement('p');
      note.className = 'review-moderation-note';
      note.textContent = 'Ulasan akan diperiksa admin sebelum tampil di halaman produk.';

      reviewForm.append(ratingFieldset, commentField, inlineErr, submitBtn, note);

      reviewForm.addEventListener('submit', async event => {
        event.preventDefault();
        inlineErr.hidden = true;
        const comment = textarea.value.trim();
        if (comment.length < 10) {
          inlineErr.textContent = 'Tulis ulasan minimal 10 karakter.';
          inlineErr.hidden = false;
          textarea.focus();
          return;
        }
        const orderIdRaw = reviewForm.elements.order_id?.value;
        const orderId = orderIdRaw ? Number(orderIdRaw) : null;
        if (typeof onSubmitReview !== 'function') {
          inlineErr.textContent = 'Pengiriman ulasan belum tersedia pada mode pratinjau.';
          inlineErr.hidden = false;
          return;
        }
        submitBtn.disabled = true;
        submitBtn.textContent = 'Mengirim...';
        try {
          const result = await onSubmitReview({ rating: selectedRating, comment, orderId });
          if (result?.ok) {
            formFeedbackMessage = { type: 'success', text: result.message || 'Terima kasih! Ulasanmu dikirim dan menunggu moderasi admin.' };
            if (result.reviews) currentReviews = normalizeReviewsData(result.reviews);
            renderReviewsUI();
          } else {
            inlineErr.textContent = result?.message || 'Ulasan tidak dapat dikirim. Silakan coba lagi.';
            inlineErr.hidden = false;
            submitBtn.disabled = false;
            submitBtn.textContent = 'Kirim ulasan';
          }
        } catch {
          inlineErr.textContent = 'Terjadi gangguan jaringan saat mengirim ulasan. Silakan coba lagi.';
          inlineErr.hidden = false;
          submitBtn.disabled = false;
          submitBtn.textContent = 'Kirim ulasan';
        }
      });

      box.append(reviewForm);
      return box;
    }

    const stateBox = document.createElement('div');
    stateBox.className = 'review-state-box';
    if (viewer.reason === 'guest') {
      const p = document.createElement('p');
      p.textContent = 'Masuk ke akun yang telah menyelesaikan pembelian produk ini untuk menulis ulasan.';
      const a = document.createElement('a');
      a.className = 'button';
      a.href = `/masuk?next=${encodeURIComponent(location.pathname + '#ulasan')}`;
      a.textContent = 'Masuk untuk menulis ulasan';
      stateBox.append(p, a);
    } else if (viewer.reason === 'unverified') {
      const p = document.createElement('p');
      p.textContent = 'Verifikasi email akunmu terlebih dahulu untuk mengirim ulasan.';
      const a = document.createElement('a');
      a.className = 'button';
      a.href = '/akun/verifikasi';
      a.textContent = 'Verifikasi email';
      stateBox.append(p, a);
    } else if (viewer.reason === 'already_reviewed') {
      const p = document.createElement('p');
      p.textContent = 'Semua pesanan selesai untuk produk ini sudah kamu beri ulasan. Terima kasih atas ulasanmu!';
      stateBox.append(p);
    } else {
      const p = document.createElement('p');
      p.textContent = 'Hanya pelanggan dengan pesanan selesai dan terbayar untuk produk ini yang dapat menulis ulasan.';
      const a = document.createElement('a');
      a.className = 'text-link';
      a.href = '/akun#pesanan';
      a.textContent = 'Lihat pesanan saya';
      stateBox.append(p, a);
    }
    box.append(stateBox);
    return box;
  }

  function renderReviewsPanel() {
    const { items, summary } = currentReviews;
    const layoutGrid = document.createElement('div');
    layoutGrid.className = 'review-panel-grid';

    const leftCol = document.createElement('div');
    leftCol.className = 'review-summary-col';

    if (summary.count === 0) {
      const heading = document.createElement('h2');
      heading.textContent = 'Belum ada ulasan';
      leftCol.append(heading, buildReviewComposer());
      panelReviews.replaceChildren(leftCol);
      return;
    }

    const summaryCard = document.createElement('div');
    summaryCard.className = 'review-summary-card';
    const avgScore = document.createElement('strong');
    avgScore.className = 'review-avg-score';
    avgScore.textContent = summary.average != null ? summary.average.toFixed(1) : '—';
    const countLabel = document.createElement('p');
    countLabel.className = 'review-count-label';
    countLabel.textContent = `${summary.count} ulasan terverifikasi`;
    summaryCard.append(avgScore, createStarsElement(summary.average || 0, 16), countLabel);

    const bars = document.createElement('div');
    bars.className = 'review-breakdown';
    for (let star = 5; star >= 1; star -= 1) {
      const row = document.createElement('div');
      row.className = 'review-bar-row';
      const starLbl = document.createElement('span');
      starLbl.textContent = `${star}★`;
      const track = document.createElement('div');
      track.className = 'review-bar-track';
      const fill = document.createElement('div');
      fill.className = 'review-bar-fill';
      const starCount = Number(summary.breakdown?.[star] ?? 0);
      const pct = summary.count > 0 ? Math.round((starCount / summary.count) * 100) : 0;
      fill.style.width = `${pct}%`;
      track.append(fill);
      const cnt = document.createElement('span');
      cnt.className = 'review-bar-count';
      cnt.textContent = String(starCount);
      row.append(starLbl, track, cnt);
      bars.append(row);
    }
    summaryCard.append(bars);

    leftCol.append(summaryCard, buildReviewComposer());

    const rightCol = document.createElement('div');
    rightCol.className = 'review-list-col';
    const listTitle = document.createElement('h2');
    listTitle.textContent = 'Ulasan pembeli';
    rightCol.append(listTitle);

    if (items.length === 0) {
      const empty = document.createElement('div');
      empty.className = 'review-empty-state';
      const p = document.createElement('p');
      p.textContent = 'Belum ada ulasan yang disetujui untuk produk ini. Ulasan pembeli terverifikasi akan tampil setelah dimoderasi admin.';
      empty.append(p);
      rightCol.append(empty);
    } else {
      const list = document.createElement('div');
      list.className = 'review-full-list';
      for (const item of items) {
        list.append(createReviewCard(item, { compact: false }));
      }
      rightCol.append(list);
    }

    layoutGrid.append(leftCol, rightCol);
    panelReviews.replaceChildren(layoutGrid);
  }

  function renderReviewsUI() {
    const count = currentReviews.summary.count;
    reviewStrip.hidden = !panelReviews.hidden && count === 0;
    reviewsTabBtn.textContent = count > 0 ? `Ulasan (${count})` : 'Ulasan';
    renderReviewStrip();
    renderReviewsPanel();
  }

  renderReviewsUI();

  descriptionSection.append(tablist, panelDescription, panelDetails, panelShipping, panelReviews);
  container.replaceChildren(layout, reviewStrip, descriptionSection);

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

  if (initialTab === 'ulasan' || initialTab === 'reviews') {
    selectTab(reviewsTabBtn, { scroll: false });
  } else if (initialTab === 'detail' || initialTab === 'details') {
    selectTab(tabButtons[1], { scroll: false });
  } else if (initialTab === 'pengiriman' || initialTab === 'shipping') {
    selectTab(tabButtons[2], { scroll: false });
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

  const dialog = document.getElementById('buy-now-dialog');
  refreshSummary = updateBuySummary;
  const confirm = dialog.querySelector('[data-buy-confirm]');
  const error = dialog.querySelector('[data-buy-error]');
  const photo = dialog.querySelector('[data-buy-photo]');
  const quantity = quantitySelector.element.querySelector('input');
  let pending = false;
  function updateBuySummary() {
    if (!dialog.open) return;
    const { variant, size, stock } = variantSelector.getSelection();
    const price = Number(variant?.price ?? product.price);
    const valid = Boolean(size && stock && quantity.validity.valid);
    confirm.disabled = !valid || pending;
    dialog.querySelector('[data-buy-price]').textContent = formatPrice(price);
    dialog.querySelector('[data-buy-total]').textContent = valid ? formatPrice(price * Number(quantity.value)) : '—';
    error.hidden = true;
    const selected = gallery.getPhoto();
    const src = selected?.imageUrl || selected?.image || '';
    if (photo.dataset.src !== src || photo.hidden !== !selected) {
      photo.dataset.src = src;
      photo.replaceChildren(...(selected ? [createImage(selected, 'thumbnail')] : []));
      photo.hidden = !selected;
    }
  }

  dialog.querySelector('[data-buy-name]').textContent = product.name;
  quantitySelector.element.addEventListener('input', updateBuySummary);
  quantitySelector.element.addEventListener('change', updateBuySummary);
  quantitySelector.element.addEventListener('click', updateBuySummary);
  buyNowBtn.addEventListener('click', () => {
    dialog.querySelector('[data-buy-options]').append(variantSelector.element);
    dialog.querySelector('[data-buy-quantity]').append(quantitySelector.element);
    dialog.showModal();
    document.documentElement.classList.add('has-modal-open');
    updateBuySummary();
  });
  dialog.querySelector('[data-success-cancel]').addEventListener('click', () => dialog.close());
  dialog.addEventListener('cancel', event => {
    if (pending) event.preventDefault();
  });
  dialog.addEventListener('close', () => {
    form.prepend(variantSelector.element);
    buyRow.prepend(quantitySelector.element);
    document.documentElement.classList.toggle('has-modal-open', Boolean(document.querySelector('dialog[open]')));
  });
  confirm.addEventListener('click', async () => {
    if (pending || !quantity.reportValidity()) return;
    const selection = readValidatedSelection();
    if (!selection) return;
    pending = true;
    confirm.disabled = true;
    dialog.querySelectorAll('button, input').forEach(el => {
      if (!el.disabled) {
        el.dataset.buyBusy = '';
        el.disabled = true;
      }
    });
    try {
      await onBuyNow?.(selection, dialog, buyNowBtn);
    } catch (failure) {
      error.textContent = failure.message;
      error.hidden = false;
    } finally {
      pending = false;
      dialog.querySelectorAll('[data-buy-busy]').forEach(el => {
        el.disabled = false;
        delete el.dataset.buyBusy;
      });
      if (dialog.open) confirm.disabled = !quantity.validity.valid;
    }
  });

  if (focusBuyNow && !product.soldOut) {
    buyNowBtn.classList.add('is-highlighted');
    const openIfReady = () => {
      if (!document.querySelector('dialog[open]') && !buyNowBtn.disabled && buyNowBtn.isConnected) {
        buyNowBtn.click();
      }
    };
    if (document.getElementById('branch-dialog') && !document.documentElement.dataset.preferredBranch) {
      document.addEventListener('storefront:branch-changed', openIfReady, { once: true });
    } else {
      openIfReady();
    }
  }
}
