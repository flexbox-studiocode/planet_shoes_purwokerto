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
 * Reusable Cart Summary sidebar card aligned with Figma 05/06 Keranjang.
 */
export function createCartSummary(totals, options = {}) {
  const {
    formatPrice = defaultFormatPrice,
    checkoutEnabled = false,
    checkoutUrl = '/checkout',
    loginUrl = '',
    stockChanged = false,
  } = options;

  const aside = document.createElement('aside');
  aside.className = 'cart-summary';

  const title = document.createElement('h2');
  title.textContent = stockChanged ? 'Ringkasan sementara' : 'Ringkasan belanja';

  const list = document.createElement('dl');
  const rows = [
    { label: `Harga retail (${totals.quantity} item)`, value: formatPrice(totals.retail), className: '' },
    { label: discountLabel(totals), value: `−${formatPrice(totals.discount)}`, className: 'cart-discount' },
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

  if (checkoutEnabled && totals.quantity === 0) {
    const notice = document.createElement('p');
    notice.className = 'cart-reminder';
    notice.setAttribute('role', 'status');
    notice.textContent = 'Pilih minimal satu produk untuk melanjutkan checkout.';
    aside.append(notice);
  } else if (checkoutEnabled) {
    const checkoutLink = document.createElement('a');
    checkoutLink.className = 'button cart-checkout-cta';
    // Guests get the login page as a no-JS fallback; with JS the click is
    // intercepted and the login-required dialog opens instead.
    checkoutLink.href = loginUrl || checkoutUrl;
    if (loginUrl) checkoutLink.setAttribute('data-requires-login', '');
    checkoutLink.textContent = totals.quantity > 0 ? `Checkout (${totals.quantity} item)` : 'Checkout';
    checkoutLink.classList.toggle('is-disabled', totals.quantity === 0);
    checkoutLink.setAttribute('aria-disabled', totals.quantity === 0 ? 'true' : 'false');
    if (totals.quantity === 0) checkoutLink.removeAttribute('href');
    aside.append(checkoutLink);

    const guestNote = document.createElement('p');
    guestNote.className = 'muted cart-guest-note';
    guestNote.textContent = loginUrl
      ? 'Wajib masuk atau buat akun untuk melanjutkan ke checkout. Keranjangmu tersimpan.'
      : 'Periksa kembali ukuran dan jumlah produkmu.';
    aside.append(guestNote);
  } else if (stockChanged) {
    const notice = document.createElement('p');
    notice.className = 'cart-reminder';
    notice.textContent = 'Sesuaikan jumlah atau hapus produk yang stoknya berubah sebelum checkout.';
    const review = document.createElement('a');
    review.className = 'button section-six-stock-review';
    review.href = '#page-cart-items';
    review.textContent = 'Selesaikan perubahan stok';
    aside.append(review, notice);
  } else {
    const unavailable = document.createElement('p');
    unavailable.className = 'checkout-unavailable';
    unavailable.textContent = 'Checkout akan aktif setelah sistem pemesanan backend terhubung.';

    const waBtn = document.createElement('a');
    waBtn.className = 'button';
    waBtn.href = 'https://wa.me/628981103354';
    waBtn.target = '_blank';
    waBtn.rel = 'noopener noreferrer';
    waBtn.textContent = 'Tanya produk ke toko →';

    const note = document.createElement('p');
    note.className = 'muted';
    note.textContent = 'Keranjang ini belum terhubung ke pemesanan atau stok toko.';

    aside.append(unavailable, waBtn, note);
  }

  return aside;
}
