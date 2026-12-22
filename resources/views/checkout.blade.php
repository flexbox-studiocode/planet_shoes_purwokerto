<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="checkout" class="customer-section-one">@include('partials.header')
@include('partials.checkoutshippingstep')
@php
  $selectedSavedId = old('saved_address_id', $selectedSavedAddressId);
  $hasSavedSelection = $selectedSavedId !== null && $selectedSavedId !== '';
  $addressEndpoints = [
      'provinces' => route('regions.provinces'),
      'regencies' => route('regions.regencies'),
      'districts' => route('regions.districts'),
      'villages' => route('regions.villages'),
  ];
@endphp
<main id="main" class="wrap inner-page checkout-page section-one-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><a href="{{ route('cart') }}">Keranjang</a><span>/</span><span>Checkout</span></nav>
  <div class="page-heading"><div><h1>Alamat &amp; pengiriman</h1><p class="muted">Isi data penerima agar pesanan sampai ke alamat yang benar.</p></div></div>
  @if($errors->any())
    <div class="cart-reminder" role="alert"><strong>Periksa kembali pesananmu</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul><a class="text-link" href="{{ route('cart') }}">Periksa keranjang</a></div>
  @endif
  <div class="checkout-layout section-one-checkout-grid">
    <form method="post" action="{{ route('checkout.store') }}" class="checkout-form section-one-fields" id="checkout-form" data-has-old-address="{{ old('address') !== null ? '1' : '0' }}" data-region-endpoints='@json($addressEndpoints)'>
      @csrf
      <input type="hidden" name="checkout_token" value="{{ $checkoutToken }}">
      @auth('customer')
        <p class="checkout-mode-banner">Masuk sebagai <strong>{{ auth('customer')->user()->name }}</strong> · <a href="/akun#alamat" class="text-link">Alamat tersimpan</a></p>
        @if ($savedAddresses->isNotEmpty())
          <fieldset class="checkout-address-selector" data-saved-address-selector>
            <legend>Gunakan alamat tersimpan</legend>
            <p class="checkout-field-note">Pilih alamat tersimpan untuk mengisi otomatis formulir di bawah.</p>
            <div class="checkout-address-cards" role="radiogroup" aria-label="Pilih alamat pengiriman">
              @foreach ($savedAddresses as $savedAddress)
                @php $isSelected = (string) $selectedSavedId === (string) $savedAddress->id; @endphp
                <label class="checkout-address-card{{ $isSelected ? ' is-selected' : '' }}" data-address-card="{{ $savedAddress->id }}">
                  <input type="radio" name="saved_address_id" value="{{ $savedAddress->id }}" @checked($isSelected)
                    data-recipient-name="{{ $savedAddress->recipient_name }}"
                    data-recipient-phone="{{ $savedAddress->recipient_phone }}"
                    data-address="{{ $savedAddress->address }}"
                    data-province-id="{{ $savedAddress->province_id }}"
                    data-province="{{ $savedAddress->province?->name }}"
                    data-regency-id="{{ $savedAddress->regency_id }}"
                    data-city="{{ $savedAddress->regency?->name }}"
                    data-district-id="{{ $savedAddress->district_id }}"
                    data-district="{{ $savedAddress->district?->name }}"
                    data-village-id="{{ $savedAddress->village_id }}"
                    data-village="{{ $savedAddress->village?->name }}"
                    data-postal-code="{{ $savedAddress->postal_code }}"
                    aria-label="Gunakan alamat {{ $savedAddress->label }}"
                  >
                  <span class="checkout-address-card-head">
                    <strong class="checkout-address-card-label">{{ $savedAddress->label }}</strong>
                    @if ($savedAddress->is_primary)
                      <span class="checkout-address-badge">Utama</span>
                    @endif
                  </span>
                  <span class="checkout-address-card-recipient">{{ $savedAddress->recipient_name }} · {{ $savedAddress->recipient_phone }}</span>
                  <span class="checkout-address-card-line">{{ $savedAddress->address }}, {{ collect([$savedAddress->village?->name, $savedAddress->district?->name, $savedAddress->regency?->name, $savedAddress->province?->name, $savedAddress->postal_code])->filter()->implode(', ') }}</span>
                </label>
              @endforeach
              <label class="checkout-address-card checkout-address-card-other{{ $hasSavedSelection ? '' : ' is-selected' }}" data-address-card="other">
                <input type="radio" name="saved_address_id" value="" @checked(! $hasSavedSelection) aria-label="Gunakan alamat lain">
                <span class="checkout-address-card-head">
                  <strong class="checkout-address-card-label">Gunakan alamat lain</strong>
                </span>
                <span class="checkout-address-card-line">Isi alamat baru secara manual di bawah tanpa mengubah alamat tersimpan.</span>
              </label>
            </div>
          </fieldset>
        @endif
      @else
        <p class="checkout-mode-banner">Belanja sebagai tamu. <a class="text-link" href="{{ route('checkout.login') }}">Masuk untuk checkout dengan akun</a></p>
      @endauth
      <fieldset class="section-one-address-fields"><legend class="sr-only">Informasi penerima</legend>
        <div class="checkout-grid">
          <label>Nama penerima<input name="recipient_name" value="{{ old('recipient_name', $prefill['recipient_name'] ?? auth('customer')->user()?->name) }}" required maxlength="255" autocomplete="name"></label>
          <label>Nomor WhatsApp<input name="recipient_phone" value="{{ old('recipient_phone', $prefill['recipient_phone'] ?? auth('customer')->user()?->phone) }}" required maxlength="32" inputmode="tel" autocomplete="tel"></label>
        </div>
        @auth('customer')
          <label>Email akun<input type="email" value="{{ auth('customer')->user()->email }}" readonly><span class="checkout-field-note">Email terdaftar pada akunmu.</span></label>
        @endauth
        <label>Alamat lengkap<textarea name="address" required maxlength="500" autocomplete="street-address">{{ old('address', $prefill['address'] ?? '') }}</textarea></label>
        <div class="checkout-grid">
          <label>Provinsi
            <select name="province" required data-region-select="province" data-region-endpoint="provinces" data-region-placeholder="Pilih provinsi">
              <option value="">Pilih provinsi</option>
              @if (!empty($prefill['province']))
                <option value="{{ $prefill['province'] }}" selected>{{ $prefill['province'] }}</option>
              @endif
            </select>
          </label>
          <label>Kota/Kabupaten
            <select name="city" required data-region-select="city" data-region-endpoint="regencies" data-region-param="province_id" data-region-placeholder="Pilih kabupaten/kota" disabled>
              <option value="">Pilih kabupaten/kota</option>
            </select>
          </label>
          <label>Kecamatan
            <select name="district" required data-region-select="district" data-region-endpoint="districts" data-region-param="regency_id" data-region-placeholder="Pilih kecamatan" disabled>
              <option value="">Pilih kecamatan</option>
            </select>
          </label>
          <label>Desa/Kelurahan
            <select name="village" required data-region-select="village" data-region-endpoint="villages" data-region-param="district_id" data-region-placeholder="Pilih desa/kelurahan" disabled>
              <option value="">Pilih desa/kelurahan</option>
            </select>
          </label>
          <label>Kode pos<input name="postal_code" value="{{ old('postal_code', $prefill['postal_code'] ?? '') }}" maxlength="10" inputmode="numeric" autocomplete="postal-code"></label>
        </div>
        <label>Catatan untuk kurir (opsional)<textarea name="notes" maxlength="500">{{ old('notes') }}</textarea><span class="checkout-field-note">Contoh: warna pagar atau patokan rumah.</span></label>
      </fieldset>
      <fieldset class="section-one-shipping"><legend>Metode pengiriman</legend>
        <input type="hidden" name="shipping_service" value="">
        <input type="hidden" name="shipping_provider" value="">
        <button class="button section-one-outline" type="button" id="calculate-shipping">Hitung ongkir</button>
        <p id="shipping-message" role="status" aria-live="polite"></p>
        <div id="shipping-rates" class="checkout-shipping-list">
          @foreach($shippingRates as $rate)
            <label class="checkout-option-card checkout-shipping-card"><input type="radio" name="shipping_service" value="{{ $rate['service'] }}" data-cost="{{ $rate['cost_cents'] }}" data-provider="{{ $rate['provider'] ?? '' }}" @checked(old('shipping_service') === $rate['service'] && !empty($shippingRates))><span class="checkout-option-copy"><strong>{{ $rate['label'] }}</strong><span>{{ $rate['etd'] }} @if($rate['is_mock'])(MOCK DEVELOPMENT)@endif</span></span><strong class="checkout-option-price">{{ \App\Support\Money::rupiah($rate['cost_cents']) }}</strong></label>
          @endforeach
        </div>
      </fieldset>
      <label class="checkout-confirm-check policy-check"><input name="terms" type="checkbox" value="1" @checked(old('terms')) required><span>Saya menyetujui <a href="/syarat-dan-ketentuan" target="_blank" rel="noopener">Syarat dan Ketentuan</a> dan telah membaca <a href="/kebijakan-privasi" target="_blank" rel="noopener">Kebijakan Privasi</a>, <a href="/kebijakan-pengiriman" target="_blank" rel="noopener">Pengiriman</a>, serta <a href="/kebijakan-retur" target="_blank" rel="noopener">Retur dan Refund</a>.</span></label>
      <button class="button checkout-primary-btn" type="submit" @disabled($cartTotals['lines']->isEmpty())>Lanjut ke pembayaran</button>
    </form>
    <aside class="cart-summary section-one-checkout-summary">
      <h2>Pesananmu</h2>
      <ul class="checkout-summary-items">@foreach($cartTotals['lines'] as $line)
        <li class="checkout-summary-item">
          <div class="checkout-summary-thumb">@if($line['variant']->product->primary_image)<img src="{{ $line['variant']->product->storefront_thumbnail }}" class="is-loaded" alt="">@endif</div>
          <div class="checkout-summary-meta"><strong>{{ $line['product_name'] }}</strong><span>{{ collect([$line['size'], $line['color'], $line['item']->quantity . ' item'])->filter(fn ($part) => filled($part))->implode(' · ') }}</span></div>
          <strong class="checkout-summary-price">{{ \App\Support\Money::rupiah($line['line_total_cents']) }}</strong>
        </li>
      @endforeach</ul>
      <div class="checkout-promo-box"><label for="promotion-code" class="checkout-promo-title">Kode voucher</label><div class="checkout-promo-row"><input id="promotion-code" form="checkout-form" name="promotion_code" value="{{ old('promotion_code') }}" maxlength="64" placeholder="Masukkan kode voucher"><button type="button" id="apply-promotion" class="button">Terapkan</button></div><p class="checkout-promo-hint muted" id="promotion-message" role="status" aria-live="polite">Belum ada kode yang diterapkan.</p></div>
      <dl>
        <div><dt>Harga retail ({{ $cartTotals['quantity'] }} item)</dt><dd>{{ \App\Support\Money::rupiah($cartTotals['retail_cents']) }}</dd></div>
        <div class="cart-discount"><dt>Diskon produk</dt><dd>−{{ \App\Support\Money::rupiah($cartTotals['discount_cents']) }}</dd></div>
        <div><dt>Subtotal</dt><dd>{{ \App\Support\Money::rupiah($cartTotals['subtotal_cents']) }}</dd></div>
        <div><dt>Pengiriman</dt><dd id="checkout-shipping-total">Hitung ongkir</dd></div>
        <div class="cart-discount"><dt>Diskon voucher</dt><dd id="checkout-voucher-total">−Rp 0</dd></div>
        <div class="cart-grand"><dt>Total</dt><dd id="checkout-estimate" data-subtotal="{{ $cartTotals['subtotal_cents'] }}" data-discount="{{ $cartTotals['discount_cents'] }}">{{ \App\Support\Money::rupiah($cartTotals['subtotal_cents']) }}</dd></div>
      </dl>
      <p class="muted">Ongkir dan voucher dihitung ulang server saat membuat pesanan.</p>
    </aside>
  </div>
</main>@include('partials.footer')@include('partials.dialogs')
<script>
(async () => {
  const form = document.getElementById('checkout-form');
  const button = document.getElementById('calculate-shipping');
  const message = document.getElementById('shipping-message');
  const rates = document.getElementById('shipping-rates');
  const submit = form.querySelector('[type=submit]');
  const estimate = document.getElementById('checkout-estimate');
  const csrfMeta = document.querySelector('meta[name="csrf-token"]');
  const csrfToken = csrfMeta?.getAttribute('content') || form.querySelector('[name=_token]')?.value || '';
  const currency = value => 'Rp ' + new Intl.NumberFormat('id-ID').format(value / 100);
  const promotionInput = document.getElementById('promotion-code');
  const promotionButton = document.getElementById('apply-promotion');
  const promotionMessage = document.getElementById('promotion-message');
  let voucherDiscount = 0;
  let voucherRequest = 0;

  // Subtotal/discount are rendered server-side (data attributes) and used only
  // for the client-side estimate. The real total is always recalculated on the
  // server when the order is placed.
  const cartTotals = {
    subtotal: Number(estimate?.dataset.subtotal || 0),
    discount: Number(estimate?.dataset.discount || 0),
  };

  // Single source of truth for the selected shipping option. The server only
  // trusts its own cached rate (matched by `service`); the hidden inputs carry
  // the selection for form submission. {service, provider, costCents}
  let selectedOption = null;

  function persistSelection() {
    const svc = form.querySelector('input[type="hidden"][name="shipping_service"]');
    const prov = form.querySelector('input[type="hidden"][name="shipping_provider"]');
    if (svc) svc.value = selectedOption?.service ?? '';
    if (prov) prov.value = selectedOption?.provider ?? '';
  }

  function updateTotal() {
    const cost = selectedOption?.costCents ?? 0;
    document.getElementById('checkout-shipping-total').textContent =
      selectedOption ? currency(cost) : 'Hitung ongkir';
    document.getElementById('checkout-voucher-total').textContent = '−' + currency(voucherDiscount);
    estimate.textContent = currency(Number(estimate.dataset.subtotal) + cost - voucherDiscount);
    submit.disabled = !selectedOption;
  }

  function selectOption(option) {
    selectedOption = option;
    persistSelection();
    updateTotal();
  }

  function clearSelection() {
    selectedOption = null;
    persistSelection();
    updateTotal();
  }

  // Read the selection state from a (possibly server-rendered) checked radio.
  function selectFromRadio(radio) {
    if (! radio || ! radio.checked) return clearSelection();
    selectOption({
      service: radio.value,
      provider: radio.dataset.provider || radio.dataset.courier || '',
      costCents: Number(radio.dataset.cost || 0),
    });
  }

  promotionInput.addEventListener('input', () => {
    voucherRequest += 1;
    voucherDiscount = 0;
    promotionButton.disabled = false;
    promotionMessage.textContent = 'Belum ada kode yang diterapkan.';
    updateTotal();
  });

  promotionButton.addEventListener('click', async () => {
    const code = promotionInput.value.trim();
    if (!code) { promotionInput.focus(); return; }
    const sequence = ++voucherRequest;
    voucherDiscount = 0;
    updateTotal();
    promotionButton.disabled = true;
    promotionMessage.textContent = 'Memeriksa kode voucher…';
    try {
      const response = await fetch(@json(route('checkout.promotion-quote')), {
        method: 'POST', credentials: 'same-origin',
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken},
        body: JSON.stringify({code}),
      });
      const result = await response.json();
      if (sequence !== voucherRequest) return;
      if (!response.ok) throw new Error(result.message || 'Kode voucher tidak tersedia.');
      voucherDiscount = Number(result.discount_cents) || 0;
      promotionMessage.textContent = 'Kode voucher diterapkan. Total diperiksa ulang saat checkout.';
    } catch (error) {
      if (sequence === voucherRequest) promotionMessage.textContent = error.message;
    } finally {
      if (sequence === voucherRequest) {
        promotionButton.disabled = false;
        updateTotal();
      }
    }
  });

  function invalidateRates() {
    rates.replaceChildren();
    clearSelection();
    message.textContent = 'Alamat berubah. Hitung ulang ongkir.';
  }

  // ---- Cascading region dropdowns (checkout manual address) ----
  let regionEndpoints = {};
  try { regionEndpoints = JSON.parse(form.dataset.regionEndpoints || '{}'); } catch { regionEndpoints = {}; }
  const regionSelects = {
    province: form.querySelector('[data-region-select="province"]'),
    city: form.querySelector('[data-region-select="city"]'),
    district: form.querySelector('[data-region-select="district"]'),
    village: form.querySelector('[data-region-select="village"]'),
  };
  const regionItems = { province: [], city: [], district: [], village: [] };
  const regionOrder = ['province', 'city', 'district', 'village'];

  function regionPlaceholder(name) {
    return regionSelects[name]?.dataset.regionPlaceholder || 'Pilih';
  }

  function setRegionMessage(name, text) {
    const select = regionSelects[name];
    if (!select) return;
    select.innerHTML = '';
    const option = document.createElement('option');
    option.value = '';
    option.textContent = text;
    select.append(option);
    select.disabled = true;
  }

  function resetRegionFrom(name) {
    const start = regionOrder.indexOf(name);
    for (let i = start; i < regionOrder.length; i += 1) {
      const level = regionOrder[i];
      regionItems[level] = [];
      const text = i === start ? regionPlaceholder(level) : 'Pilih induk wilayah terlebih dahulu';
      setRegionMessage(level, text);
    }
  }

  function renderRegionOptions(name, selectedValue = '') {
    const select = regionSelects[name];
    if (!select) return;
    const items = regionItems[name];
    select.innerHTML = '';
    const empty = document.createElement('option');
    empty.value = '';
    empty.textContent = items.length ? regionPlaceholder(name) : 'Data tidak tersedia';
    select.append(empty);
    for (const item of items) {
      const option = document.createElement('option');
      option.value = item.name;
      option.textContent = item.name;
      if (item.postal_code) option.dataset.postalCode = item.postal_code;
      select.append(option);
    }
    select.disabled = items.length === 0;
    if (selectedValue && items.some(item => item.name === selectedValue)) select.value = selectedValue;
  }

  async function loadRegion(name, parentId = null, selectedName = '') {
    const select = regionSelects[name];
    if (!select) return;
    const endpoint = regionEndpoints[select.dataset.regionEndpoint];
    if (!endpoint) return;
    setRegionMessage(name, 'Memuat…');
    try {
      const url = parentId ? `${endpoint}?${select.dataset.regionParam}=${encodeURIComponent(parentId)}` : endpoint;
      const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (!response.ok) throw new Error('Gagal memuat data wilayah.');
      const payload = await response.json();
      regionItems[name] = Array.isArray(payload?.data) ? payload.data : [];
      renderRegionOptions(name, selectedName);
    } catch (error) {
      setRegionMessage(name, 'Gagal memuat data');
    }
  }

  function findRegionByName(name, value) {
    return regionItems[name].find(item => item.name === value);
  }

  let provincesLoaded = false;
  async function ensureProvinces(force = false) {
    if (provincesLoaded && !force) return;
    const provinceSelect = regionSelects.province;
    if (!provinceSelect) return;
    const endpoint = regionEndpoints[provinceSelect.dataset.regionEndpoint];
    if (!endpoint) return;
    const current = provinceSelect.value;
    try {
      const response = await fetch(endpoint, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (!response.ok) throw new Error('Gagal memuat provinsi.');
      const payload = await response.json();
      regionItems.province = Array.isArray(payload?.data) ? payload.data : [];
      renderRegionOptions('province', current);
      provincesLoaded = true;
    } catch (error) {
      // Leave the server-rendered option so the user can retry.
    }
  }

  async function loadRegionChain(provinceName, cityName, districtName, villageName) {
    resetRegionFrom('city');
    if (!provinceName) return;
    await ensureProvinces();
    regionSelects.province.value = provinceName;
    const province = findRegionByName('province', provinceName);
    if (province) {
      await loadRegion('city', province.id, cityName || '');
      const city = cityName ? findRegionByName('city', cityName) : null;
      if (city) {
        await loadRegion('district', city.id, districtName || '');
        const district = districtName ? findRegionByName('district', districtName) : null;
        if (district) {
          await loadRegion('village', district.id, villageName || '');
        }
      }
    }
  }

  regionSelects.province?.addEventListener('change', async () => {
    resetRegionFrom('city');
    await ensureProvinces();
    const province = findRegionByName('province', regionSelects.province.value);
    if (province) await loadRegion('city', province.id);
    invalidateRates();
  });
  regionSelects.city?.addEventListener('change', async () => {
    resetRegionFrom('district');
    const city = findRegionByName('city', regionSelects.city.value);
    if (city) await loadRegion('district', city.id);
    invalidateRates();
  });
  regionSelects.district?.addEventListener('change', async () => {
    resetRegionFrom('village');
    const district = findRegionByName('district', regionSelects.district.value);
    if (district) await loadRegion('village', district.id);
    invalidateRates();
  });
  regionSelects.village?.addEventListener('change', () => {
    const option = regionSelects.village.selectedOptions[0];
    const postal = option?.dataset.postalCode;
    const postalInput = form.elements.namedItem('postal_code');
    if (postal && postalInput) postalInput.value = postal;
    invalidateRates();
  });

  // ---- Saved address cards ----
  const savedAddressCards = [...form.querySelectorAll('[data-address-card]')];
  function markSelectedCard(radio) {
    savedAddressCards.forEach(card => card.classList.toggle('is-selected', card.querySelector('input') === radio));
  }

  async function applySavedAddress(option) {
    const assign = (name, value) => {
      const field = form.elements.namedItem(name);
      if (field && value !== undefined && value !== null) field.value = value;
    };
    assign('recipient_name', option.dataset.recipientName);
    assign('recipient_phone', option.dataset.recipientPhone);
    assign('address', option.dataset.address);
    assign('postal_code', option.dataset.postalCode);

    // Reset and reload the region chain from this saved address.
    resetRegionFrom('city');
    const provinceName = option.dataset.province || '';
    if (provinceName) {
      regionSelects.province.value = provinceName;
      await loadRegionChain(provinceName, option.dataset.city || '', option.dataset.district || '', option.dataset.village || '');
    }
    invalidateRates();
  }

  async function clearManualFields() {
    const assign = (name, value) => {
      const field = form.elements.namedItem(name);
      if (field) field.value = value;
    };
    assign('recipient_name', '');
    assign('recipient_phone', '');
    assign('address', '');
    assign('postal_code', '');
    resetRegionFrom('province');
    await ensureProvinces(true);
    invalidateRates();
  }

  savedAddressCards.forEach(card => {
    const radio = card.querySelector('input[type=radio]');
    radio?.addEventListener('change', async () => {
      if (!radio.checked) return;
      markSelectedCard(radio);
      if (radio.value === '') {
        clearManualFields();
        return;
      }
      await applySavedAddress(radio);
    });
  });

  // Radio inputs (server-rendered rates or the tiered UI instant card) share the
  // name shipping_service with the hidden carrier input; a checked radio wins at
  // submit time, and hidden carries badge selections (which are not radios).
  rates.addEventListener('change', e => {
    if (e.target.matches('input[name="shipping_service"]')) selectFromRadio(e.target);
    else updateTotal();
  });
  ['address', 'postal_code'].forEach(name => form.elements[name]?.addEventListener('input', invalidateRates));

  // Initial state: if a saved address is pre-selected, load the cascading region
  // chain for it so the selects reflect the saved values.
  const initialRadio = form.querySelector('[data-address-card] input[type=radio]:checked');
  if (initialRadio && initialRadio.value !== '') {
    markSelectedCard(initialRadio);
    await applySavedAddress(initialRadio);
  } else {
    // Manual entry: load the province list first, then cascade provinces if data
    // (province select is server-rendered with only one option, then async load rest).
    (async () => {
      await ensureProvinces();
      if (regionSelects.province && regionSelects.province.options.length > 1) {
        const initialProvince = regionSelects.province.value;
        // If a province was prefilled from old()/prefill, cascade from it.
        if (initialProvince) await loadRegionChain(initialProvince);
      }
    })();
  }

  // Restore a server-rendered preselected rate (old() refill) into the state.
  selectFromRadio(rates.querySelector('input[name="shipping_service"]:checked'));
  updateTotal();

  // Ask the browser for the destination coordinates. Instant Planet Shoes and
  // instant couriers (Grab/GoSend) need lat/lng; without them the backend can
  // only quote postal-code couriers (JNE, J&T). Denying permission is fine —
  // we simply skip coordinates and the rates still load.
  function requestCoordinates() {
    return new Promise(resolve => {
      if (!('geolocation' in navigator)) return resolve(null);
      const timer = setTimeout(() => resolve(null), 8000);
      navigator.geolocation.getCurrentPosition(
        position => {
          clearTimeout(timer);
          resolve({ latitude: position.coords.latitude, longitude: position.coords.longitude });
        },
        () => { clearTimeout(timer); resolve(null); },
        { enableHighAccuracy: true, timeout: 8000, maximumAge: 60000 },
      );
    });
  }

  // Tiered shipping UI constants
  const COURIER_LOGOS = {
    grab: '/assets/courier-grab.svg',
    jnt: '/assets/courier-jnt.svg',
    jne: '/assets/courier-jne.svg',
  };

  function getCourierLogo(code) {
    return COURIER_LOGOS[code] || '';
  }

  button.addEventListener('click', async () => {
    const fields = ['province', 'city', 'district', 'village'];
    for (const field of fields) if (!form.elements[field].reportValidity()) return;
    const payload = Object.fromEntries(new FormData(form));
    message.textContent = 'Menghitung ongkir…';
    button.disabled = true;
    const addressSnapshot = JSON.stringify(fields.concat('postal_code').map(name => form.elements[name].value));
    rates.replaceChildren(); clearSelection();
    try {
      const coordinates = await requestCoordinates();
      if (coordinates) {
        payload.latitude = coordinates.latitude;
        payload.longitude = coordinates.longitude;
      }
      const response = await fetch(@json(route('checkout.shipping-rates')), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken},
        body: JSON.stringify(payload),
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.message || 'Ongkir tidak dapat dihitung.');
      if (addressSnapshot !== JSON.stringify(fields.concat('postal_code').map(name => form.elements[name].value))) return;

      // --- TIERED SHIPPING UI (Instant Planet Shoes / Grab / J&T / JNE) ---

      // Map the full service identifier (courier:service) -> service payload.
      // The backend validates the submitted shipping_service against its cached
      // rate by this exact `service` identifier, so we must carry the full one.
      const servicesByKey = {};
      (result.grouped?.couriers ?? []).forEach(c => {
        c.services?.forEach(s => { servicesByKey[s.service] = { ...s, courier: c.code, courierName: c.name }; });
      });

      function renderTieredRates() {
        rates.replaceChildren();

        // 1. Instant Planet Shoes (internal, free, distance-gated)
        if (result.instant?.available) {
          const instantCard = document.createElement('label');
          instantCard.className = 'checkout-option-card checkout-shipping-card instant-card';
          instantCard.innerHTML = `<input type="radio" name="shipping_service" value="instant-planet-shoes"
                   ${ selectedOption?.service === 'instant-planet-shoes' ? 'checked' : '' }
                   data-provider="planet-shoes-instant"
                   data-cost="0">
                   <div class="checkout-option-copy">
                     <strong>Instant Planet Shoes</strong>
                     <span class="muted">Gratis ongkir${result.instant.distance_km !== null ? ', jarak ' + Math.round(result.instant.distance_km) + ' km dari cabang' : ''}</span>
                     <small>${esc(result.instant.reason)}</small>
                   </div>
                   <span class="checkout-option-price">Rp 0</span>`;
          instantCard.querySelector('input')?.addEventListener('change', () => {
            selectOption({ service: 'instant-planet-shoes', provider: 'planet-shoes-instant', costCents: 0 });
            renderTieredRates();
          });
          rates.append(instantCard);
        } else if (result.instant && !result.instant.available) {
          const instantNote = document.createElement('p');
          instantNote.className = 'checkout-field-note';
          instantNote.textContent = 'Instant Planet Shoes: ' + (result.instant.reason || 'tidak tersedia untuk alamat ini.');
          rates.append(instantNote);
        }

        // 2. Courier tier (Grab / J&T / JNE)
        const couriers = result.grouped?.couriers ?? [];
        if (couriers.length > 0) {
          const tierHeader = document.createElement('p');
          tierHeader.className = 'muted tier-header';
          tierHeader.textContent = 'Pilih kurir';
          rates.append(tierHeader);

          couriers.forEach(courier => {
            const unavailableSet = new Set(courier.unavailable_services || []);
            const serviceBadges = courier.services?.map(s => {
              const isSelected = selectedOption?.service === s.service;
              return `<div class="service-badge ${isSelected ? 'selected' : ''}" data-service="${esc(s.service)}" data-provider="${esc(courier.code)}" data-cost="${Number(s.price || 0)}" title="${esc(s.description || '')}">
                  <span class="svc-name">${esc(s.service_name)}</span>
                  <span class="svc-etd">${esc(s.etd || '—')}</span>
                  <span class="svc-price">${esc(s.price_rupiah || '—')}</span>
                </div>`;
            }).join('') || '<span class="muted">Tidak ada layanan tersedia</span>';

            const courierCard = document.createElement('div');
            courierCard.className = 'checkout-courier-card' + (courier.available ? '' : ' is-unavailable');
            courierCard.setAttribute('data-courier', courier.code);
            courierCard.innerHTML = `<div class="courier-logo ${courier.code}">
                <img src="${getCourierLogo(courier.code)}" alt="${esc(courier.name)}" width="28" height="28">
                <span>${esc(courier.name)}</span>
              </div>
              <div class="courier-services">
                ${serviceBadges}
              </div>
              ${courier.message ? `<p class="tier-unavailable">${esc(courier.message)}</p>` : ''}`;

            // Click a badge to select that service.
            courierCard.addEventListener('click', (e) => {
              const badge = e.target.closest('.service-badge');
              if (!badge) return;
              const key = badge.dataset.service;
              if (unavailableSet.has(key.split(':').pop())) return;
              const svc = servicesByKey[key];
              if (!svc) return;
              selectOption({ service: svc.service, provider: svc.courier, costCents: Number(svc.price || 0) });
              renderTieredRates();
            });

            rates.append(courierCard);
          });
        } else {
          const noCourier = document.createElement('p');
          noCourier.className = 'muted';
          noCourier.textContent = 'Tidak ada kurir tersedia untuk alamat tujuan.';
          rates.append(noCourier);
        }

        updateSummary();
      }

      function esc(text) {
        return String(text ?? '').replace(/[&<>"]/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
      }

      function updateSummary() {
        // updateTotal() already renders subtotal + shipping − voucherDiscount.
        // subtotal_cents is the post-product-discount subtotal, so no further
        // subtraction here.
        updateTotal();
      }

      renderTieredRates();

      message.textContent = Object.keys(servicesByKey).length || result.instant?.available
        ? 'Pilih layanan pengiriman.'
        : 'Tidak ada layanan tersedia.';
    } catch (error) { message.textContent = error.message; }
    finally { button.disabled = false; updateTotal(); }
  });
})();
</script>
</body></html>
