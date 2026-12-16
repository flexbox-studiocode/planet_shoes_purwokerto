import { createOrderSummary } from './OrderSummary.js';

function defaultFormatPrice(value) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

function esc(value) {
  return String(value ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
}

const SHIPPING_OPTIONS = [
  {
    id: 'reguler',
    name: 'Reguler',
    description: 'Estimasi 2–4 hari kerja',
    cost: 20000,
    unknownCost: false,
  },
  {
    id: 'jne',
    name: 'JNE',
    description: 'Tarif dan estimasi pengiriman belum diatur.',
    cost: 0,
    unknownCost: true,
  },
  {
    id: 'store-courier',
    name: 'Pengiriman khusus Planet Shoes',
    description: 'Untuk alamat dalam radius 10 km dari cabang pilihan.',
    cost: 0,
    unknownCost: true,
  },
];

const PAYMENT_OPTIONS = [
  {
    id: 'bca-va',
    title: 'Virtual Account BCA',
    subtitle: 'Verifikasi otomatis setelah pembayaran (contoh UI)',
    badge: 'BCA',
    demoCode: '00000 0000 0000 0000',
    instructions: [
      'Buka menu transfer Virtual Account di aplikasi bank (contoh UI).',
      'Masukkan nomor pembayaran contoh di atas dan periksa nama penerima.',
      'Periksa nominal total pembayaran pada layar ini.',
    ],
  },
  {
    id: 'qris',
    title: 'QRIS',
    subtitle: 'Bayar melalui aplikasi bank atau e-wallet (contoh UI)',
    badge: 'QRIS',
    demoCode: 'PS-QRIS-DEMO-0001',
    instructions: [
      'Buka aplikasi e-wallet atau mobile banking pendukung QRIS (contoh UI).',
      'Gunakan kode referensi pratinjau di atas.',
      'Konfirmasi pratinjau melalui tombol Cek status di bawah.',
    ],
  },
  {
    id: 'gopay',
    title: 'GoPay',
    subtitle: 'Lanjutkan pembayaran melalui aplikasi GoPay (contoh UI)',
    badge: 'GOPAY',
    demoCode: 'PS-GOPAY-DEMO-0001',
    instructions: [
      'Periksa total pembayaran dan nomor referensi pratinjau.',
      'Tidak ada saldo atau tagihan GoPay sungguhan yang dipotong.',
      'Tekan tombol simulasi di bawah untuk melihat layar status.',
    ],
  },
];

function renderStepper(activeStep) {
  const nav = document.createElement('nav');
  nav.className = 'checkout-stepper';
  nav.setAttribute('aria-label', 'Tahapan checkout');

  const steps = [
    { num: '1', label: 'Keranjang', href: '/keranjang', state: 'done' },
    { num: '2', label: 'Pengiriman', state: activeStep === 'shipping' ? 'active' : 'done' },
    { num: '3', label: 'Pembayaran', state: activeStep === 'payment' ? 'active' : (activeStep === 'waiting' || activeStep === 'confirmed' ? 'done' : 'idle') },
  ];

  steps.forEach((step, idx) => {
    if (idx > 0) {
      const line = document.createElement('span');
      line.className = 'checkout-step-line';
      line.setAttribute('aria-hidden', 'true');
      nav.append(line);
    }

    const el = document.createElement(step.href ? 'a' : 'div');
    if (step.href) el.href = step.href;
    el.className = `checkout-step is-${step.state}`;
    if (step.state === 'active') el.setAttribute('aria-current', 'step');

    const circle = document.createElement('span');
    circle.className = 'checkout-step-circle';
    circle.textContent = step.state === 'done' && step.num !== '1' ? '✓' : step.num;

    const label = document.createElement('span');
    label.className = 'checkout-step-label';
    label.textContent = step.label;

    el.append(circle, label);
    nav.append(el);
  });

  return nav;
}

/**
 * Reusable Frontend Checkout Flow component aligned with Figma 07–10 Checkout & Pembayaran.
 */
export function renderCheckoutFlow(container, initialData, options = {}) {
  if (!container) return;

  const {
    createImage = null,
    formatPrice = defaultFormatPrice,
    branchName = 'Planet Shoes Purwokerto',
    mode = 'cart',
    items = [],
    totals = { quantity: 0, retail: 0, subtotal: 0, discount: 0 },
    initialState = {},
    onStateChange = null,
    onDemoOrderConfirmed = null,
    onResetDemo = null,
    generateOrderCode = () => 'SIM-' + String(Date.now()).slice(-6),
    toast = null,
  } = options;

  let state = {
    step: ['shipping', 'payment', 'waiting', 'confirmed'].includes(initialState.step) ? initialState.step : 'shipping',
    recipientName: initialState.recipientName || '',
    recipientPhone: initialState.recipientPhone || '',
    recipientEmail: initialState.recipientEmail || '',
    address: initialState.address || '',
    province: initialState.province || 'Jawa Tengah',
    city: initialState.city || 'Kabupaten Banyumas',
    district: initialState.district || 'Purwokerto Timur',
    postalCode: initialState.postalCode || '',
    notes: initialState.notes || '',
    shippingMethod: initialState.shippingMethod || 'reguler',
    paymentMethod: initialState.paymentMethod || 'bca-va',
    promoCode: initialState.promoCode || '',
    promoMessage: initialState.promoMessage || 'Belum ada kode yang diterapkan.',
    confirmedCheck: Boolean(initialState.confirmedCheck),
    orderCode: initialState.orderCode || generateOrderCode(),
    orderSnapshot: initialState.orderSnapshot || null,
  };

  function persistState(pushHistory = false) {
    onStateChange?.(state);
    if (pushHistory && typeof history !== 'undefined' && location.protocol !== 'file:') {
      const params = new URLSearchParams(location.search);
      params.set('step', state.step);
      if (mode === 'buy-now') params.set('mode', 'buy-now');
      history.pushState({ step: state.step }, '', '/checkout?' + params.toString());
    }
  }

  function selectedShipping() {
    return SHIPPING_OPTIONS.find(opt => opt.id === state.shippingMethod) || SHIPPING_OPTIONS[0];
  }

  function selectedPayment() {
    return PAYMENT_OPTIONS.find(opt => opt.id === state.paymentMethod) || PAYMENT_OPTIONS[0];
  }

  function render() {
    const activeItems = state.orderSnapshot?.items || items;
    const activeTotals = state.orderSnapshot?.totals || totals;

    if (!activeItems.length && state.step !== 'confirmed' && state.step !== 'waiting') {
      container.innerHTML = '';
      const empty = document.createElement('div');
      empty.className = 'cart-empty';
      empty.innerHTML = '<h1>Belum ada produk di checkout</h1><p>Pilih produk dan ukuran terlebih dahulu sebelum melanjutkan ke checkout.</p><a class="button cart-empty-cta" href="/katalog">Jelajahi katalog</a>';
      container.replaceChildren(empty);
      return;
    }

    const fragment = document.createDocumentFragment();

    if (state.step === 'shipping' || state.step === 'payment') {
      fragment.append(renderStepper(state.step));
      const crumbs = document.createElement('nav');
      crumbs.className = 'breadcrumbs';
      crumbs.setAttribute('aria-label', 'Breadcrumb');
      crumbs.innerHTML = state.step === 'payment'
        ? '<a href="/">Beranda</a><span>/</span><a href="/checkout">Checkout</a><span>/</span><span aria-current="page">Pembayaran</span>'
        : '<a href="/">Beranda</a><span>/</span><a href="/keranjang">Keranjang</a><span>/</span><span aria-current="page">Checkout</span>';
      fragment.append(crumbs);
    }

    if (state.step === 'shipping') {
      const heading = document.createElement('div');
      heading.className = 'checkout-head';
      heading.innerHTML = '<h1>Alamat &amp; pengiriman</h1><p class="muted">Isi data penerima agar pesanan sampai ke alamat yang benar.</p>';
      fragment.append(heading);

      const layout = document.createElement('div');
      layout.className = 'checkout-layout';

      const form = document.createElement('form');
      form.className = 'checkout-form';
      form.id = 'checkout-shipping-form';
      form.noValidate = true;

      const noticeBanner = document.createElement('div');
      noticeBanner.className = 'checkout-mode-banner';
      noticeBanner.textContent = mode === 'buy-now'
        ? `Mode Beli Sekarang (Pratinjau) · Cabang referensi: ${branchName}`
        : `Checkout pratinjau klien (tanpa perlu masuk akun) · Cabang referensi: ${branchName}`;
      form.append(noticeBanner);

      const errorBox = document.createElement('div');
      errorBox.className = 'admin-errors';
      errorBox.setAttribute('role', 'alert');
      errorBox.hidden = true;
      form.append(errorBox);

      const recipientFields = document.createElement('fieldset');
      const recipientLegend = document.createElement('legend');
      recipientLegend.textContent = 'Informasi penerima';
      recipientFields.append(recipientLegend);

      const topRow = document.createElement('div');
      topRow.className = 'checkout-grid';
      topRow.innerHTML = `
        <label>Nama penerima<input name="recipientName" required maxlength="120" autocomplete="name" placeholder="Contoh: Adit Pratama"></label>
        <label>Nomor WhatsApp<input name="recipientPhone" required maxlength="32" inputmode="tel" autocomplete="tel" placeholder="Contoh: 0812 0000 0000"></label>
      `;
      recipientFields.append(topRow);

      const emailLabel = document.createElement('label');
      emailLabel.innerHTML = 'Email<input type="email" name="recipientEmail" required maxlength="160" autocomplete="email" placeholder="Contoh: nama@example.com"><span class="checkout-field-note">Informasi pesanan pratinjau tidak dikirim ke email sungguhan.</span>';
      recipientFields.append(emailLabel);

      const addrLabel = document.createElement('label');
      addrLabel.innerHTML = 'Alamat lengkap<textarea name="address" required maxlength="500" autocomplete="street-address" placeholder="Nama jalan, nomor rumah, RT/RW"></textarea>';
      recipientFields.append(addrLabel);

      const areaGrid = document.createElement('div');
      areaGrid.className = 'checkout-grid';
      areaGrid.innerHTML = `
        <label>Provinsi<input name="province" required maxlength="100"></label>
        <label>Kota / kabupaten<input name="city" required maxlength="100"></label>
        <label>Kecamatan<input name="district" required maxlength="100"></label>
        <label>Kode pos<input name="postalCode" required maxlength="10" inputmode="numeric" placeholder="53111"></label>
      `;
      recipientFields.append(areaGrid);

      const notesLabel = document.createElement('label');
      notesLabel.innerHTML = 'Catatan untuk kurir (opsional)<input name="notes" maxlength="250" placeholder="Contoh: warna pagar atau patokan rumah.">';
      recipientFields.append(notesLabel);

      form.append(recipientFields);

      form.elements.recipientName.value = state.recipientName;
      form.elements.recipientPhone.value = state.recipientPhone;
      form.elements.recipientEmail.value = state.recipientEmail;
      form.elements.address.value = state.address;
      form.elements.province.value = state.province;
      form.elements.city.value = state.city;
      form.elements.district.value = state.district;
      form.elements.postalCode.value = state.postalCode;
      form.elements.notes.value = state.notes;

      const shipFieldset = document.createElement('fieldset');
      const shipLegend = document.createElement('legend');
      shipLegend.textContent = 'Metode pengiriman';
      shipFieldset.append(shipLegend);

      const shipList = document.createElement('div');
      shipList.className = 'checkout-shipping-list';

      for (const opt of SHIPPING_OPTIONS) {
        const card = document.createElement('label');
        card.className = 'checkout-option-card checkout-shipping-card';
        const radio = document.createElement('input');
        radio.type = 'radio';
        radio.name = 'shippingMethod';
        radio.value = opt.id;
        radio.checked = state.shippingMethod === opt.id;

        const copy = document.createElement('span');
        copy.className = 'checkout-option-copy';
        const strong = document.createElement('strong');
        strong.textContent = opt.name;
        const small = document.createElement('span');
        small.textContent = opt.id === 'store-courier'
          ? `Untuk alamat dalam radius 10 km dari ${branchName}.`
          : opt.description;
        copy.append(strong, small);

        const price = document.createElement('span');
        price.className = 'checkout-option-price';
        price.textContent = opt.unknownCost ? 'Tarif belum diatur' : formatPrice(opt.cost);

        card.append(radio, copy, price);
        shipList.append(card);
      }

      shipFieldset.append(shipList);
      form.append(shipFieldset);

      const submitBtn = document.createElement('button');
      submitBtn.type = 'submit';
      submitBtn.className = 'button checkout-primary-btn';
      submitBtn.textContent = 'Lanjut ke pembayaran';
      form.append(submitBtn);

      const shipMeta = selectedShipping();
      const summaryEl = createOrderSummary({
        step: 'shipping',
        items: activeItems,
        totals: activeTotals,
        shippingCost: shipMeta.cost,
        shippingCostUnknown: shipMeta.unknownCost,
        promoCode: state.promoCode,
        promoMessage: state.promoMessage,
        createImage,
        formatPrice,
        onApplyPromo(code) {
          state.promoCode = code;
          state.promoMessage = code
            ? `Kode "${code}" tercatat pada pratinjau (validasi promo dilakukan backend).`
            : 'Belum ada kode yang diterapkan.';
          persistState(false);
          render();
        },
      });

      const syncShippingInputs = () => {
        state.recipientName = form.elements.recipientName.value.trim();
        state.recipientPhone = form.elements.recipientPhone.value.trim();
        state.recipientEmail = form.elements.recipientEmail.value.trim();
        state.address = form.elements.address.value.trim();
        state.province = form.elements.province.value.trim();
        state.city = form.elements.city.value.trim();
        state.district = form.elements.district.value.trim();
        state.postalCode = form.elements.postalCode.value.trim();
        state.notes = form.elements.notes.value.trim();
        const checkedShip = form.querySelector('input[name="shippingMethod"]:checked');
        if (checkedShip) state.shippingMethod = checkedShip.value;
      };

      form.addEventListener('change', event => {
        syncShippingInputs();
        persistState(false);
        if (event.target.name === 'shippingMethod') render();
      });

      form.addEventListener('input', () => {
        syncShippingInputs();
        persistState(false);
      });

      form.addEventListener('submit', event => {
        event.preventDefault();
        syncShippingInputs();
        const missing = [];
        if (!state.recipientName) missing.push('Nama penerima wajib diisi.');
        if (!state.recipientPhone) missing.push('Nomor WhatsApp wajib diisi.');
        if (!state.recipientEmail || !form.elements.recipientEmail.checkValidity()) missing.push('Alamat email yang valid wajib diisi.');
        if (!state.address) missing.push('Alamat lengkap wajib diisi.');
        if (!state.province || !state.city || !state.district) missing.push('Provinsi, kota/kabupaten, dan kecamatan wajib diisi.');
        if (!state.postalCode) missing.push('Kode pos wajib diisi.');

        if (missing.length > 0) {
          errorBox.innerHTML = '<ul>' + missing.map(msg => `<li>${esc(msg)}</li>`).join('') + '</ul>';
          errorBox.hidden = false;
          form.querySelector(':invalid, input:placeholder-shown')?.focus();
          return;
        }
        errorBox.hidden = true;
        state.step = 'payment';
        persistState(true);
        render();
        window.scrollTo({ top: 0, behavior: 'auto' });
      });

      layout.append(form, summaryEl);
      fragment.append(layout);
    } else if (state.step === 'payment') {
      const heading = document.createElement('div');
      heading.className = 'checkout-head';
      heading.innerHTML = '<h1>Pilih pembayaran</h1><p class="muted">Periksa ringkasan pesanan sebelum melanjutkan.</p>';
      fragment.append(heading);

      const layout = document.createElement('div');
      layout.className = 'checkout-layout';

      const leftCol = document.createElement('div');
      leftCol.className = 'checkout-payment-col';

      const recipientBox = document.createElement('section');
      recipientBox.className = 'checkout-recipient-box';

      const recTop = document.createElement('div');
      recTop.className = 'checkout-recipient-head';
      const recTitle = document.createElement('h2');
      recTitle.textContent = `Kirim ke ${state.recipientName || 'Penerima'}`;
      const editBtn = document.createElement('button');
      editBtn.type = 'button';
      editBtn.className = 'text-button';
      editBtn.textContent = 'Ubah';
      editBtn.addEventListener('click', () => {
        state.step = 'shipping';
        persistState(true);
        render();
      });
      recTop.append(recTitle, editBtn);

      const shipMeta = selectedShipping();
      const recAddr = document.createElement('p');
      recAddr.className = 'muted';
      recAddr.textContent = [state.address, state.district, state.city, state.province, state.postalCode].filter(Boolean).join(', ');
      const recMeta = document.createElement('p');
      recMeta.className = 'muted';
      recMeta.textContent = `${state.recipientPhone} · ${shipMeta.name}${shipMeta.unknownCost ? '' : ' — ' + formatPrice(shipMeta.cost)}`;

      recipientBox.append(recTop, recAddr, recMeta);
      leftCol.append(recipientBox);

      const payFieldset = document.createElement('fieldset');
      payFieldset.className = 'checkout-payment-fieldset';
      const payLegend = document.createElement('legend');
      payLegend.textContent = 'Metode pembayaran';
      payFieldset.append(payLegend);

      for (const opt of PAYMENT_OPTIONS) {
        const card = document.createElement('label');
        card.className = 'checkout-option-card checkout-payment-card';
        const radio = document.createElement('input');
        radio.type = 'radio';
        radio.name = 'paymentMethod';
        radio.value = opt.id;
        radio.checked = state.paymentMethod === opt.id;
        radio.addEventListener('change', () => {
          state.paymentMethod = opt.id;
          persistState(false);
          render();
        });

        const copy = document.createElement('span');
        copy.className = 'checkout-option-copy';
        const strong = document.createElement('strong');
        strong.textContent = opt.title;
        const small = document.createElement('span');
        small.textContent = opt.subtitle;
        copy.append(strong, small);

        const badge = document.createElement('span');
        badge.className = 'checkout-method-badge';
        badge.textContent = opt.badge;

        card.append(radio, copy, badge);
        payFieldset.append(card);
      }
      leftCol.append(payFieldset);

      const infoNote = document.createElement('div');
      infoNote.className = 'checkout-info-banner';
      infoNote.innerHTML = '<strong>Pembayaran di Planet Shoes</strong><p>Status pembayaran diperbarui setelah diverifikasi sistem. Mode pratinjau ini hanya menampilkan simulasi UI dan tidak memproses pembayaran nyata.</p>';
      leftCol.append(infoNote);

      const errorBox = document.createElement('div');
      errorBox.className = 'admin-errors';
      errorBox.setAttribute('role', 'alert');
      errorBox.hidden = true;
      leftCol.append(errorBox);

      const summaryEl = createOrderSummary({
        step: 'payment',
        items: activeItems,
        totals: activeTotals,
        shippingCost: shipMeta.cost,
        shippingCostUnknown: shipMeta.unknownCost,
        confirmedChecked: state.confirmedCheck,
        createImage,
        formatPrice,
        onConfirmChange(checked) {
          state.confirmedCheck = checked;
          persistState(false);
        },
        onSubmitPayment() {
          if (!state.confirmedCheck) {
            errorBox.textContent = 'Centang konfirmasi pemeriksaan alamat, produk, dan ukuran sebelum melanjutkan.';
            errorBox.hidden = false;
            container.querySelector('#checkout-confirm-checkbox')?.focus();
            return;
          }
          errorBox.hidden = true;
          state.orderCode = generateOrderCode();
          state.orderSnapshot = {
            items: activeItems.map(item => ({ ...item })),
            totals: { ...activeTotals },
            shipping: { ...shipMeta },
            payment: { ...selectedPayment() },
            recipient: {
              name: state.recipientName,
              phone: state.recipientPhone,
              address: [state.address, state.district, state.city, state.province, state.postalCode].filter(Boolean).join(', '),
            },
          };
          state.step = 'waiting';
          persistState(true);
          render();
          window.scrollTo({ top: 0, behavior: 'auto' });
        },
      });

      layout.append(leftCol, summaryEl);
      fragment.append(layout);
    } else if (state.step === 'waiting') {
      const snap = state.orderSnapshot;
      const payment = snap?.payment || selectedPayment();
      const shipping = snap?.shipping || selectedShipping();
      const grandTotal = (snap?.totals?.subtotal ?? activeTotals.subtotal) + (shipping.unknownCost ? 0 : shipping.cost);

      const card = document.createElement('section');
      card.className = 'checkout-status-card';

      card.innerHTML = `
        <div class="status-icon-circle" aria-hidden="true">⏱</div>
        <h1>Menunggu pembayaran</h1>
        <p class="muted">Pesanan contoh <strong>${esc(state.orderCode)}</strong> dibuat untuk pratinjau UI.<br>Tidak ada transaksi nyata yang dijalankan.</p>
        <div class="status-deadline-note">Contoh batas waktu pembayaran · Pratinjau UI</div>
      `;

      const vaCard = document.createElement('div');
      vaCard.className = 'status-box';
      vaCard.innerHTML = `
        <div class="status-box-head"><strong>${esc(payment.title)}</strong><span class="demo-badge">DEMO</span></div>
        <div class="va-box">
          <div><span class="va-label">Kode pembayaran contoh</span><strong class="va-number">${esc(payment.demoCode)}</strong></div>
          <button type="button" class="text-button" data-copy-va>Salin</button>
        </div>
        <div class="status-total-row"><span>Total pembayaran</span><strong>${esc(formatPrice(grandTotal))}</strong></div>
        <p class="muted status-subnote">Nomor pembayaran pada rancangan adalah contoh. Status hanya berubah pada backend saat integrasi pembayaran aktif.</p>
      `;

      vaCard.querySelector('[data-copy-va]')?.addEventListener('click', async () => {
        try { await navigator.clipboard?.writeText(payment.demoCode); } catch { /* Clipboard optional in HTTP preview */ }
        toast?.('Nomor pembayaran contoh disalin: ' + payment.demoCode);
      });

      const howCard = document.createElement('div');
      howCard.className = 'status-box';
      howCard.innerHTML = '<h2>Cara membayar (Pratinjau)</h2><ol class="status-steps">'
        + payment.instructions.map(stepText => `<li>${stepText}</li>`).join('')
        + '</ol>';

      const primaryBtn = document.createElement('button');
      primaryBtn.type = 'button';
      primaryBtn.className = 'button checkout-primary-btn status-main-cta';
      primaryBtn.textContent = 'Periksa status pembayaran (Simulasi)';
      primaryBtn.addEventListener('click', () => {
        state.step = 'confirmed';
        persistState(true);
        onDemoOrderConfirmed?.({ mode, orderCode: state.orderCode });
        render();
        window.scrollTo({ top: 0, behavior: 'auto' });
      });

      const backLink = document.createElement('a');
      backLink.className = 'text-link status-secondary-link';
      backLink.href = '/katalog';
      backLink.textContent = 'Kembali ke katalog';

      card.append(vaCard, howCard, primaryBtn, backLink);
      fragment.append(card);
    } else if (state.step === 'confirmed') {
      const snap = state.orderSnapshot;
      const shipping = snap?.shipping || selectedShipping();
      const grandTotal = (snap?.totals?.subtotal ?? activeTotals.subtotal) + (shipping.unknownCost ? 0 : shipping.cost);
      const displayName = (snap?.recipient?.name || state.recipientName || 'Pelanggan').split(' ')[0];

      const card = document.createElement('section');
      card.className = 'checkout-status-card';

      card.innerHTML = `
        <div class="status-icon-circle is-success" aria-hidden="true">✓</div>
        <span class="sim-success-badge">SIMULASI BERHASIL</span>
        <h1>Pembayaran diterima (Simulasi)</h1>
        <p class="muted">Terima kasih, ${esc(displayName)}. Berikut ringkasan pesanan contoh.<br>Ini adalah tampilan simulasi UI setelah verifikasi.</p>
      `;

      const summaryBox = document.createElement('div');
      summaryBox.className = 'status-box status-order-box';

      const orderHead = document.createElement('div');
      orderHead.className = 'status-box-head';
      orderHead.innerHTML = `<strong>${esc(state.orderCode)}</strong><span class="sim-success-badge">Diproses (Simulasi)</span>`;
      summaryBox.append(orderHead);

      const itemList = document.createElement('ul');
      itemList.className = 'checkout-summary-items';
      for (const line of activeItems) {
        const li = document.createElement('li');
        li.className = 'checkout-summary-item';
        const thumb = document.createElement('div');
        thumb.className = 'checkout-summary-thumb';
        const img = typeof createImage === 'function' ? createImage(line) : null;
        if (img) thumb.append(img);
        const meta = document.createElement('div');
        meta.className = 'checkout-summary-meta';
        const sLabel = line.size === 'One size' ? 'One size' : `EU ${line.size}`;
        const lineNameStrong = document.createElement('strong');
        lineNameStrong.textContent = line.name;
        const lineMetaSpan = document.createElement('span');
        lineMetaSpan.textContent = [sLabel, line.color, `${line.quantity} item`].filter(Boolean).join(' · ');
        meta.append(lineNameStrong, lineMetaSpan);
        const priceEl = document.createElement('span');
        priceEl.className = 'checkout-summary-price';
        priceEl.textContent = formatPrice(line.price * line.quantity);
        li.append(thumb, meta, priceEl);
        itemList.append(li);
      }
      summaryBox.append(itemList);

      const totalBlock = document.createElement('div');
      totalBlock.className = 'status-confirmed-totals';
      totalBlock.innerHTML = `
        <div class="status-total-row"><span>Total dibayar (Simulasi)</span><strong>${esc(formatPrice(grandTotal))}</strong></div>
        <p class="muted status-subnote">Alamat: ${esc(snap?.recipient?.address || state.address || 'Alamat pratinjau')}<br>${esc(shipping.name)}${shipping.description ? ' · ' + esc(shipping.description) : ''}</p>
      `;
      summaryBox.append(totalBlock);

      const actionRow = document.createElement('div');
      actionRow.className = 'status-actions';

      const shopBtn = document.createElement('a');
      shopBtn.className = 'button checkout-primary-btn';
      shopBtn.href = '/katalog';
      shopBtn.textContent = 'Lanjut belanja';

      const resetBtn = document.createElement('button');
      resetBtn.type = 'button';
      resetBtn.className = 'button checkout-secondary-btn';
      resetBtn.textContent = 'Reset pratinjau belanja';
      resetBtn.addEventListener('click', () => {
        onResetDemo?.();
        toast?.('Data pratinjau keranjang dan checkout telah direset.');
        location.assign('/katalog');
      });

      actionRow.append(shopBtn, resetBtn);

      const footerNote = document.createElement('p');
      footerNote.className = 'muted status-subnote';
      footerNote.textContent = 'Tidak ada email atau pesanan sungguhan yang dibuat.';

      card.append(summaryBox, actionRow, footerNote);
      fragment.append(card);
    }

    container.replaceChildren(fragment);
  }

  window.addEventListener('popstate', event => {
    const stepFromUrl = new URLSearchParams(location.search).get('step');
    const targetStep = event.state?.step || stepFromUrl;
    if (targetStep && ['shipping', 'payment', 'waiting', 'confirmed'].includes(targetStep)) {
      state.step = targetStep;
      render();
    }
  });

  render();
}
