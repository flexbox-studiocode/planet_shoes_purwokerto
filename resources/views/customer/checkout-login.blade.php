<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="checkout-login" class="customer-section-one">@include('partials.header')
<main id="main" class="section-one-login">
  @include('partials.checkoutshippingstep')
  <section class="wrap checkout-login-split" aria-labelledby="checkout-login-title">
    <aside class="checkout-login-brand">
      <div class="checkout-login-brand-logo">
        <img src="/assets/551d40425f15fd56.webp" alt="Planet Shoes" width="132" height="44" decoding="async">
      </div>
      <div class="checkout-login-brand-copy">
        <p class="checkout-login-brand-eyebrow">CHECKOUT AMAN</p>
        <h2>CHECKOUT LEBIH AMAN &amp; TERLACAK.</h2>
        <p>Keranjangmu tetap tersimpan saat masuk atau membuat akun.</p>
        <ul class="checkout-login-perks">
          <li><svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10.5l4 4L16 6"/></svg><span>Produk &amp; ukuran tidak hilang</span></li>
          <li><svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10.5l4 4L16 6"/></svg><span>Simpan alamat pengiriman</span></li>
          <li><svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10.5l4 4L16 6"/></svg><span>Lacak resi &amp; beri ulasan</span></li>
        </ul>
      </div>
    </aside>
    <div class="checkout-login-card">
      <span class="checkout-login-pill">MASUK AKUN</span>
      <h1 id="checkout-login-title">Masuk untuk checkout</h1>
      <p class="checkout-login-subtitle">Masuk untuk melihat status pembayaran dan riwayat pesanan melalui akunmu.</p>
      @if($errors->any())<div class="admin-errors" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
      <form method="post" action="{{ route('customer.login.submit') }}" class="checkout-login-form">
        @csrf
        <label class="checkout-login-field">
          <span>Email</span>
          <input name="email" type="email" value="{{ old('email') }}" autocomplete="email" placeholder="nama@email.com" required>
        </label>
        <label class="checkout-login-field">
          <span class="checkout-login-label-row">
            <span>Kata sandi</span>
            <a class="text-link" href="{{ route('customer.password.request') }}">Lupa kata sandi?</a>
          </span>
          <input name="password" type="password" autocomplete="current-password" placeholder="Masukkan kata sandi" required>
        </label>
        <button class="button checkout-login-submit" type="submit">Masuk &amp; lanjut checkout</button>
      </form>
      <p class="checkout-login-footer">Belum punya akun? <a class="text-link" href="{{ route('customer.register') }}">Daftar</a></p>
      <p class="checkout-login-note">Wajib masuk untuk membuat pesanan.</p>
    </div>
  </section>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
