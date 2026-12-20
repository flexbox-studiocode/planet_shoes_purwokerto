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
    guestNote.textContent = loginUrl ? 'Kamu dapat checkout tanpa membuat akun.' : 'Periksa kembali ukuran dan jumlah produkmu.';
    aside.append(guestNote);
    if (loginUrl) {
      const loginLink = document.createElement('a');
      loginLink.className = 'text-link cart-login-link';
      loginLink.href = loginUrl;
      loginLink.textContent = 'Masuk untuk checkout';
      aside.append(loginLink);
    }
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
    waBtn.textContent = 'Tanya produk ke toko ↗';

    const note = document.createElement('p');
    note.className = 'muted';
    note.textContent = 'Keranjang ini belum terhubung ke pemesanan atau stok toko.';

    aside.append(unavailable, waBtn, note);
  }

  return aside;
}
