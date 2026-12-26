import { createOrderSummary } from './OrderSummary.js';
import { getBranch, readPreferredBranch } from '../../branch.js';

function defaultFormatPrice(value) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

function esc(value) {
  return String(value ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
}

function renderStepper(activeStep) {
  const nav = document.createElement('nav');
  nav.className = 'checkout-stepper';
  nav.setAttribute('aria-label', 'Tahapan checkout');

  const steps = [
    { num: '1', label: 'Keranjang', href: '/keranjang', state: 'done' },
    { num: '2', label: 'Pengiriman', state: activeStep === 'shipping' ? 'active' : 'done' },
    { num: '3', label: 'Pembayaran', state: activeStep === 'payment' ? 'active' : 'idle' },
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
 * Reusable Frontend Checkout Flow presentation component (data-source & payment-provider independent).
 * Receives genuine shippingOptions, paymentOptions, items, and onSubmitOrder handler from the integrating application.
 */
export function renderCheckoutFlow(container, initialData = {}, options = {}) {
  if (!container) return;

  const {
    createImage = null,
    formatPrice = defaultFormatPrice,
    branchName = getBranch(readPreferredBranch()).name,
    mode = 'cart',
    items = initialData.items || [],
    totals = initialData.totals || { quantity: 0, retail: 0, subtotal: 0, discount: 0 },
    shippingOptions = initialData.shippingOptions || [],
    paymentOptions = initialData.paymentOptions || [],
    initialState = {},
    onStateChange = null,
    onApplyPromo = null,
    onSubmitOrder = null,
  } = options;

  let state = {
    step: initialState.step === 'payment' ? 'payment' : 'shipping',
    recipientName: initialState.recipientName || '',
    recipientPhone: initialState.recipientPhone || '',
    recipientEmail: initialState.recipientEmail || '',
    address: initialState.address || '',
    province: initialState.province || '',
    city: initialState.city || '',
    district: initialState.district || '',
    postalCode: initialState.postalCode || '',
    notes: initialState.notes || '',
    shippingMethod: initialState.shippingMethod || shippingOptions[0]?.id || '',
    paymentMethod: initialState.paymentMethod || paymentOptions[0]?.id || '',
    promoCode: initialState.promoCode || '',
    promoMessage: initialState.promoMessage || 'Belum ada kode yang diterapkan.',
    promoAppliedDiscount: Number(initialState.promoAppliedDiscount) || 0,
    confirmedCheck: Boolean(initialState.confirmedCheck),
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
    return shippingOptions.find(opt => opt.id === state.shippingMethod) || shippingOptions[0] || {
      id: '',
      name: 'Pengiriman standar',
      description: 'Ongkos kirim dihitung oleh layanan backend.',
      cost: 0,
      unknownCost: true,
    };
  }

  function selectedPayment() {
    return paymentOptions.find(opt => opt.id === state.paymentMethod) || paymentOptions[0] || null;
  }

  function render() {
    if (!items.length) {
      container.innerHTML = '';
      const empty = document.createElement('div');
      empty.className = 'cart-empty';
      empty.innerHTML = '<h1>Belum ada produk di checkout</h1><p>Pilih produk dan ukuran terlebih dahulu sebelum melanjutkan ke checkout.</p><a class="button cart-empty-cta" href="/katalog">Jelajahi katalog</a>';
      container.replaceChildren(empty);
      return;
    }

    const fragment = document.createDocumentFragment();
    fragment.append(renderStepper(state.step));

    const crumbs = document.createElement('nav');
    crumbs.className = 'breadcrumbs';
    crumbs.setAttribute('aria-label', 'Breadcrumb');
    crumbs.innerHTML = state.step === 'payment'
      ? '<a href="/">Beranda</a><span>/</span><a href="/checkout">Checkout</a><span>/</span><span aria-current="page">Pembayaran</span>'
      : '<a href="/">Beranda</a><span>/</span><a href="/keranjang">Keranjang</a><span>/</span><span aria-current="page">Checkout</span>';
    fragment.append(crumbs);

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
        ? `Beli Sekarang · Cabang referensi: ${branchName}`
        : `Guest checkout (tanpa perlu membuat akun) · Cabang referensi: ${branchName}`;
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
        <label>Nama penerima<input name="recipientName" required maxlength="120" autocomplete="name"></label>
        <label>Nomor WhatsApp<input name="recipientPhone" required maxlength="32" inputmode="tel" autocomplete="tel"></label>
      `;
      recipientFields.append(topRow);

      const emailLabel = document.createElement('label');
      emailLabel.innerHTML = 'Email<input type="email" name="recipientEmail" required maxlength="160" autocomplete="email">';
      recipientFields.append(emailLabel);

      const addrLabel = document.createElement('label');
      addrLabel.innerHTML = 'Alamat lengkap<textarea name="address" required maxlength="500" autocomplete="street-address"></textarea>';
      recipientFields.append(addrLabel);

      const areaGrid = document.createElement('div');
      areaGrid.className = 'checkout-grid';
      areaGrid.innerHTML = `
        <label>Provinsi<input name="province" required maxlength="100"></label>
        <label>Kota / kabupaten<input name="city" required maxlength="100"></label>
        <label>Kecamatan<input name="district" required maxlength="100"></label>
        <label>Kode pos<input name="postalCode" required maxlength="10" inputmode="numeric"></label>
      `;
      recipientFields.append(areaGrid);

      const notesLabel = document.createElement('label');
      notesLabel.innerHTML = 'Catatan untuk kurir (opsional)<input name="notes" maxlength="250">';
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

      if (shippingOptions.length > 0) {
        for (const opt of shippingOptions) {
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
          small.textContent = opt.description || '';
          copy.append(strong, small);

          const price = document.createElement('span');
          price.className = 'checkout-option-price';
          price.textContent = opt.unknownCost ? 'Tarif belum diatur' : formatPrice(opt.cost);

          card.append(radio, copy, price);
          shipList.append(card);
        }
      } else {
        const emptyShip = document.createElement('p');
        emptyShip.className = 'muted';
        emptyShip.textContent = 'Tarif pengiriman dihitung oleh backend setelah alamat dilengkapi.';
        shipList.append(emptyShip);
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
        items,
        totals,
        shippingCost: shipMeta.cost,
        shippingCostUnknown: shipMeta.unknownCost,
        promoCode: state.promoCode,
        promoMessage: state.promoMessage,
        promoAppliedDiscount: state.promoAppliedDiscount,
        createImage,
        formatPrice,
        async onApplyPromo(code) {
          state.promoCode = code;
          if (typeof onApplyPromo === 'function') {
            const result = await onApplyPromo(code, state);
            if (result && typeof result === 'object') {
              state.promoMessage = result.message || state.promoMessage;
              state.promoAppliedDiscount = Number(result.discount) || 0;
            }
          } else {
            state.promoMessage = code ? `Kode "${code}" menunggu verifikasi backend.` : 'Belum ada kode yang diterapkan.';
          }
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

      if (paymentOptions.length > 0) {
        for (const opt of paymentOptions) {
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
          small.textContent = opt.subtitle || '';
          copy.append(strong, small);

          const badge = document.createElement('span');
          badge.className = 'checkout-method-badge';
          badge.textContent = opt.badge || '';

          card.append(radio, copy, badge);
          payFieldset.append(card);
        }
      } else {
        const emptyPay = document.createElement('p');
        emptyPay.className = 'muted';
        emptyPay.textContent = 'Metode pembayaran tersedia setelah integrasi gateway backend aktif.';
        payFieldset.append(emptyPay);
      }
      leftCol.append(payFieldset);

      const errorBox = document.createElement('div');
      errorBox.className = 'admin-errors';
      errorBox.setAttribute('role', 'alert');
      errorBox.hidden = true;
      leftCol.append(errorBox);

      const summaryEl = createOrderSummary({
        step: 'payment',
        items,
        totals,
        shippingCost: shipMeta.cost,
        shippingCostUnknown: shipMeta.unknownCost,
        promoAppliedDiscount: state.promoAppliedDiscount,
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
          if (typeof onSubmitOrder !== 'function') {
            errorBox.textContent = 'Pengiriman pesanan memerlukan koneksi ke endpoint backend checkout.';
            errorBox.hidden = false;
            return;
          }
          errorBox.hidden = true;
          onSubmitOrder({
            mode,
            items: items.map(item => ({ ...item })),
            totals: { ...totals },
            shipping: { ...shipMeta },
            payment: selectedPayment(),
            recipient: {
              name: state.recipientName,
              phone: state.recipientPhone,
              email: state.recipientEmail,
              address: state.address,
              province: state.province,
              city: state.city,
              district: state.district,
              postalCode: state.postalCode,
              notes: state.notes,
            },
            promoCode: state.promoCode,
          });
        },
      });

      layout.append(leftCol, summaryEl);
      fragment.append(layout);
    }

    container.replaceChildren(fragment);
  }

  window.addEventListener('popstate', event => {
    const stepFromUrl = new URLSearchParams(location.search).get('step');
    const targetStep = event.state?.step || stepFromUrl;
    if (targetStep === 'shipping' || targetStep === 'payment') {
      state.step = targetStep;
      render();
    }
  });

  render();
}
