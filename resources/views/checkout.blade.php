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
  <form method="post" action="{{ route('checkout.store') }}" class="checkout-layout section-one-checkout-grid" id="checkout-form" data-has-old-address="{{ old('address') !== null ? '1' : '0' }}" data-region-endpoints='@json($addressEndpoints)' data-cart-fingerprint="{{ $cartFingerprint ?? '' }}">
    <div class="checkout-form section-one-fields">
      @csrf
      <input type="hidden" name="checkout_token" value="{{ $checkoutToken }}">
      @auth('customer')
        <p class="checkout-mode-banner">Masuk sebagai <strong>{{ auth('customer')->user()->name }}</strong>@if(!empty($isMember)) @include('partials.member-crown-mark', ['size' => 16, 'label' => 'Member Aktif'])@endif · <a href="{{ route('customer.profile', ['return' => 'checkout']) }}#alamat" class="text-link">Kelola alamat</a> · <a href="{{ route('customer.profile', ['return' => 'checkout']) }}#alamat" class="text-link"><strong>+ Tambah alamat baru</strong></a></p>
        @if ($savedAddresses->isNotEmpty())
          <fieldset class="checkout-address-selector" data-saved-address-selector>
            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:4px;">
              <legend style="margin:0;">Gunakan alamat tersimpan</legend>
              <a href="{{ route('customer.profile', ['return' => 'checkout']) }}#alamat" class="button section-one-outline" style="min-height:36px;padding:6px 12px;font-size:.82rem;">+ Tambah alamat baru</a>
            </div>
            <p class="checkout-field-note">Pilih alamat tersimpan untuk mengisi otomatis formulir di bawah.</p>
            <div class="checkout-address-cards" role="radiogroup" aria-label="Pilih alamat pengiriman">
              @foreach ($savedAddresses as $savedAddress)
                @php $isSelected = (string) $selectedSavedId === (string) $savedAddress->id; @endphp
                <label class="checkout-address-card{{ $isSelected ? ' is-selected' : '' }}" data-address-card="{{ $savedAddress->id }}">
                  <input type="radio" name="saved_address_id" value="{{ $savedAddress->id }}" @checked($isSelected)
                    data-recipient-name="{{ $savedAddress->recipient_name }}"
                    data-recipient-phone="{{ $savedAddress->recipient_phone }}"
                    data-address="{{ $savedAddress->address }}"
                    data-notes="{{ $savedAddress->notes }}"
                    data-province-id="{{ $savedAddress->province_id }}"
                    data-province="{{ $savedAddress->province?->name }}"
                    data-regency-id="{{ $savedAddress->regency_id }}"
                    data-city="{{ $savedAddress->regency?->name }}"
                    data-district-id="{{ $savedAddress->district_id }}"
                    data-district="{{ $savedAddress->district?->name }}"
                    data-village-id="{{ $savedAddress->village_id }}"
                    data-village="{{ $savedAddress->village?->name }}"
                    data-postal-code="{{ $savedAddress->postal_code }}"
                    data-latitude="{{ $savedAddress->latitude }}"
                    data-longitude="{{ $savedAddress->longitude }}"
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
            <select name="province" required data-region-select="province" data-region-endpoint="provinces" data-region-placeholder="Pilih provinsi" disabled>
              <option value="">Memuat provinsi…</option>
              @if (!empty($prefill['province']))
                <option value="{{ $prefill['province'] }}" selected>{{ $prefill['province'] }}</option>
              @endif
            </select>
            <span class="checkout-field-note" data-region-status="province" role="status" aria-live="polite"></span>
          </label>
          <label>Kota/Kabupaten
            <select name="city" required data-region-select="city" data-region-endpoint="regencies" data-region-param="province_id" data-region-placeholder="Pilih kabupaten/kota" disabled>
              <option value="">Pilih kabupaten/kota</option>
            </select>
            <span class="checkout-field-note" data-region-status="city" role="status" aria-live="polite"></span>
          </label>
          <label>Kecamatan
            <select name="district" required data-region-select="district" data-region-endpoint="districts" data-region-param="regency_id" data-region-placeholder="Pilih kecamatan" disabled>
              <option value="">Pilih kecamatan</option>
            </select>
            <span class="checkout-field-note" data-region-status="district" role="status" aria-live="polite"></span>
          </label>
          <label>Desa/Kelurahan
            <select name="village" required data-region-select="village" data-region-endpoint="villages" data-region-param="district_id" data-region-placeholder="Pilih desa/kelurahan" disabled>
              <option value="">Pilih desa/kelurahan</option>
            </select>
            <span class="checkout-field-note" data-region-status="village" role="status" aria-live="polite"></span>
          </label>
          <label>Kode pos<input name="postal_code" value="{{ old('postal_code', $prefill['postal_code'] ?? '') }}" maxlength="10" inputmode="numeric" autocomplete="postal-code"></label>
        </div>
        <label>Catatan untuk kurir (opsional)<textarea name="notes" maxlength="500">{{ old('notes', $prefill['notes'] ?? '') }}</textarea><span class="checkout-field-note">Contoh: warna pagar atau patokan rumah.</span></label>
        <section class="checkout-location-bar" data-checkout-location-bar aria-labelledby="checkout-location-title">
          <div class="checkout-location-head">
            <span class="checkout-location-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
            </span>
            <div>
              <h3 id="checkout-location-title">Titik lokasi rumah</h3>
              <p class="checkout-field-note" id="checkout-location-status" role="status">Belum ditentukan</p>
            </div>
          </div>
          <button type="button" class="checkout-location-preview" id="checkout-map-btn" aria-haspopup="dialog">
            <img src="{{ asset('assets/checkout-location-preview.webp') }}" alt="" width="720" height="270" decoding="async">
            <span class="checkout-location-marker" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
            </span>
            <span class="checkout-location-caption" aria-hidden="true">Ilustrasi peta</span>
            <span class="checkout-location-cta">Pilih di peta <span aria-hidden="true">›</span></span>
          </button>
          <div class="checkout-location-footer">
            <button type="button" class="checkout-location-gps" id="checkout-gps-btn" aria-haspopup="dialog">
              <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="7"/><circle cx="12" cy="12" r="2"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3"/></svg>
              Gunakan GPS
            </button>
            <p class="checkout-field-note">
              @if($instantEnabledForCart ?? false)
                Wajib untuk Instant Planet Shoes (maks. 15 km dari toko Purwokerto).
              @endif
              Opsional untuk kurir reguler.
            </p>
          </div>
        </section>
      </fieldset>
      <fieldset class="section-one-shipping"><legend>Metode pengiriman</legend>
        <input type="hidden" name="shipping_service" value="">
        <input type="hidden" name="shipping_provider" value="">
        <input type="hidden" name="latitude" value="{{ old('latitude', $prefill['latitude'] ?? '') }}">
        <input type="hidden" name="longitude" value="{{ old('longitude', $prefill['longitude'] ?? '') }}">
        <div class="checkout-shipping-toolbar">
          <button class="button section-one-outline" type="button" id="calculate-shipping">Hitung ongkir</button>
          <span class="checkout-shipping-status" id="shipping-status" role="status" aria-live="polite" hidden>
            <span class="checkout-spinner" aria-hidden="true"></span><span id="shipping-status-text">Menghitung ongkir…</span>
          </span>
        </div>
        <p id="shipping-message" role="status" aria-live="polite"></p>
        @if($instantEnabledForCart ?? false)
          <div class="checkout-instant-prompt" data-checkout-instant-prompt hidden>
            <div>
              <strong>Instant Planet Shoes Purwokerto</strong>
              <p class="checkout-field-note">Tentukan titik lokasi untuk cek jangkauan.</p>
            </div>
            <button type="button" class="checkout-instant-prompt-action" aria-haspopup="dialog">Tentukan titik lokasi</button>
          </div>
        @endif
        <div id="shipping-rates" class="checkout-shipping-list">
          @foreach($shippingRates as $rate)
            <label class="checkout-option-card checkout-shipping-card"><input type="radio" name="shipping_service" value="{{ $rate['service'] }}" data-cost="{{ $rate['cost_cents'] }}" data-provider="{{ $rate['provider'] ?? '' }}" @checked(old('shipping_service') === $rate['service'] && !empty($shippingRates))><span class="checkout-option-copy"><strong>{{ $rate['label'] }}</strong>@if($rate['is_mock'])<span>(MOCK DEVELOPMENT)</span>@endif @if(!empty($rate['etd']))<span class="checkout-option-etd">Estimasi {{ $rate['etd'] }}</span>@else<span class="checkout-option-etd">Estimasi belum tersedia dari kurir.</span>@endif @if(!empty($rate['service_description']))<span class="checkout-option-desc">{{ $rate['service_description'] }}</span>@endif</span><strong class="checkout-option-price">{{ \App\Support\Money::rupiah($rate['cost_cents']) }}</strong></label>
          @endforeach
        </div>
      </fieldset>
      @if(!empty($manualPaymentCards))
      <fieldset class="section-one-payment-methods" data-checkout-payment-selector>
        <legend>Metode pembayaran</legend>
        <p class="checkout-field-note">Pilih satu metode pembayaran manual. Tidak ada biaya payment gateway otomatis.</p>
        <div class="checkout-payment-card-grid" role="radiogroup" aria-label="Pilih metode pembayaran">
          @foreach($manualPaymentCards as $card)
            @php $selectedPay = old('payment_method', $manualPaymentCards[0]['code']) === $card['code']; @endphp
            <label class="checkout-option-card checkout-payment-card{{ $selectedPay ? ' is-selected' : '' }}" data-payment-card="{{ $card['key'] }}">
              <input type="radio" name="payment_method" value="{{ $card['code'] }}" @checked($selectedPay)>
              <span class="checkout-option-copy">
                <span class="payment-method-heading">
                  @include('partials.payment-logo', ['methodKey' => $card['key']])
                  <strong>{{ $card['title'] === 'QRIS' ? 'QRIS' : 'Transfer Bank '.$card['title'] }}</strong>
                </span>
                <span class="payment-method-description">{{ $card['description'] }}</span>
              </span>
            </label>
          @endforeach
        </div>
      </fieldset>
      <script>
      document.querySelectorAll('[data-checkout-payment-selector] input[name="payment_method"]').forEach(radio => {
        radio.addEventListener('change', () => {
          document.querySelectorAll('[data-checkout-payment-selector] [data-payment-card]').forEach(card => {
            card.classList.toggle('is-selected', card.querySelector('input')?.checked);
          });
        });
      });
      </script>
      @endif
    </div>
    <aside class="cart-summary section-one-checkout-summary">
      <h2>Pesananmu</h2>
      <ul class="checkout-summary-items">@foreach($cartTotals['lines'] as $line)
        <li class="checkout-summary-item">
          <div class="checkout-summary-thumb">@if($thumb = $line['variant']->product->thumbnailForColor($line['color']))<img src="{{ $thumb }}" class="is-loaded" alt="">@else @include('partials.product-placeholder', ['compact' => true])@endif</div>
          <div class="checkout-summary-meta"><strong>{{ $line['product_name'] }}</strong><span>{{ collect([$line['size'], $line['color'], $line['item']->quantity . ' item'])->filter(fn ($part) => filled($part))->implode(' · ') }}</span></div>
          <strong class="checkout-summary-price">{{ \App\Support\Money::rupiah($line['line_total_cents']) }}</strong>
        </li>
      @endforeach</ul>
      @auth('customer')
        @if (!empty($isMember))
          <div class="checkout-member-strip">
            <div class="checkout-member-strip-copy">
              <span class="checkout-member-strip-title">@include('partials.member-crown-mark', ['size' => 16, 'decorative' => true])<strong>Member Aktif</strong></span>
              @if (($estimatedEarnPoints ?? 0) > 0)
                <span>Estimasi dapat +{{ number_format((int) $estimatedEarnPoints, 0, ',', '.') }} poin saat pembayaran lunas</span>
              @else
                <span>Poin dihitung per kelipatan Rp 10.000 = 100 poin saat lunas</span>
              @endif
            </div>
            @if (!empty($memberDiscount['program']))
              @php
                $discProg = $memberDiscount['program'];
                $discBadge = $discProg->type === \App\Models\MemberBenefitProgram::TYPE_DISCOUNT_PERCENT
                  ? 'Diskon '.rtrim(rtrim((string) $discProg->value, '0'), '.').'%'
                  : 'Potongan Rp'.number_format((float) $discProg->value, 0, ',', '.');
              @endphp
              <span class="checkout-member-strip-badge">{{ $discBadge }}</span>
            @else
              <span class="checkout-member-strip-badge">Member</span>
            @endif
          </div>
        @else
          <div class="checkout-member-strip is-regular">
            <div class="checkout-member-strip-copy">
              <strong>Akun Reguler</strong>
              <span>Daftar Member (Rp 15.000 / 3 thn) untuk diskon khusus &amp; poin tiap belanja.</span>
            </div>
            <a class="checkout-member-strip-link" href="{{ route('customer.profile') }}#member">Daftar</a>
          </div>
        @endif
      @endauth
      <div class="checkout-promo-box">
        <label for="promotion-code" class="checkout-promo-title">Kode voucher</label>
        <div class="checkout-promo-row">
          <input id="promotion-code" form="checkout-form" name="promotion_code" value="{{ old('promotion_code') }}" maxlength="64" placeholder="Masukkan kode voucher" autocomplete="off">
          <button type="button" id="apply-promotion" class="button">Terapkan</button>
        </div>
        <div class="checkout-promo-actions">
          <p class="checkout-promo-hint muted" id="promotion-message" role="status" aria-live="polite">Belum ada kode yang diterapkan.</p>
          <button type="button" id="remove-promotion" class="text-button checkout-promo-remove" hidden>Hapus voucher</button>
        </div>
      </div>
      @if($loyaltyEnabled)
      <div class="checkout-promo-box checkout-loyalty-box">
        @auth('customer')
          @php
            $loyaltyMin = max(1, (int) ($loyaltyMinRedeem ?? 100));
            $canRedeemLoyalty = $loyaltyBalance >= $loyaltyMin && $loyaltyMaxRedeemable >= $loyaltyMin;
            $initialLoyaltyPoints = max(0, (int) old('loyalty_points', 0));
            if ($initialLoyaltyPoints > $loyaltyMaxRedeemable) {
              $initialLoyaltyPoints = $loyaltyMaxRedeemable;
            }
          @endphp
          <div class="checkout-loyalty-meter-card">
            <div class="checkout-loyalty-head">
              <label for="loyalty-points-display" class="checkout-promo-title">Poin loyalitas</label>
              <span class="checkout-loyalty-balance-value">{{ number_format($loyaltyBalance, 0, ',', '.') }} poin</span>
            </div>

            <div class="checkout-loyalty-meter" aria-label="Proporsi pemakaian poin loyalitas">
              <div class="checkout-loyalty-meter-track">
                <div class="checkout-loyalty-meter-fill" id="loyalty-meter-fill" style="width: 0%"></div>
              </div>
              <div class="checkout-loyalty-meter-meta">
                <span class="checkout-loyalty-meter-used" id="loyalty-meter-used">Dipakai: 0 poin (0%)</span>
                <span class="checkout-loyalty-meter-remaining" id="loyalty-meter-remaining">Sisa: {{ number_format($loyaltyBalance, 0, ',', '.') }} poin</span>
              </div>
            </div>

            <input
              type="hidden"
              id="loyalty-points"
              form="checkout-form"
              name="loyalty_points"
              value="{{ $canRedeemLoyalty ? $initialLoyaltyPoints : 0 }}"
              data-balance="{{ (int) $loyaltyBalance }}"
              data-max="{{ (int) $loyaltyMaxRedeemable }}"
              data-min="{{ (int) $loyaltyMin }}"
            >

            <div class="checkout-promo-row">
              <input
                id="loyalty-points-display"
                type="text"
                inputmode="numeric"
                autocomplete="off"
                value="{{ $canRedeemLoyalty && $initialLoyaltyPoints > 0 ? number_format($initialLoyaltyPoints, 0, ',', '.') : '' }}"
                placeholder="{{ $canRedeemLoyalty ? 'Contoh: '.number_format(min(6700, $loyaltyMaxRedeemable), 0, ',', '.') : 'Minimal '.number_format($loyaltyMin, 0, ',', '.').' poin' }}"
                aria-describedby="loyalty-message"
                @disabled(! $canRedeemLoyalty)
              >
              <button type="button" id="apply-loyalty" class="button" @disabled(! $canRedeemLoyalty)>Pakai</button>
            </div>

            <div class="checkout-loyalty-active-footer" id="loyalty-active-footer" role="status" aria-live="polite" hidden>
              <span class="checkout-loyalty-active-discount" id="loyalty-active-discount">Potongan aktif: −Rp 0</span>
              <button type="button" id="clear-loyalty" class="checkout-loyalty-clear">Batal pakai</button>
            </div>

            @if($canRedeemLoyalty)
              <p class="checkout-promo-hint muted" id="loyalty-message" role="status" aria-live="polite">100 poin = Rp {{ number_format($loyaltyRupiahPer100, 0, ',', '.') }} · Maks {{ number_format($loyaltyMaxRedeemable, 0, ',', '.') }} poin. Ketik jumlah poin lalu tekan Enter atau klik Pakai.</p>
            @elseif($loyaltyBalance < $loyaltyMin)
              <p class="checkout-promo-hint muted" id="loyalty-message" role="status" aria-live="polite">Poin belum dapat dipakai. Kumpulkan minimal {{ number_format($loyaltyMin, 0, ',', '.') }} poin dari pesanan yang lunas.</p>
            @else
              <p class="checkout-promo-hint muted" id="loyalty-message" role="status" aria-live="polite">Poin belum dapat dipakai untuk pesanan ini.</p>
            @endif
          </div>
        @else
          <label class="checkout-promo-title">Poin loyalitas</label>
          <p class="checkout-promo-hint muted">Masuk sebagai pelanggan untuk melihat dan memakai poin loyalitas. <a href="{{ route('checkout.login') }}" class="text-link">Masuk</a></p>
        @endauth
      </div>
      @endif
      @php
        $discountRetailCents = (int) ($cartTotals['retail_cents'] ?? 0);
        $discountCents = (int) ($cartTotals['discount_cents'] ?? 0);
        $discountPercent = (int) ($cartTotals['discount_percent'] ?? ($discountRetailCents > 0 && $discountCents > 0 ? intdiv($discountCents * 100, $discountRetailCents) : 0));
      @endphp
      <dl>
        <div><dt>Harga retail ({{ $cartTotals['quantity'] }} item)</dt><dd>{{ \App\Support\Money::rupiah($cartTotals['retail_cents']) }}</dd></div>
        <div class="cart-discount"><dt>Diskon produk{{ $discountPercent > 0 ? ' ('.$discountPercent.'%)' : '' }}</dt><dd>−{{ \App\Support\Money::rupiah($cartTotals['discount_cents']) }}</dd></div>
        <div><dt>Subtotal</dt><dd>{{ \App\Support\Money::rupiah($cartTotals['subtotal_cents']) }}</dd></div>
        <div><dt>Pengiriman</dt><dd id="checkout-shipping-total">Belum dihitung</dd></div>
        <div class="cart-discount"><dt>Diskon voucher</dt><dd id="checkout-voucher-total">−Rp 0</dd></div>
        @if($loyaltyEnabled && auth('customer')->check())<div class="cart-discount" id="checkout-loyalty-row"><dt>Diskon poin</dt><dd id="checkout-loyalty-total">−Rp 0</dd></div>@endif
        <div class="cart-grand" aria-live="polite"><dt id="checkout-total-label">Total sementara</dt><dd id="checkout-estimate" data-subtotal="{{ $cartTotals['subtotal_cents'] }}" data-discount="{{ $cartTotals['discount_cents'] }}">{{ \App\Support\Money::rupiah($cartTotals['subtotal_cents']) }}</dd></div>
      </dl>
      <p id="shipping-hint" class="checkout-promo-hint">Belum termasuk ongkir. Pilih layanan pengiriman untuk melihat total akhir.</p>
      <label class="checkout-confirm-check policy-check"><input name="terms" type="checkbox" value="1" @checked(old('terms')) required><span>Saya menyetujui <a href="/syarat-dan-ketentuan" target="_blank" rel="noopener">Syarat dan Ketentuan</a> dan telah membaca <a href="/kebijakan-privasi" target="_blank" rel="noopener">Kebijakan Privasi</a>, <a href="/kebijakan-pengiriman" target="_blank" rel="noopener">Pengiriman</a>, serta <a href="/kebijakan-retur" target="_blank" rel="noopener">Retur dan Refund</a>.</span></label>
      <button class="button checkout-primary-btn" type="submit" @disabled($cartTotals['lines']->isEmpty())>Lanjut ke pembayaran</button>
      <p class="muted checkout-disclaimer">Ongkir dan voucher dihitung ulang server saat membuat pesanan.</p>
    </aside>
  </form>
  <dialog id="voucher-success-dialog" class="info-dialog voucher-success-dialog" aria-labelledby="voucher-success-title" aria-describedby="voucher-success-desc" aria-modal="true">
    <form method="dialog" class="dialog-close-form">
      <button class="icon-button dialog-close-red is-circle" aria-label="Tutup informasi voucher">
        <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M3.5 3.5l9 9M12.5 3.5l-9 9"/></svg>
      </button>
    </form>
    <div class="dialog-badge-yellow" aria-hidden="true">
      <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16v10H4z"/><path d="M9 7v10M15 7v10M4 11h2M18 11h2"/></svg>
    </div>
    <p class="eyebrow dialog-pill-eyebrow">VOUCHER DITERAPKAN</p>
    <h2 id="voucher-success-title" class="dialog-center-title">Voucher Berhasil Digunakan!</h2>
    <p id="voucher-success-desc" class="dialog-center-desc">Voucher <strong data-voucher-code></strong> berhasil diterapkan ke pesananmu. Berikut rincian potongannya:</p>
    <dl class="voucher-success-details">
      <div><dt>Kode voucher</dt><dd data-voucher-code></dd></div>
      <div><dt>Tipe voucher</dt><dd data-voucher-type></dd></div>
      <div><dt>Nilai voucher</dt><dd data-voucher-value></dd></div>
      <div><dt>Minimum belanja</dt><dd data-voucher-minimum></dd></div>
      <div><dt>Potongan voucher</dt><dd data-voucher-discount></dd></div>
      <div class="voucher-success-total"><dt>Total akhir</dt><dd data-voucher-final></dd></div>
    </dl>
    <form method="dialog" class="dialog-stacked-actions">
      <button class="button dialog-btn-dark" type="submit">Oke, mengerti</button>
    </form>
  </dialog>
</main>@include('partials.footer')@include('partials.dialogs')
<script>
(async () => {
  const form = document.getElementById('checkout-form');
  if (!form) return;

  const button = document.getElementById('calculate-shipping');
  const message = document.getElementById('shipping-message');
  const rates = document.getElementById('shipping-rates');
  const statusEl = document.getElementById('shipping-status');
  const statusText = document.getElementById('shipping-status-text');
  const submit = form.querySelector('[type=submit]');
  const estimate = document.getElementById('checkout-estimate');
  const csrfMeta = document.querySelector('meta[name="csrf-token"]');
  const csrfToken = csrfMeta?.getAttribute('content') || form.querySelector('[name=_token]')?.value || '';
  const latField = form.elements.namedItem('latitude');
  const lngField = form.elements.namedItem('longitude');

  const currencyFromCents = cents => 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(cents / 100));
  const esc = text => String(text ?? '').replace(/[&<>"]/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));

  const promotionInput = document.getElementById('promotion-code');
  const promotionButton = document.getElementById('apply-promotion');
  const promotionRemove = document.getElementById('remove-promotion');
  const promotionMessage = document.getElementById('promotion-message');
  const voucherDialog = document.getElementById('voucher-success-dialog');
  let voucherDiscount = 0;
  let voucherRequest = 0;
  let voucherPending = false;
  let appliedVoucher = null;
  let checkoutSubmitting = false;

  // ---- Loyalty points (client estimate only; server recalculates) ----
  const loyaltyInput = document.getElementById('loyalty-points');
  const loyaltyDisplay = document.getElementById('loyalty-points-display');
  const loyaltyButton = document.getElementById('apply-loyalty');
  const loyaltyMessage = document.getElementById('loyalty-message');
  const loyaltyMeterFill = document.getElementById('loyalty-meter-fill');
  const loyaltyMeterUsed = document.getElementById('loyalty-meter-used');
  const loyaltyMeterRemaining = document.getElementById('loyalty-meter-remaining');
  const loyaltyActiveFooter = document.getElementById('loyalty-active-footer');
  const loyaltyActiveDiscount = document.getElementById('loyalty-active-discount');
  const loyaltyClearButton = document.getElementById('clear-loyalty');
  let loyaltyDiscount = 0;
  const loyaltyPer100 = {{ (int) $loyaltyRupiahPer100 }};
  const formatPts = n => new Intl.NumberFormat('id-ID').format(Math.max(0, Math.floor(Number(n) || 0)));
  const parsePts = str => {
    const digits = String(str ?? '').replace(/[^0-9]/g, '');
    return digits === '' ? 0 : Math.min(10000000, parseInt(digits, 10) || 0);
  };

  // Subtotal/discount are rendered server-side (data attributes) and used only
  // for the client-side estimate. The real total is always recalculated on the
  // server when the order is placed.
  const cartTotals = {
    subtotal: Number(estimate?.dataset.subtotal || 0),
    discount: Number(estimate?.dataset.discount || 0),
  };

  // Single source of truth for the selected shipping option. The server only
  // trusts its own cached rate (matched by `service`); the hidden inputs carry
  // the selection for form submission. {service, provider, costCents, label}
  let selectedOption = null;

  function persistSelection() {
    const svc = form.querySelector('input[type="hidden"][name="shipping_service"]');
    const prov = form.querySelector('input[type="hidden"][name="shipping_provider"]');
    if (svc) svc.value = selectedOption?.service ?? '';
    if (prov) prov.value = selectedOption?.provider ?? '';
  }

  function updateTotal() {
    const cost = selectedOption?.costCents ?? 0;
    const shippingTotal = document.getElementById('checkout-shipping-total');
    const hasRates = !!rates.querySelector('input[type="radio"]:enabled');
    button.textContent = hasRates ? 'Perbarui ongkir' : 'Hitung ongkir';
    document.getElementById('checkout-total-label').textContent = selectedOption ? 'Total' : 'Total sementara';
    document.getElementById('shipping-hint').hidden = !!selectedOption;
    shippingTotal.textContent = selectedOption ? currencyFromCents(cost) : (hasRates ? 'Pilih layanan' : 'Belum dihitung');
    const voucherTotal = document.getElementById('checkout-voucher-total');
    if (voucherTotal) voucherTotal.textContent = '−' + currencyFromCents(voucherDiscount);
    const loyaltyRow = document.getElementById('checkout-loyalty-row');
    const loyaltyTotal = document.getElementById('checkout-loyalty-total');
    if (loyaltyRow) loyaltyRow.hidden = loyaltyDiscount <= 0;
    if (loyaltyTotal) loyaltyTotal.textContent = '−' + currencyFromCents(loyaltyDiscount);
    if (estimate) estimate.textContent = currencyFromCents(Number(estimate.dataset.subtotal) + cost - voucherDiscount - loyaltyDiscount);
    if (submit) submit.disabled = !selectedOption || checkoutSubmitting;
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

  function selectFromRadio(radio) {
    if (!radio || !radio.checked) return clearSelection();
    selectOption({
      service: radio.value,
      provider: radio.dataset.provider || radio.dataset.courier || '',
      costCents: Number(radio.dataset.cost || 0),
    });
  }

  // ---- Status / loading indicator ----
  function setLoading(loading, text = 'Menghitung ongkir…') {
    if (statusEl) statusEl.hidden = !loading;
    if (statusText) statusText.textContent = text;
    button.disabled = loading;
    button.setAttribute('aria-busy', loading ? 'true' : 'false');
  }

  // ---- Voucher ----
  function clearVoucher({ clearInput = false, message = 'Belum ada kode yang diterapkan.' } = {}) {
    voucherRequest += 1;
    voucherPending = false;
    voucherDiscount = 0;
    appliedVoucher = null;
    if (promotionButton) promotionButton.disabled = false;
    if (promotionRemove) promotionRemove.hidden = true;
    if (promotionMessage) {
      promotionMessage.textContent = message;
      delete promotionMessage.dataset.state;
    }
    if (clearInput && promotionInput) promotionInput.value = '';
    updateTotal();
  }

  function showVoucherSuccess(result) {
    if (!voucherDialog) return;
    const set = (selector, value) => {
      const el = voucherDialog.querySelectorAll(selector);
      el.forEach(node => { node.textContent = value; });
    };
    set('[data-voucher-code]', result.code || '');
    set('[data-voucher-type]', result.type_label || (result.type === 'percent' ? 'Persentase' : 'Nominal'));
    set('[data-voucher-value]', result.value_label || '');
    set('[data-voucher-minimum]', result.minimum_purchase_label || '');
    set('[data-voucher-discount]', result.discount_label || currencyFromCents(Number(result.discount_cents) || 0));
    set('[data-voucher-final]', result.final_total_label || '');
    if (typeof voucherDialog.showModal === 'function') {
      if (!voucherDialog.open) voucherDialog.showModal();
    } else {
      voucherDialog.setAttribute('open', '');
    }
  }

  promotionInput?.addEventListener('input', () => {
    clearVoucher();
  });

  promotionRemove?.addEventListener('click', () => {
    clearVoucher({ clearInput: true, message: 'Voucher dihapus. Belum ada kode yang diterapkan.' });
    promotionInput?.focus();
  });

  promotionButton?.addEventListener('click', async () => {
    if (voucherPending) return;
    const code = promotionInput.value.trim();
    if (!code) {
      promotionInput.focus();
      if (promotionMessage) promotionMessage.textContent = 'Masukkan kode voucher terlebih dahulu.';
      return;
    }
    const sequence = ++voucherRequest;
    voucherPending = true;
    voucherDiscount = 0;
    appliedVoucher = null;
    if (promotionRemove) promotionRemove.hidden = true;
    updateTotal();
    promotionButton.disabled = true;
    if (promotionMessage) {
      promotionMessage.textContent = 'Memeriksa kode voucher…';
      delete promotionMessage.dataset.state;
    }
    try {
      const response = await fetch(@json(route('checkout.promotion-quote')), {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ code, shipping_service: selectedOption?.service || '' }),
      });
      const result = await response.json();
      if (sequence !== voucherRequest) return;
      if (!response.ok) throw new Error(result.message || 'Kode voucher tidak tersedia.');
      voucherDiscount = Number(result.discount_cents) || 0;
      appliedVoucher = result;
      if (promotionInput) promotionInput.value = result.code || code;
      if (promotionRemove) promotionRemove.hidden = false;
      if (promotionMessage) {
        promotionMessage.textContent = 'Voucher ' + (result.code || code) + ' berhasil digunakan.';
        promotionMessage.dataset.state = 'success';
      }
      showVoucherSuccess(result);
    } catch (error) {
      if (sequence === voucherRequest) {
        voucherDiscount = 0;
        appliedVoucher = null;
        if (promotionRemove) promotionRemove.hidden = true;
        if (promotionMessage) {
          promotionMessage.textContent = error.message || 'Kode voucher tidak tersedia.';
          promotionMessage.dataset.state = 'error';
        }
      }
    } finally {
      if (sequence === voucherRequest) {
        voucherPending = false;
        promotionButton.disabled = false;
        updateTotal();
      }
    }
  });

  // Prevent double order submission from repeated clicks/Enter while the
  // checkout POST is in flight. The server still guards against duplicate
  // carts, but the UI should send only one request.
  form.addEventListener('submit', event => {
    if (checkoutSubmitting) {
      event.preventDefault();
      return;
    }
    checkoutSubmitting = true;
    if (submit) {
      submit.disabled = true;
      submit.dataset.originalLabel = submit.textContent;
      submit.textContent = 'Memproses pesanan…';
      submit.setAttribute('aria-busy', 'true');
    }
  });
  window.addEventListener('pageshow', () => {
    if (!checkoutSubmitting) return;
    checkoutSubmitting = false;
    if (submit) {
      submit.textContent = submit.dataset.originalLabel || 'Lanjut ke pembayaran';
      submit.removeAttribute('aria-busy');
      updateTotal();
    }
  });

  // ---- Loyalty points (Konsep 4: Visual Balance Meter with smooth easing & Enter support) ----
  function loyaltyCentsFor(points) {
    points = Math.max(0, Math.floor(Number(points) || 0));
    return Math.floor(points * loyaltyPer100 / 100) * 100;
  }

  const loyaltyMin = Number(loyaltyInput?.dataset.min || {{ (int) ($loyaltyMinRedeem ?? 100) }});
  const loyaltyMax = Number(loyaltyInput?.dataset.max || 0);
  const loyaltyBalance = Number(loyaltyInput?.dataset.balance || 0);
  const prefersReducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

  let meterDisplayPoints = 0;
  let meterAnimFrame = 0;

  function renderMeterLabels(usedPoints) {
    const used = Math.max(0, Math.min(Math.round(usedPoints), loyaltyBalance));
    const pct = loyaltyBalance > 0 ? Math.min(100, Math.round((used / loyaltyBalance) * 100)) : 0;
    const rem = Math.max(0, loyaltyBalance - used);
    if (loyaltyMeterUsed) loyaltyMeterUsed.textContent = 'Dipakai: ' + formatPts(used) + ' poin (' + pct + '%)';
    if (loyaltyMeterRemaining) loyaltyMeterRemaining.textContent = 'Sisa: ' + formatPts(rem) + ' poin';
  }

  function syncLoyaltyMeter(usedPoints, { immediate = false, preview = false } = {}) {
    const target = Math.max(0, Math.min(Math.floor(Number(usedPoints) || 0), loyaltyBalance));
    const pct = loyaltyBalance > 0 ? Math.min(100, (target / loyaltyBalance) * 100) : 0;

    if (loyaltyMeterFill) {
      loyaltyMeterFill.classList.toggle('is-preview', preview && target > 0);
      loyaltyMeterFill.style.width = pct.toFixed(2) + '%';
    }

    if (meterAnimFrame) {
      cancelAnimationFrame(meterAnimFrame);
      meterAnimFrame = 0;
    }

    if (immediate || prefersReducedMotion() || target === meterDisplayPoints) {
      meterDisplayPoints = target;
      renderMeterLabels(target);
      return;
    }

    const startVal = meterDisplayPoints;
    const delta = target - startVal;
    const duration = 380;
    const startTime = performance.now();

    const step = (now) => {
      const elapsed = now - startTime;
      const t = Math.min(1, elapsed / duration);
      // Ease-out cubic matching CSS cubic-bezier(0.22, 1, 0.36, 1)
      const eased = 1 - Math.pow(1 - t, 3);
      meterDisplayPoints = startVal + delta * eased;
      renderMeterLabels(meterDisplayPoints);
      if (t < 1) {
        meterAnimFrame = requestAnimationFrame(step);
      } else {
        meterDisplayPoints = target;
        renderMeterLabels(target);
        meterAnimFrame = 0;
      }
    };

    meterAnimFrame = requestAnimationFrame(step);
  }

  function triggerFooterAnimation() {
    if (!loyaltyActiveFooter || prefersReducedMotion()) return;
    loyaltyActiveFooter.classList.remove('is-animated');
    void loyaltyActiveFooter.offsetWidth;
    loyaltyActiveFooter.classList.add('is-animated');
  }

  function applyLoyaltyPoints(requested, { silentEmpty = false, immediate = false } = {}) {
    if (!loyaltyInput || !loyaltyDisplay) return;
    const raw = Math.max(0, Math.floor(Number(requested) || 0));

    if (raw <= 0) {
      loyaltyInput.value = '0';
      loyaltyDisplay.value = '';
      loyaltyDiscount = 0;
      syncLoyaltyMeter(0, { immediate, preview: false });
      if (loyaltyActiveFooter) loyaltyActiveFooter.hidden = true;
      if (loyaltyButton) loyaltyButton.textContent = 'Pakai';
      if (loyaltyMessage) {
        loyaltyMessage.hidden = false;
        if (!silentEmpty) {
          loyaltyMessage.textContent = '100 poin = ' + currencyFromCents(loyaltyPer100 * 100) + ' · Maks ' + formatPts(loyaltyMax) + ' poin. Ketik jumlah poin lalu tekan Enter atau klik Pakai.';
        }
      }
      updateTotal();
      return;
    }

    if (raw < loyaltyMin) {
      loyaltyInput.value = '0';
      loyaltyDiscount = 0;
      syncLoyaltyMeter(0, { immediate, preview: false });
      if (loyaltyActiveFooter) loyaltyActiveFooter.hidden = true;
      if (loyaltyButton) loyaltyButton.textContent = 'Pakai';
      if (loyaltyMessage) {
        loyaltyMessage.hidden = false;
        loyaltyMessage.textContent = 'Minimal ' + formatPts(loyaltyMin) + ' poin untuk ditukar.';
      }
      updateTotal();
      return;
    }

    const applied = Math.min(raw, loyaltyMax);
    const cents = loyaltyCentsFor(applied);

    loyaltyInput.value = String(applied);
    loyaltyDisplay.value = formatPts(applied);
    loyaltyDiscount = cents;
    syncLoyaltyMeter(applied, { immediate, preview: false });

    if (loyaltyActiveFooter && loyaltyActiveDiscount) {
      loyaltyActiveDiscount.textContent = 'Potongan aktif: −' + currencyFromCents(cents);
      loyaltyActiveFooter.hidden = false;
      if (!immediate) triggerFooterAnimation();
    }
    if (loyaltyButton) loyaltyButton.textContent = 'Perbarui';

    if (loyaltyMessage) {
      if (raw > loyaltyMax) {
        loyaltyMessage.hidden = false;
        loyaltyMessage.textContent = 'Disesuaikan ke batas maksimal pesanan ini (' + formatPts(loyaltyMax) + ' poin).';
      } else {
        loyaltyMessage.hidden = true;
      }
    }
    updateTotal();
  }

  loyaltyDisplay?.addEventListener('input', () => {
    const raw = parsePts(loyaltyDisplay.value);
    loyaltyDisplay.value = raw > 0 ? formatPts(raw) : '';
    if (loyaltyInput) loyaltyInput.value = '0';
    loyaltyDiscount = 0;
    if (loyaltyActiveFooter) loyaltyActiveFooter.hidden = true;
    if (loyaltyButton) loyaltyButton.textContent = 'Pakai';

    const preview = Math.min(raw, loyaltyMax);
    syncLoyaltyMeter(raw >= loyaltyMin ? preview : 0, { preview: true });

    if (loyaltyMessage) {
      loyaltyMessage.hidden = false;
      if (raw <= 0) {
        loyaltyMessage.textContent = '100 poin = ' + currencyFromCents(loyaltyPer100 * 100) + ' · Maks ' + formatPts(loyaltyMax) + ' poin. Ketik jumlah poin lalu tekan Enter atau klik Pakai.';
      } else if (raw < loyaltyMin) {
        loyaltyMessage.textContent = 'Minimal ' + formatPts(loyaltyMin) + ' poin untuk ditukar.';
      } else {
        const cents = loyaltyCentsFor(preview);
        loyaltyMessage.textContent = formatPts(preview) + ' poin = potongan ' + currencyFromCents(cents) + '. Tekan Enter atau klik "Pakai" untuk menerapkan.';
      }
    }
    updateTotal();
  });

  function isEnterKey(event) {
    return !event.isComposing && (event.key === 'Enter' || event.code === 'NumpadEnter' || event.keyCode === 13);
  }

  loyaltyDisplay?.addEventListener('keydown', event => {
    if (!isEnterKey(event)) return;
    event.preventDefault();
    event.stopPropagation();
    applyLoyaltyPoints(parsePts(loyaltyDisplay.value));
  });

  // Safety guard at form level so pressing Enter while focused on loyalty input never submits checkout
  form.addEventListener('keydown', event => {
    if (event.target === loyaltyDisplay && isEnterKey(event)) {
      event.preventDefault();
      applyLoyaltyPoints(parsePts(loyaltyDisplay.value));
    }
  });

  loyaltyButton?.addEventListener('click', () => {
    applyLoyaltyPoints(parsePts(loyaltyDisplay?.value));
  });

  loyaltyClearButton?.addEventListener('click', () => {
    applyLoyaltyPoints(0);
    loyaltyDisplay?.focus();
  });

  // Restore applied state if redirected back with old('loyalty_points')
  const initialPoints = Number(loyaltyInput?.value || 0);
  if (initialPoints >= loyaltyMin && loyaltyMax >= loyaltyMin) {
    applyLoyaltyPoints(initialPoints, { silentEmpty: true, immediate: true });
  } else {
    syncLoyaltyMeter(0, { immediate: true });
  }

  /* ---- Region chain: Province → City/District/Village (checkout) ----
   * Single source of truth: regionItems[name]. Sequence counters prevent stale
   * in-flight responses from overwriting newer data; children are disabled while
   * loading or before the parent is chosen. Errors are surfaced via status text.
   */
  let regionEndpoints = {};
  try { regionEndpoints = JSON.parse(form.dataset.regionEndpoints || '{}'); } catch { regionEndpoints = {}; }
  const regionSelects = {
    province: form.querySelector('[data-region-select="province"]'),
    city: form.querySelector('[data-region-select="city"]'),
    district: form.querySelector('[data-region-select="district"]'),
    village: form.querySelector('[data-region-select="village"]'),
  };
  const regionStatus = {
    province: form.querySelector('[data-region-status="province"]'),
    city: form.querySelector('[data-region-status="city"]'),
    district: form.querySelector('[data-region-status="district"]'),
    village: form.querySelector('[data-region-status="village"]'),
  };
  const regionItems = { province: [], city: [], district: [], village: [] };
  const levelRequests = { province: 0, city: 0, district: 0, village: 0 };
  const levelNames = ['province', 'city', 'district', 'village'];
  let provincesLoaded = false;

  function setRegionStatus(name, text, kind = '') {
    const el = regionStatus[name];
    if (!el) return;
    el.textContent = text || '';
    el.dataset.state = kind;
  }

  function setRegionDisabled(name, disabled) {
    const sel = regionSelects[name];
    if (sel) sel.disabled = Boolean(disabled);
  }

  function renderRegionOptions(name, selectedValue = '') {
    const sel = regionSelects[name];
    if (!sel) return;
    const items = regionItems[name];
    sel.innerHTML = '';
    const empty = document.createElement('option');
    empty.value = '';
    empty.textContent = items.length ? (sel.dataset.regionPlaceholder || 'Pilih') : 'Data tidak tersedia';
    sel.append(empty);
    for (const item of items) {
      const opt = document.createElement('option');
      opt.value = item.name;
      opt.textContent = item.name;
      if (item.postal_code) opt.dataset.postalCode = item.postal_code;
      sel.append(opt);
    }
    sel.disabled = items.length === 0;
    if (selectedValue && items.some(i => i.name === selectedValue)) sel.value = selectedValue;
  }

  async function fetchRegionLevel(name, url, selectedValue = '') {
    const seq = ++levelRequests[name];
    setRegionStatus(name, 'Memuat…', 'loading');
    setRegionDisabled(name, true);
    try {
      const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
      if (!response.ok) throw new Error('Gagal memuat data wilayah.');
      const payload = await response.json();
      const items = Array.isArray(payload?.data) ? payload.data : [];
      if (seq !== levelRequests[name]) return false; // superseded
      regionItems[name] = items;
      renderRegionOptions(name, selectedValue);
      if (!items.length) {
        setRegionStatus(name, 'Data wilayah tidak tersedia.', 'empty');
      } else {
        setRegionStatus(name, '', '');
      }
      setRegionDisabled(name, items.length === 0);
      return true;
    } catch (error) {
      if (seq !== levelRequests[name]) return false;
      setRegionStatus(name, error.message || 'Gagal memuat data wilayah.', 'error');
      setRegionDisabled(name, true);
      return false;
    }
  }

  function resetRegionLevels(fromLevel) {
    const start = levelNames.indexOf(fromLevel);
    if (start < 0) return;
    for (let i = start; i < levelNames.length; i += 1) {
      const level = levelNames[i];
      levelRequests[level] += 1; // invalidate any in-flight request for this level
      regionItems[level] = [];
      const sel = regionSelects[level];
      if (sel) {
        sel.innerHTML = '';
        const opt = document.createElement('option');
        opt.value = '';
        opt.textContent = i === start ? (sel.dataset.regionPlaceholder || 'Pilih') : 'Pilih induk wilayah terlebih dahulu';
        sel.append(opt);
        sel.disabled = true;
      }
      setRegionStatus(level, '', '');
    }
  }

  let provincesPromise = null;
  function ensureProvinces(force = false) {
    // Deduplicate concurrent province loads (saved address + manual init).
    if (provincesLoaded && !force) return Promise.resolve(true);
    if (provincesPromise && !force) return provincesPromise;
    const sel = regionSelects.province;
    if (!sel) return Promise.resolve(false);
    const endpoint = regionEndpoints[sel.dataset.regionEndpoint];
    if (!endpoint) return Promise.resolve(false);
    provincesPromise = (async () => {
      // Preserve a pre-rendered selection (old input or saved card) across the fetch.
      const current = sel.value;
      const ok = await fetchRegionLevel('province', endpoint, current);
      if (ok) provincesLoaded = true;
      if (ok && current && regionItems.province.some(i => i.name === current)) sel.value = current;
      return ok;
    })().finally(() => { provincesPromise = null; });
    return provincesPromise;
  }

  function findRegionByName(name, value) {
    return regionItems[name].find(item => item.name === value);
  }

  // Returns ids of an option's parent chain using the selected values.
  async function loadCityFor(provinceName, selectedCity = '') {
    const province = findRegionByName('province', provinceName);
    if (!province) return false;
    const endpoint = regionEndpoints[regionSelects.city.dataset.regionEndpoint];
    if (!endpoint) return false;
    const ok = await fetchRegionLevel('city', `${endpoint}?${regionSelects.city.dataset.regionParam}=${encodeURIComponent(province.id)}`, selectedCity);
    return ok;
  }

  async function loadDistrictFor(cityName, selectedDistrict = '') {
    const city = findRegionByName('city', cityName);
    if (!city) return false;
    const endpoint = regionEndpoints[regionSelects.district.dataset.regionEndpoint];
    if (!endpoint) return false;
    return fetchRegionLevel('district', `${endpoint}?${regionSelects.district.dataset.regionParam}=${encodeURIComponent(city.id)}`, selectedDistrict);
  }

  async function loadVillageFor(districtName, selectedVillage = '') {
    const district = findRegionByName('district', districtName);
    if (!district) return false;
    const endpoint = regionEndpoints[regionSelects.village.dataset.regionEndpoint];
    if (!endpoint) return false;
    return fetchRegionLevel('village', `${endpoint}?${regionSelects.village.dataset.regionParam}=${encodeURIComponent(district.id)}`, selectedVillage);
  }

  // Hydrate full chain from a saved address or old input (names from DB).
  async function loadRegionChain(provinceName, cityName, districtName, villageName) {
    resetRegionLevels('city');
    if (!provinceName) return;
    await ensureProvinces(true);
    if (regionSelects.province.value !== provinceName) regionSelects.province.value = provinceName;
    await loadCityFor(provinceName, cityName || '');
    if (cityName) {
      await loadDistrictFor(cityName, districtName || '');
      if (districtName) await loadVillageFor(districtName, villageName || '');
    }
  }

  regionSelects.province?.addEventListener('change', async () => {
    resetRegionLevels('city');
    const provinceName = regionSelects.province.value;
    if (provinceName) await loadCityFor(provinceName);
    scheduleRateRefresh();
  });

  regionSelects.city?.addEventListener('change', async () => {
    resetRegionLevels('district');
    const cityName = regionSelects.city.value;
    if (cityName) await loadDistrictFor(cityName);
    scheduleRateRefresh();
  });

  regionSelects.district?.addEventListener('change', async () => {
    resetRegionLevels('village');
    const districtName = regionSelects.district.value;
    if (districtName) await loadVillageFor(districtName);
    scheduleRateRefresh();
  });

  regionSelects.village?.addEventListener('change', () => {
    const option = regionSelects.village.selectedOptions[0];
    const postal = option?.dataset.postalCode;
    const postalInput = form.elements.namedItem('postal_code');
    if (postal && postalInput) postalInput.value = postal;
    scheduleRateRefresh();
  });

  // ---- Saved address cards ----
  const savedAddressCards = [...form.querySelectorAll('[data-address-card]')];
  function markSelectedCard(radio) {
    savedAddressCards.forEach(card => card.classList.toggle('is-selected', card.querySelector('input') === radio));
  }

  const checkoutGpsBtn = document.getElementById('checkout-gps-btn');
  const checkoutMapBtn = document.getElementById('checkout-map-btn');
  const checkoutLocStatus = document.getElementById('checkout-location-status');
  const instantPrompt = form.querySelector('[data-checkout-instant-prompt]');

  function hasCheckoutCoordinates() {
    const lat = latField?.value;
    const lng = lngField?.value;
    return Boolean(lat?.trim() && lng?.trim() && Math.abs(Number(lat)) <= 90 && Math.abs(Number(lng)) <= 180);
  }

  function syncCheckoutLocationStatus() {
    const hasCoordinates = hasCheckoutCoordinates();
    if (checkoutLocStatus) checkoutLocStatus.textContent = hasCoordinates ? 'Titik lokasi tersimpan' : 'Belum ditentukan';
    if (instantPrompt) instantPrompt.hidden = hasCoordinates;
    if (!hasCoordinates) rates.querySelector('input[value="instant-planet-shoes"]')?.closest('label')?.remove();
  }

  function setCoordinates(latitude, longitude) {
    const lat = latitude === undefined || latitude === null || latitude === '' ? '' : Number(latitude);
    const lng = longitude === undefined || longitude === null || longitude === '' ? '' : Number(longitude);
    if (latField) latField.value = Number.isFinite(lat) ? String(lat) : '';
    if (lngField) lngField.value = Number.isFinite(lng) ? String(lng) : '';
    syncCheckoutLocationStatus();
  }

  syncCheckoutLocationStatus();

  async function loadMapPickerModule() {
    if (window.__PLANET_SHOES_MAP_PICKER__) {
      return window.__PLANET_SHOES_MAP_PICKER__();
    }
    return null;
  }

  checkoutGpsBtn?.addEventListener('click', async () => {
    const picker = await loadMapPickerModule();
    if (!picker) return;
    checkoutGpsBtn.disabled = true;
    const result = await picker.requestGpsWithConsent({
      triggerEl: checkoutGpsBtn,
      onBeforeLocate: () => {
        if (checkoutLocStatus) checkoutLocStatus.textContent = 'Meminta izin browser dan mencari posisi GPS…';
      },
    });
    checkoutGpsBtn.disabled = false;
    if (!result.ok) {
      if (checkoutLocStatus) checkoutLocStatus.textContent = result.message;
      return;
    }
    if (checkoutLocStatus) checkoutLocStatus.textContent = result.message;
    picker.openMapLocationPicker({
      latitude: result.latitude,
      longitude: result.longitude,
      source: 'gps',
      accuracyMeters: result.accuracyMeters,
      initialStatus: result.message,
      initialTone: result.tone || 'success',
      triggerEl: checkoutGpsBtn,
      onConfirm: ({ latitude, longitude }) => {
        setCoordinates(latitude, longitude);
        scheduleRateRefresh();
      },
    });
  });

  async function openCheckoutMap(event) {
    const triggerEl = event.currentTarget;
    const picker = await loadMapPickerModule();
    if (!picker) return;
    const hasCoordinates = hasCheckoutCoordinates();
    picker.openMapLocationPicker({
      latitude: hasCoordinates ? Number(latField.value) : null,
      longitude: hasCoordinates ? Number(lngField.value) : null,
      source: 'map_pin',
      triggerEl,
      onConfirm: ({ latitude, longitude }) => {
        setCoordinates(latitude, longitude);
        if (triggerEl !== checkoutMapBtn && instantPrompt?.hidden) checkoutMapBtn?.focus();
        scheduleRateRefresh();
      },
    });
  }
  checkoutMapBtn?.addEventListener('click', openCheckoutMap);
  instantPrompt?.querySelector('button')?.addEventListener('click', openCheckoutMap);

  async function applySavedAddress(option) {
    const assign = (name, value) => {
      const field = form.elements.namedItem(name);
      if (field && value !== undefined && value !== null) field.value = value;
    };
    assign('recipient_name', option.dataset.recipientName);
    assign('recipient_phone', option.dataset.recipientPhone);
    assign('address', option.dataset.address);
    assign('notes', option.dataset.notes || '');
    assign('postal_code', option.dataset.postalCode);
    setCoordinates(option.dataset.latitude, option.dataset.longitude);

    // Reset and reload the region chain from this saved address.
    resetRegionLevels('city');
    const provinceName = option.dataset.province || '';
    if (provinceName) {
      await ensureProvinces(true);
      regionSelects.province.value = provinceName;
      await loadRegionChain(provinceName, option.dataset.city || '', option.dataset.district || '', option.dataset.village || '');
    }
    invalidateRates();
    scheduleRateRefresh();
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
    setCoordinates('', '');
    resetRegionLevels('province');
    await ensureProvinces(true);
    invalidateRates();
  }

  savedAddressCards.forEach(card => {
    const radio = card.querySelector('input[type=radio]');
    radio?.addEventListener('change', async () => {
      if (!radio.checked) return;
      markSelectedCard(radio);
      if (radio.value === '') {
        await clearManualFields();
        return;
      }
      await applySavedAddress(radio);
    });
  });

  // ---- Rate fetching: debounce + AbortController + cache ----
  const RATE_DEBOUNCE_MS = 500;
  const RATE_TIMEOUT_MS = 20000;

  let debounceTimer = null;
  let activeController = null;
  let rateRequestSequence = 0;
  const rateCache = new Map();
  let lastRateCacheKey = null;

  // A request key must reflect every field that changes the quoted rates:
  // the destination (incl. coordinates) plus the cart (item variants+qty).
  // The cart part comes from a server-rendered fingerprint on the form so
  // weight/dimension changes also invalidate.
  function rateRequestKey() {
    const fields = ['province', 'city', 'district', 'village', 'postal_code', 'address', 'latitude', 'longitude'];
    const parts = fields.map(name => String(form.elements.namedItem(name)?.value ?? ''));
    parts.push(form.dataset.cartFingerprint || '');
    return parts.join('|');
  }

  function invalidateRates() {
    // Cancel any in-flight request and clear cached quotes for the old key.
    rateRequestSequence++;
    if (activeController) activeController.abort();
    activeController = null;
    if (debounceTimer) { clearTimeout(debounceTimer); debounceTimer = null; }
    rateCache.clear();
    lastRateCacheKey = null;
    rates.replaceChildren();
    clearSelection();
    setLoading(false);
    updateTotal();
    if (message) message.textContent = 'Alamat berubah. Hitung ulang ongkir.';
  }

  // Address edits: debounce then auto-refresh rates (no button click needed).
  function scheduleRateRefresh() {
    invalidateRates();
    debounceTimer = setTimeout(() => { debounceTimer = null; requestRates({ auto: true }); }, RATE_DEBOUNCE_MS);
  }

  ['address', 'postal_code'].forEach(name => {
    const field = form.elements.namedItem(name);
    field?.addEventListener('input', scheduleRateRefresh);
    field?.addEventListener('blur', () => {
      if (debounceTimer) { clearTimeout(debounceTimer); debounceTimer = null; requestRates({ auto: true }); }
    });
  });

  // Coordinates are populated from saved addresses or explicit customer interaction
  // ("Gunakan Lokasi Saya" / "Pilih di Peta"). Never silently request browser GPS.

  // ---- Tiered shipping UI ----
  const COURIER_LOGOS = {
    grab: '/assets/courier-grab.svg',
    jnt: '/assets/courier-jnt.svg',
    jntcargo: '/assets/courier-jntcargo.svg',
    jne: '/assets/courier-jne.svg',
    gojek: '/assets/courier-gosend.svg',
    pos: '/assets/courier-pos.svg',
    instant: '/assets/courier-instant.svg',
  };
  const FALLBACK_LOGO = '/assets/courier-instant.svg';

  function logoMarkup(src, alt) {
    // `onerror` falls back to the local Planet Shoes mark so a missing logo
    // never leaves a broken image in the card.
    const safeSrc = src ? esc(src) : '';
    const safeAlt = esc(alt || '');
    return `<img class="is-loaded" src="${safeSrc}" alt="${safeAlt}" width="88" height="40" loading="lazy" decoding="async" data-logo onerror="this.onerror=null;this.src='${FALLBACK_LOGO}'">`;
  }

  function renderInstantCard(instant) {
    const card = document.createElement('label');
    card.className = 'checkout-option-card checkout-shipping-card instant-card';
    const checked = selectedOption?.service === 'instant-planet-shoes' ? 'checked' : '';
    const distLabel = instant.distance_km !== null && instant.distance_km !== undefined
      ? `${Number(instant.distance_km).toFixed(1).replace('.', ',')} km dari toko`
      : '';
    const radiusLabel = instant.max_radius_km ? `Maks. radius ${instant.max_radius_km} km` : 'Maks. radius 15 km';
    const metaLine = [distLabel, radiusLabel].filter(Boolean).join(' · ');
    const etaLine = instant.eta || 'Sesuai jam operasional toko';
    card.innerHTML = `
      <input type="radio" name="shipping_service" value="instant-planet-shoes" ${checked} data-provider="planet-shoes-instant" data-cost="0">
      <span class="courier-logo instant"><span class="logo-box">${logoMarkup('/assets/courier-instant.svg', '')}</span></span>
      <span class="checkout-option-copy">
        <strong class="courier-title">Instant Planet Shoes Purwokerto</strong>
        <span class="courier-desc">${esc(metaLine)}</span>
        <span class="courier-etd">${esc(etaLine)}</span>
      </span>
      <strong class="checkout-option-price">Rp 0</strong>`;
    const radio = card.querySelector('input');
    radio?.addEventListener('change', () => {
      if (!radio.checked) return;
      selectOption({ service: 'instant-planet-shoes', provider: 'planet-shoes-instant', costCents: 0 });
      rerenderSelected();
    });
    return card;
  }

  function renderCourierCard(courier, unavailableSet) {
    const logo = courier.logo_url || COURIER_LOGOS[courier.code] || '';
    const card = document.createElement('div');
    card.className = 'checkout-courier-card' + (courier.available ? '' : ' is-unavailable');
    card.dataset.courier = courier.code;

    const servicesId = 'checkout-services-' + courier.code;
    const serviceBadges = (courier.services || []).map(svc => {
      const isSelected = selectedOption?.service === svc.service;
      const iconSrc = svc.icon_url || logo || FALLBACK_LOGO;
      // ETA is the carrier's own estimate; when the API didn't supply one we
      // say so instead of showing an empty gap.
      const etd = svc.etd ? `Estimasi ${esc(svc.etd)}` : 'Estimasi belum tersedia dari kurir.';
      return `<div class="service-badge${isSelected ? ' selected' : ''}" data-service="${esc(svc.service)}" data-provider="${esc(courier.code)}" data-cost="${Number(svc.price || 0)}">
          <label class="service-badge-hit">
            <input type="radio" name="shipping_service_tier" value="${esc(svc.service)}" ${isSelected ? 'checked' : ''}>
            <span class="service-badge-icon"><img class="is-loaded" src="${esc(iconSrc)}" alt="${esc(svc.service_name || '')}" width="64" height="40" loading="lazy" decoding="async" onerror="this.onerror=null;this.src='${esc(logo || FALLBACK_LOGO)}'"></span>
            <span class="service-badge-info">
              <span class="svc-name">${esc(svc.service_name)}</span>
              <span class="svc-etd">${etd}</span>
            </span>
            <span class="svc-price">${esc(svc.price_rupiah || '—')}</span>
          </label>
          <details class="svc-detail">
            <summary>Info</summary>
            <span>${esc(svc.description || 'Informasi layanan belum tersedia.')}</span>
            ${svc.service_note ? `<span class="svc-note">${esc(svc.service_note)}</span>` : ''}
            ${svc.description_api && svc.description_api !== svc.description ? `<span class="svc-api-note">Catatan kurir: ${esc(svc.description_api)}</span>` : ''}
            ${svc.available_for_insurance && !svc.requires_insurance ? `<span class="svc-insurance">Asuransi tersedia${svc.insurance_fee ? ' · ' + currencyFromCents(Number(svc.insurance_fee) * 100) : ''}</span>` : ''}
          </details>
        </div>`;
    }).join('');

    card.innerHTML = `
      <button type="button" class="courier-head" aria-expanded="false" aria-controls="${esc(servicesId)}">
        <span class="courier-logo ${esc(courier.code)}"><span class="logo-box">${logoMarkup(logo, '')}</span><span>${esc(courier.name)}<small class="courier-selected-service" hidden></small></span></span>
        <span class="courier-chevron" aria-hidden="true"></span>
      </button>
      <div id="${esc(servicesId)}" class="courier-services" hidden>${serviceBadges}</div>`;

    const heading = card.querySelector('.courier-head');
    const services = card.querySelector('.courier-services');
    const setExpanded = (expanded) => {
      heading.setAttribute('aria-expanded', String(expanded));
      services.hidden = !expanded;
    };
    setExpanded((courier.services || []).some(svc => svc.service === selectedOption?.service));
    heading.addEventListener('click', () => setExpanded(services.hidden));

    if (courier.available) {
      card.addEventListener('change', event => {
        const input = event.target.closest('.service-badge input[type=radio]');
        if (!input) return;
        const badge = input.closest('.service-badge');
        const key = badge.dataset.service;
        if (unavailableSet.has(String(key).split(':').pop())) {
          input.checked = false;
          return;
        }
        selectOption({
          service: key,
          provider: badge.dataset.provider || courier.code,
          costCents: Number(badge.dataset.cost || 0),
        });
        rerenderSelected();
      });
    }

    return card;
  }

  let lastGroupedPayload = null;

  function rerenderSelected() {
    // Re-apply `.selected` / `:checked` classes without refetching.
    rates.querySelectorAll('.service-badge').forEach(badge => {
      const active = selectedOption?.service === badge.dataset.service;
      badge.classList.toggle('selected', active);
      const input = badge.querySelector('input[type=radio]');
      if (input) input.checked = active;
    });
    rates.querySelectorAll('.instant-card input[type=radio]').forEach(input => {
      input.checked = selectedOption?.service === 'instant-planet-shoes';
    });
    rates.querySelectorAll('.instant-card').forEach(card => card.classList.toggle('selected', selectedOption?.service === 'instant-planet-shoes'));
    rates.querySelectorAll('.checkout-courier-card').forEach(card => {
      const active = card.querySelector('.service-badge.selected');
      const summary = card.querySelector('.courier-selected-service');
      summary.hidden = !active;
      summary.textContent = active
        ? [active.querySelector('.svc-name')?.textContent, active.querySelector('.svc-price')?.textContent].join(' · ')
        : '';
      card.classList.toggle('selected', Boolean(active));
    });
    updateTotal();
  }

  function renderTieredRates(result) {
    lastGroupedPayload = result;
    rates.replaceChildren();

    // 1. Instant Planet Shoes (internal, free, distance-gated)
    const hasInstant = hasCheckoutCoordinates() && !!result.instant?.available;
    if (hasInstant) {
      rates.append(renderInstantCard(result.instant));
    } else if (result.instant && (!instantPrompt || instantPrompt.hidden)) {
      const note = document.createElement('p');
      note.className = 'checkout-field-note instant-note';
      note.textContent = 'Instant Planet Shoes: ' + (result.instant.reason || 'tidak tersedia untuk alamat ini.');
      rates.append(note);
    }

    // 2. Courier tier (Grab / J&T / JNE / J&T Cargo)
    const couriers = (result.grouped?.couriers || []).filter(c => c.available);
    if (couriers.length > 0) {
      const tierHeader = document.createElement('p');
      tierHeader.className = 'tier-header';
      tierHeader.textContent = 'Pilih kurir';
      rates.append(tierHeader);
      couriers.forEach(courier => {
        const unavailableSet = new Set(courier.unavailable_services || []);
        rates.append(renderCourierCard(courier, unavailableSet));
      });
    } else if (result.carrier_notice) {
      const notice = document.createElement('p');
      notice.className = 'checkout-field-note instant-note';
      notice.textContent = 'Kurir reguler sementara tidak tersedia: ' + result.carrier_notice;
      rates.append(notice);
    }

    const flatRates = couriers.length === 0 && Array.isArray(result.rates)
      ? result.rates.filter(rate => rate.service !== 'instant-planet-shoes')
      : [];
    if (flatRates.length > 0) {
      flatRates.forEach(rate => {
        const card = document.createElement('label');
        card.className = 'checkout-option-card checkout-shipping-card';
        const checked = selectedOption?.service === rate.service ? 'checked' : '';
        card.innerHTML = `<input type="radio" name="shipping_service" value="${esc(rate.service)}" data-cost="${Number(rate.cost_cents || 0)}" data-provider="${esc(rate.provider || '')}" ${checked}><span class="checkout-option-copy"><strong>${esc(rate.label || rate.service)}</strong>${rate.is_mock ? '<span>(MOCK DEVELOPMENT)</span>' : ''}</span><strong class="checkout-option-price">${esc(rate.cost || currencyFromCents(Number(rate.cost_cents || 0)))}</strong>`;
        rates.append(card);
      });
    } else if (!hasInstant && couriers.length === 0) {
      const noCourier = document.createElement('p');
      noCourier.className = 'muted';
      noCourier.textContent = 'Tidak ada layanan tersedia untuk alamat tujuan.';
      rates.append(noCourier);
    }

    rerenderSelected();
  }

  async function requestRates({ auto = false } = {}) {
    // Region selects are temporarily disabled while the saved address loads.
    // Disabled fields would be omitted from FormData even if they have values.
    if (auto) {
      if (!destinationComplete()) return;
    } else {
      const fields = ['province', 'city', 'district', 'village'];
      for (const field of fields) {
        const el = form.elements.namedItem(field);
        if (el?.disabled) return;
        if (el && typeof el.reportValidity === 'function' && !el.reportValidity()) return;
      }
    }

    if (rateCache.has(rateRequestKey())) {
      const cached = rateCache.get(rateRequestKey());
      renderTieredRates(cached);
      if (message) message.textContent = 'Pilih layanan pengiriman.';
      return;
    }

    if (activeController) activeController.abort();
    const controller = new AbortController();
    activeController = controller;
    const sequence = ++rateRequestSequence;
    const key = rateRequestKey();

    setLoading(true, 'Menghitung ongkir…');
    if (message) message.textContent = '';

    if (sequence !== rateRequestSequence) return;
    const timeoutId = setTimeout(() => controller.abort(), RATE_TIMEOUT_MS);
    const payload = Object.fromEntries(new FormData(form));
    // Never submit the voucher code to the rates endpoint.
    delete payload.promotion_code;
    delete payload.checkout_token;
    delete payload.terms;

    try {
      const response = await fetch(@json(route('checkout.shipping-rates')), {
        method: 'POST',
        credentials: 'same-origin',
        signal: controller.signal,
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(payload),
      });
      const result = await response.json();
      if (sequence !== rateRequestSequence) return; // superseded
      if (!response.ok) throw new Error(result.message || 'Ongkir tidak dapat dihitung.');
      if (key !== rateRequestKey()) return; // address/cart changed during fetch

      rateCache.set(key, result);
      lastRateCacheKey = key;
      renderTieredRates(result);

      const hasService = !!result.instant?.available || (result.grouped?.couriers || []).some(c => c.available) || (Array.isArray(result.rates) && result.rates.length > 0);
      message.textContent = hasService ? 'Pilih layanan pengiriman.' : 'Tidak ada layanan tersedia untuk alamat tujuan.';
    } catch (error) {
      if (sequence !== rateRequestSequence) return;
      message.textContent = error.name === 'AbortError'
        ? 'Waktu permintaan habis. Hitung ongkir lagi.'
        : error.message || 'Ongkir tidak dapat dihitung. Coba lagi.';
      rates.replaceChildren();
      clearSelection();
    } finally {
      clearTimeout(timeoutId);
      if (sequence === rateRequestSequence) setLoading(false);
    }
  }
  function forceRateRefresh() {
    invalidateRates();
    requestRates({ auto: false });
  }

  button.addEventListener('click', forceRateRefresh);

  // Sync hidden shipping_service/provider whenever a radio changes (server
  // rendered fallback view).
  rates.addEventListener('change', event => {
    const radio = event.target.closest('input[name="shipping_service"]');
    if (radio) selectFromRadio(radio);
  });

  // ---- Initial state ----
  // The server renders prefilled region names (saved address or old input) as
  // the selected option of each <select>. Populate the dependent selects from
  // that selection so the form is consistent on load.
  async function hydrateRegionsFromPrefill() {
    const provinceName = regionSelects.province?.value || '';
    await ensureProvinces(true);
    if (!provinceName) return;
    if (!regionSelects.province.value) regionSelects.province.value = provinceName;
    const already = regionSelects.city?.value || '';
    if (already) {
      // Full chain pre-rendered (old input): rebuild lower levels from DB data.
      await loadRegionChain(
        provinceName,
        regionSelects.city.value,
        regionSelects.district?.value || '',
        regionSelects.village?.value || '',
      );
      return;
    }
    await loadCityFor(provinceName);
  }

  const initialRadio = form.querySelector('[data-address-card] input[type=radio]:checked');
  if (initialRadio && initialRadio.value !== '') {
    markSelectedCard(initialRadio);
    await applySavedAddress(initialRadio);
  } else {
    // Manual entry (guest or "alamat lain"): restore any server-rendered
    // prefill (old input after a validation error) without overwriting it.
    await hydrateRegionsFromPrefill();
  }

  // Restore a server-rendered preselected rate (old() refill) into the state.
  selectFromRadio(rates.querySelector('input[name="shipping_service"]:checked'));
  updateTotal();

  // On first load, if the destination region is already complete (saved
  // address or old input), fetch rates once so the customer is not forced to
  // press a button. Debounced to let the region chain settle.
  function destinationComplete() {
    return ['province', 'city', 'district', 'village'].every(name => {
      const el = form.elements.namedItem(name);
      return el && !el.disabled && String(el.value || '').trim() !== '';
    });
  }

  if (destinationComplete() && rates.children.length === 0) {
    debounceTimer = setTimeout(() => { debounceTimer = null; requestRates({ auto: true }); }, RATE_DEBOUNCE_MS);
  }
})();
</script>
</body></html>
