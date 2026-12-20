<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="checkout" class="customer-section-one">@include('partials.header')
@include('partials.checkoutshippingstep')
<main id="main" class="wrap inner-page checkout-page section-one-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><a href="{{ route('cart') }}">Keranjang</a><span>/</span><span>Checkout</span></nav>
  <div class="page-heading"><div><h1>Alamat &amp; pengiriman</h1><p class="muted">Isi data penerima agar pesanan sampai ke alamat yang benar.</p></div></div>
  @if($errors->any())
    <div class="cart-reminder" role="alert"><strong>Periksa kembali pesananmu</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul><a class="text-link" href="{{ route('cart') }}">Periksa keranjang</a></div>
  @endif
  <div class="checkout-layout section-one-checkout-grid">
    <form method="post" action="{{ route('checkout.store') }}" class="checkout-form section-one-fields" id="checkout-form" data-has-old-address="{{ old('address') !== null ? '1' : '0' }}">
      @csrf
      <input type="hidden" name="checkout_token" value="{{ $checkoutToken }}">
      @auth('customer')
        <p class="checkout-mode-banner">Masuk sebagai <strong>{{ auth('customer')->user()->name }}</strong> · <a href="/akun#alamat" class="text-link">Alamat tersimpan</a></p>
      @if ($savedAddresses->isNotEmpty())
        <fieldset class="section-one-address-fields">
          <legend>Gunakan alamat tersimpan</legend>
          <label>Pilih alamat
            <select id="saved-address-select" name="saved_address_id">
              <option value="" @selected(old('saved_address_id', $selectedSavedAddressId) === null || old('saved_address_id', $selectedSavedAddressId) === '')>Isi manual di bawah</option>
              @foreach ($savedAddresses as $savedAddress)
                <option
                  value="{{ $savedAddress->id }}" @selected((string) old('saved_address_id', $selectedSavedAddressId) === (string) $savedAddress->id)
                  data-recipient-name="{{ $savedAddress->recipient_name }}"
                  data-recipient-phone="{{ $savedAddress->recipient_phone }}"
                  data-address="{{ $savedAddress->address }}"
                  data-province="{{ $savedAddress->province?->name }}"
                  data-city="{{ $savedAddress->regency?->name }}"
                  data-district="{{ $savedAddress->district?->name }}"
                  data-village="{{ $savedAddress->village?->name }}"
                  data-postal-code="{{ $savedAddress->postal_code }}"
                >{{ $savedAddress->label }}{{ $savedAddress->is_primary ? ' (Utama)' : '' }} — {{ $savedAddress->recipient_name }} — {{ $savedAddress->district?->name ?? $savedAddress->regency?->name ?? $savedAddress->province?->name }}</option>
              @endforeach
            </select>
          </label>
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
          <label>Provinsi<input name="province" value="{{ old('province', $prefill['province'] ?? '') }}" required maxlength="100" autocomplete="address-level1"></label>
          <label>Kota/Kabupaten<input name="city" value="{{ old('city', $prefill['city'] ?? '') }}" required maxlength="100" autocomplete="address-level2"></label>
          <label>Kecamatan<input name="district" value="{{ old('district', $prefill['district'] ?? '') }}" required maxlength="100" autocomplete="address-level3"></label>
          <label>Desa/Kelurahan<input name="village" value="{{ old('village', $prefill['village'] ?? '') }}" required maxlength="255" autocomplete="address-level4"></label>
          <label>Kode pos<input name="postal_code" value="{{ old('postal_code', $prefill['postal_code'] ?? '') }}" maxlength="10" inputmode="numeric" autocomplete="postal-code"></label>
        </div>
        <label>Catatan untuk kurir (opsional)<textarea name="notes" maxlength="500">{{ old('notes') }}</textarea><span class="checkout-field-note">Contoh: warna pagar atau patokan rumah.</span></label>
      </fieldset>
      <fieldset class="section-one-shipping"><legend>Metode pengiriman</legend>
        <button class="button section-one-outline" type="button" id="calculate-shipping">Hitung ongkir</button>
        <p id="shipping-message" role="status" aria-live="polite"></p>
        <div id="shipping-rates" class="checkout-shipping-list">
          @foreach($shippingRates as $rate)
            <label class="checkout-option-card checkout-shipping-card"><input type="radio" name="shipping_service" value="{{ $rate['service'] }}" data-cost="{{ $rate['cost_cents'] }}" required @checked(old('shipping_service') === $rate['service'] && !empty($shippingRates))><span class="checkout-option-copy"><strong>{{ $rate['label'] }}</strong><span>{{ $rate['etd'] }} @if($rate['is_mock'])(MOCK DEVELOPMENT)@endif</span></span><strong class="checkout-option-price">{{ \App\Support\Money::rupiah($rate['cost_cents']) }}</strong></label>
          @endforeach
        </div>
      </fieldset>
      <button class="button checkout-primary-btn" type="submit" @disabled($cartTotals['lines']->isEmpty())>Lanjut ke pembayaran</button>
    </form>
    <aside class="cart-summary section-one-checkout-summary">
      <h2>Pesananmu</h2>
      <ul class="checkout-summary-items">@foreach($cartTotals['lines'] as $line)
        <li class="checkout-summary-item">
          <div class="checkout-summary-thumb">@if($line['variant']->product->primary_image)<img src="{{ \Illuminate\Support\Facades\Storage::url($line['variant']->product->primary_image) }}" class="is-loaded" alt="">@endif</div>
          <div class="checkout-summary-meta"><strong>{{ $line['product_name'] }}</strong><span>{{ collect([$line['size'], $line['color'], $line['item']->quantity . ' item'])->filter(fn ($part) => filled($part))->implode(' · ') }}</span></div>
          <strong class="checkout-summary-price">{{ \App\Support\Money::rupiah($line['line_total_cents']) }}</strong>
        </li>
      @endforeach</ul>
      <div class="checkout-promo-box"><label for="promotion-code" class="checkout-promo-title">Kode voucher</label><div class="checkout-promo-row"><input id="promotion-code" form="checkout-form" name="promotion_code" value="{{ old('promotion_code') }}" maxlength="64" placeholder="Masukkan kode voucher"></div><p class="checkout-promo-hint muted">Kode voucher diperiksa oleh sistem saat pesanan dibuat.</p></div>
      <dl>
        <div><dt>Harga retail ({{ $cartTotals['quantity'] }} item)</dt><dd>{{ \App\Support\Money::rupiah($cartTotals['retail_cents']) }}</dd></div>
        <div class="cart-discount"><dt>Diskon produk</dt><dd>−{{ \App\Support\Money::rupiah($cartTotals['discount_cents']) }}</dd></div>
        <div><dt>Subtotal</dt><dd>{{ \App\Support\Money::rupiah($cartTotals['subtotal_cents']) }}</dd></div>
        <div><dt>Pengiriman</dt><dd id="checkout-shipping-total">Hitung ongkir</dd></div>
        <div class="cart-grand"><dt>Total sebelum voucher</dt><dd id="checkout-estimate" data-subtotal="{{ $cartTotals['subtotal_cents'] }}">{{ \App\Support\Money::rupiah($cartTotals['subtotal_cents']) }}</dd></div>
      </dl>
      <p class="muted">Ongkir dan voucher dihitung ulang server saat membuat pesanan.</p>
    </aside>
  </div>
</main>@include('partials.footer')@include('partials.dialogs')
<script>
(() => {
  const form = document.getElementById('checkout-form');
  const button = document.getElementById('calculate-shipping');
  const message = document.getElementById('shipping-message');
  const rates = document.getElementById('shipping-rates');
  const submit = form.querySelector('[type=submit]');
  const estimate = document.getElementById('checkout-estimate');
  // Ambil CSRF token dari meta tag (selalu fresh) sebagai fallback
  const csrfMeta = document.querySelector('meta[name="csrf-token"]');
  const csrfToken = csrfMeta?.getAttribute('content') || form.querySelector('[name=_token]')?.value || '';
  const currency = value => 'Rp ' + new Intl.NumberFormat('id-ID').format(value / 100);
  function updateTotal() {
    const rate = rates.querySelector('input:checked');
    const cost = Number(rate?.dataset.cost || 0);
    document.getElementById('checkout-shipping-total').textContent = rate ? currency(cost) : 'Hitung ongkir';
    estimate.textContent = currency(Number(estimate.dataset.subtotal) + cost);
    submit.disabled = !rate;
  }
  function invalidateRates() {
    rates.replaceChildren();
    message.textContent = 'Alamat berubah. Hitung ulang ongkir.';
    updateTotal();
  }
  const savedAddressSelect = document.getElementById('saved-address-select');
  // Data alamat awal sudah dirender server (prefill); hanya isi jika halaman gagal
  // memuat nilai old input saat kembali dari validasi.
  // Saat ganti pilihan, salin semua field dari atribut data-* opsi terpilih.
  savedAddressSelect?.addEventListener('change', () => {
    const option = savedAddressSelect.selectedOptions[0];
    if (!option || !option.value) return;
    const assign = (name, value) => {
      const field = form.elements.namedItem(name);
      if (field && value !== undefined && value !== null) field.value = value;
    };
    assign('recipient_name', option.dataset.recipientName);
    assign('recipient_phone', option.dataset.recipientPhone);
    assign('address', option.dataset.address);
    assign('province', option.dataset.province);
    assign('city', option.dataset.city);
    assign('district', option.dataset.district);
    assign('village', option.dataset.village);
    assign('postal_code', option.dataset.postalCode);
    invalidateRates();
  });

  rates.addEventListener('change', updateTotal);
  ['province', 'city', 'district', 'village', 'postal_code'].forEach(name => form.elements[name].addEventListener('input', invalidateRates));
  updateTotal();
  button.addEventListener('click', async () => {
    const fields = ['province', 'city', 'district', 'village'];
    for (const field of fields) if (!form.elements[field].reportValidity()) return;
    const payload = Object.fromEntries(new FormData(form));
    message.textContent = 'Menghitung ongkir…';
    button.disabled = true;
    const addressSnapshot = JSON.stringify(fields.concat('postal_code').map(name => form.elements[name].value));
    rates.replaceChildren(); updateTotal();
    try {
      const response = await fetch(@json(route('checkout.shipping-rates')), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken},
        body: JSON.stringify(payload),
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.message || 'Ongkir tidak dapat dihitung.');
      if (addressSnapshot !== JSON.stringify(fields.concat('postal_code').map(name => form.elements[name].value))) return;
      for (const rate of result.rates) {
        const label = document.createElement('label'); label.className = 'checkout-option-card checkout-shipping-card';
        const input = document.createElement('input'); input.type = 'radio'; input.name = 'shipping_service'; input.value = rate.service; input.required = true; input.dataset.cost = String(Number(rate.cost.replace(/[^0-9]/g, '')) * 100);
        const copy = document.createElement('span'); copy.className = 'checkout-option-copy';
        const title = document.createElement('strong'); title.textContent = rate.label;
        const detail = document.createElement('span'); detail.textContent = (rate.etd || '') + (rate.is_mock ? ' (MOCK DEVELOPMENT)' : '');
        const price = document.createElement('strong'); price.className = 'checkout-option-price'; price.textContent = rate.cost;
        copy.append(title, detail); label.append(input, copy, price); rates.append(label);
      }
      message.textContent = result.rates.length ? 'Pilih layanan pengiriman.' : 'Tidak ada layanan tersedia.';
    } catch (error) { message.textContent = error.message; }
    finally { button.disabled = false; updateTotal(); }
  });
})();
</script>
</body></html>
