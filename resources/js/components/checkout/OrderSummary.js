function defaultFormatPrice(value) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

function discountLabel(totals) {
  const retail = Number(totals?.retail) || 0;
  const discount = Number(totals?.discount) || 0;
  const percent = Number.isFinite(totals?.discountPercent)
    ? Math.max(0, Math.floor(totals.discountPercent))
    : (retail > 0 && discount > 0 ? Math.floor((discount * 100) / retail) : 0);
  return percent > 0 ? `Diskon produk (${percent}%)` : 'Diskon produk';
}

/**
 * Reusable Checkout Order Summary sidebar aligned with Figma 07/08 Checkout.
 */
export function createOrderSummary(options = {}) {
  const {
    step = 'shipping',
    items = [],
    totals = { quantity: 0, retail: 0, subtotal: 0, discount: 0 },
    shippingCost = 20000,
    shippingCostUnknown = false,
    promoCode = '',
    promoMessage = 'Belum ada kode yang diterapkan.',
    promoAppliedDiscount = 0,
    promoHintText = 'Kode diskon diverifikasi oleh server saat checkout.',
    submitLabel = 'Buat pesanan',
    disclaimerText = '',
    onApplyPromo = null,
    confirmedChecked = false,
    onConfirmChange = null,
    onSubmitPayment = null,
    createImage = null,
    formatPrice = defaultFormatPrice,
  } = options;

  const aside = document.createElement('aside');
  aside.className = 'cart-summary checkout-order-summary';

  const heading = document.createElement('h2');
  heading.textContent = step === 'payment' ? 'Ringkasan pembayaran' : 'Pesananmu';
  aside.append(heading);

  if (step === 'shipping') {
    const itemsList = document.createElement('ul');
    itemsList.className = 'checkout-summary-items';

    for (const line of items) {
      const li = document.createElement('li');
      li.className = 'checkout-summary-item';

      const thumb = document.createElement('div');
      thumb.className = 'checkout-summary-thumb';
      const img = typeof createImage === 'function' ? createImage(line) : null;
      if (img) {
        img.loading = 'eager';
        thumb.append(img);
      }

      const details = document.createElement('div');
      details.className = 'checkout-summary-meta';
      const nameEl = document.createElement('strong');
      nameEl.textContent = line.name;
      const metaEl = document.createElement('span');
      const sizeText = line.size === 'One size' ? 'One size' : `EU ${line.size}`;
      metaEl.textContent = [sizeText, line.color, `${line.quantity} item`].filter(Boolean).join(' · ');
      details.append(nameEl, metaEl);

      const lineTotal = document.createElement('span');
      lineTotal.className = 'checkout-summary-price';
      lineTotal.textContent = formatPrice(line.price * line.quantity);

      li.append(thumb, details, lineTotal);
      itemsList.append(li);
    }

    aside.append(itemsList);

    const promoBox = document.createElement('div');
    promoBox.className = 'checkout-promo-box';

    const promoTitle = document.createElement('p');
    promoTitle.className = 'checkout-promo-title';
    promoTitle.textContent = 'Kode diskon member';

    const promoRow = document.createElement('div');
    promoRow.className = 'checkout-promo-row';

    const promoInput = document.createElement('input');
    promoInput.type = 'text';
    promoInput.id = 'checkout-promo-input';
    promoInput.placeholder = 'Masukkan kode diskon';
    promoInput.value = promoCode;
    promoInput.setAttribute('aria-label', 'Kode diskon member');

    const promoBtn = document.createElement('button');
    promoBtn.type = 'button';
    promoBtn.className = 'button';
    promoBtn.textContent = 'Terapkan';
    promoBtn.addEventListener('click', () => onApplyPromo?.(promoInput.value.trim()));

    promoRow.append(promoInput, promoBtn);

    const promoHint = document.createElement('p');
    promoHint.className = 'muted checkout-promo-hint';
    promoHint.textContent = promoHintText;

    const promoStatus = document.createElement('p');
    promoStatus.className = 'muted checkout-promo-status';
    promoStatus.textContent = promoMessage;

    promoBox.append(promoTitle, promoRow, promoHint, promoStatus);
    aside.append(promoBox);
  }

  const dl = document.createElement('dl');
  const shippingDisplay = shippingCostUnknown ? 'Tarif belum diatur' : formatPrice(shippingCost);
  const effectiveTotal = Math.max(0, totals.subtotal + (shippingCostUnknown ? 0 : shippingCost) - promoAppliedDiscount);

  const summaryRows = [
    { label: `Harga retail (${totals.quantity} item)`, value: formatPrice(totals.retail), cls: '' },
    { label: discountLabel(totals), value: `−${formatPrice(totals.discount)}`, cls: 'cart-discount' },
    { label: 'Subtotal', value: formatPrice(totals.subtotal), cls: '' },
    { label: 'Pengiriman', value: shippingDisplay, cls: '' },
  ];

  if (step === 'shipping') {
    summaryRows.push({ label: 'Diskon kode member', value: `−${formatPrice(promoAppliedDiscount)}`, cls: '' });
  }
  summaryRows.push({ label: 'Total', value: formatPrice(effectiveTotal), cls: 'cart-grand' });

  for (const row of summaryRows) {
    const div = document.createElement('div');
    if (row.cls) div.className = row.cls;
    const dt = document.createElement('dt');
    dt.textContent = row.label;
    const dd = document.createElement('dd');
    dd.textContent = row.value;
    div.append(dt, dd);
    dl.append(div);
  }
  aside.append(dl);

  if (step === 'payment') {
    const confirmLabel = document.createElement('label');
    confirmLabel.className = 'checkout-confirm-check';
    const confirmInput = document.createElement('input');
    confirmInput.type = 'checkbox';
    confirmInput.id = 'checkout-confirm-checkbox';
    confirmInput.checked = Boolean(confirmedChecked);
    confirmInput.addEventListener('change', () => onConfirmChange?.(confirmInput.checked));
    const confirmText = document.createElement('span');
    confirmText.textContent = 'Saya sudah memeriksa alamat, produk, dan ukuran pesanan.';
    confirmLabel.append(confirmInput, confirmText);

    const payBtn = document.createElement('button');
    payBtn.type = 'button';
    payBtn.className = 'button checkout-primary-btn';
    payBtn.id = 'checkout-submit-order';
    payBtn.textContent = submitLabel;
    payBtn.addEventListener('click', () => onSubmitPayment?.());

    aside.append(confirmLabel, payBtn);
    if (disclaimerText) {
      const disclaimer = document.createElement('p');
      disclaimer.className = 'muted checkout-disclaimer';
      disclaimer.textContent = disclaimerText;
      aside.append(disclaimer);
    }
  } else if (disclaimerText) {
    const disclaimer = document.createElement('p');
    disclaimer.className = 'muted checkout-disclaimer';
    disclaimer.textContent = disclaimerText;
    aside.append(disclaimer);
  }

  return aside;
}
