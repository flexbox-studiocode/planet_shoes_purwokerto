<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="checkout">@include('partials.header')
<main id="main" class="wrap inner-page checkout-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><a href="{{ route('cart') }}">Keranjang</a><span>/</span><span>Checkout</span></nav>
  <div class="page-heading"><div><p class="eyebrow">PEMESANAN</p><h1>Checkout</h1><p class="muted">Guest checkout, tidak perlu membuat akun.</p></div></div>
  @if($errors->any())<div class="admin-errors" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
  <div class="checkout-layout">
    <form method="post" action="{{ route('checkout.store') }}" class="checkout-form" id="checkout-form">
      @csrf
      <input type="hidden" name="checkout_token" value="{{ $checkoutToken }}">
      <fieldset><legend>Informasi penerima</legend>
        <label>Nama penerima<input name="recipient_name" value="{{ old('recipient_name') }}" required maxlength="255" autocomplete="name"></label>
        <label>Nomor telepon<input name="recipient_phone" value="{{ old('recipient_phone') }}" required maxlength="32" inputmode="tel" autocomplete="tel"></label>
        <label>Alamat lengkap<textarea name="address" required maxlength="500" autocomplete="street-address">{{ old('address') }}</textarea></label>
        <div class="checkout-grid">
          <label>Provinsi<input name="province" value="{{ old('province') }}" required maxlength="100"></label>
          <label>Kota/Kabupaten<input name="city" value="{{ old('city') }}" required maxlength="100"></label>
          <label>Kecamatan<input name="district" value="{{ old('district') }}" required maxlength="100"></label>
          <label>Kode pos<input name="postal_code" value="{{ old('postal_code') }}" maxlength="10" inputmode="numeric"></label>
        </div>
        <label>Catatan pesanan (opsional)<textarea name="notes" maxlength="500">{{ old('notes') }}</textarea></label>
      </fieldset>
      <fieldset><legend>Pengiriman</legend>
        <button class="button" type="button" id="calculate-shipping">Hitung ongkir</button>
        <p id="shipping-message" role="status" aria-live="polite"></p>
        <div id="shipping-rates">
          @foreach($shippingRates as $rate)
            <label class="shipping-rate"><input type="radio" name="shipping_service" value="{{ $rate['service'] }}" required><span>{{ $rate['label'] }} — {{ \App\Support\Money::rupiah($rate['cost_cents']) }}@if($rate['is_mock']) <strong>(MOCK DEVELOPMENT)</strong>@endif</span></label>
          @endforeach
        </div>
      </fieldset>
      <label>Kode voucher (opsional)<input name="promotion_code" value="{{ old('promotion_code') }}" maxlength="64"></label>
      <button class="button dark" type="submit" @disabled($cartTotals['lines']->isEmpty())>Buat pesanan</button>
    </form>
    <aside class="cart-summary">
      <h2>Ringkasan pesanan</h2>
      <ul>@foreach($cartTotals['lines'] as $line)<li>{{ $line['product_name'] }} / {{ $line['size'] }} × {{ $line['item']->quantity }} — {{ \App\Support\Money::rupiah($line['line_total_cents']) }}</li>@endforeach</ul>
      <p>Subtotal: {{ \App\Support\Money::rupiah($cartTotals['subtotal_cents']) }}</p>
      <p>Diskon katalog: {{ \App\Support\Money::rupiah($cartTotals['discount_cents']) }}</p>
      <p class="muted">Ongkir dan voucher dihitung ulang server saat membuat order.</p>
    </aside>
  </div>
</main>@include('partials.footer')@include('partials.dialogs')
<script>
(() => {
  const form = document.getElementById('checkout-form');
  const button = document.getElementById('calculate-shipping');
  const message = document.getElementById('shipping-message');
  const rates = document.getElementById('shipping-rates');
  button.addEventListener('click', async () => {
    const payload = Object.fromEntries(new FormData(form));
    message.textContent = 'Menghitung ongkir…';
    button.disabled = true;
    try {
      const response = await fetch(@json(route('checkout.shipping-rates')), {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name=_token]').value},
        body: JSON.stringify(payload),
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.message || 'Ongkir tidak dapat dihitung.');
      rates.replaceChildren();
      for (const rate of result.rates) {
        const label = document.createElement('label'); label.className = 'shipping-rate';
        const input = document.createElement('input'); input.type = 'radio'; input.name = 'shipping_service'; input.value = rate.service; input.required = true;
        const text = document.createElement('span'); text.textContent = `${rate.label} — ${rate.cost}${rate.is_mock ? ' (MOCK DEVELOPMENT)' : ''}`;
        label.append(input, text); rates.append(label);
      }
      message.textContent = result.rates.length ? 'Pilih layanan pengiriman.' : 'Tidak ada layanan tersedia.';
    } catch (error) { message.textContent = error.message; rates.replaceChildren(); }
    finally { button.disabled = false; }
  });
})();
</script>
</body></html>
