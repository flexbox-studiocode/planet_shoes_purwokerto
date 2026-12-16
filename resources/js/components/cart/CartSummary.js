function defaultFormatPrice(value) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

/**
 * Reusable Cart Summary sidebar card aligned with Figma 05/06 Keranjang.
 */
export function createCartSummary(totals, options = {}) {
  const {
    formatPrice = defaultFormatPrice,
    checkoutEnabled = false,
    checkoutUrl = '/checkout',
    isPreview = false,
    onResetPreview = null,
  } = options;

  const aside = document.createElement('aside');
  aside.className = 'cart-summary';

  const title = document.createElement('h2');
  title.textContent = 'Ringkasan belanja';

  const list = document.createElement('dl');
  const rows = [
    { label: `Harga retail (${totals.quantity} item)`, value: formatPrice(totals.retail), className: '' },
    { label: 'Diskon produk', value: `−${formatPrice(totals.discount)}`, className: 'cart-discount' },
    { label: 'Subtotal', value: formatPrice(totals.subtotal), className: '' },
    { label: 'Pengiriman', value: 'Dihitung saat checkout', className: '' },
    { label: 'Total', value: formatPrice(totals.subtotal), className: 'cart-grand' },
  ];

  for (const row of rows) {
    const item = document.createElement('div');
    if (row.className) item.className = row.className;
    const dt = document.createElement('dt');
    dt.textContent = row.label;
    const dd = document.createElement('dd');
    dd.textContent = row.value;
    item.append(dt, dd);
    list.append(item);
  }

  aside.append(title, list);

  if (checkoutEnabled) {
    const checkoutLink = document.createElement('a');
    checkoutLink.className = 'button cart-checkout-cta';
    checkoutLink.href = checkoutUrl;
    checkoutLink.textContent = 'Lanjut checkout';
    aside.append(checkoutLink);

    const guestNote = document.createElement('p');
    guestNote.className = 'muted cart-guest-note';
    guestNote.textContent = 'Kamu dapat checkout tanpa membuat akun.';
    aside.append(guestNote);

    if (isPreview) {
      const previewDisclaimer = document.createElement('p');
      previewDisclaimer.className = 'checkout-unavailable';
      previewDisclaimer.textContent = 'Mode pratinjau klien: tombol checkout menuju simulasi UI tanpa membuat pesanan atau mengurangi stok asli.';
      aside.append(previewDisclaimer);

      if (typeof onResetPreview === 'function') {
        const resetBtn = document.createElement('button');
        resetBtn.type = 'button';
        resetBtn.className = 'text-button cart-preview-reset';
        resetBtn.textContent = 'Reset keranjang pratinjau';
        resetBtn.addEventListener('click', () => onResetPreview());
        aside.append(resetBtn);
      }
    }
  } else {
    const unavailable = document.createElement('p');
    unavailable.className = 'checkout-unavailable';
    unavailable.textContent = 'Checkout belum tersedia pada pratinjau ini.';

    const waBtn = document.createElement('a');
    waBtn.className = 'button';
    waBtn.href = 'https://wa.me/628981103354';
    waBtn.target = '_blank';
    waBtn.rel = 'noopener noreferrer';
    waBtn.textContent = 'Tanya produk ke toko ↗';

    const note = document.createElement('p');
    note.className = 'muted';
    note.textContent = 'Keranjang ini tidak membuat pesanan atau mengurangi stok toko.';

    aside.append(unavailable, waBtn, note);
  }

  return aside;
}
