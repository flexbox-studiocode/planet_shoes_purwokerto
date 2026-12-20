<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="checkout-login" class="customer-section-one">@include('partials.header')
<main id="main" class="section-one-login">
  @include('partials.checkoutshippingstep')
  <section class="wrap checkout-status-card">
    <img data-asset="6fbe0ee7b00862dc.svg" class="section-one-state-icon" alt="">
    <h1>Masuk untuk checkout</h1>
    <p class="muted">Masuk untuk melihat status pembayaran dan riwayat pesanan melalui akunmu.</p>
    <p class="checkout-info-banner">Keranjangmu tetap tersimpan saat masuk atau membuat akun.</p>
    @if($errors->any())<div class="admin-errors" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <form method="post" action="{{ route('customer.login.submit') }}" class="checkout-form section-one-login-form">
      @csrf
      <label>Email<input name="email" type="email" value="{{ old('email') }}" autocomplete="email" required></label>
      <label>Kata sandi<input name="password" type="password" autocomplete="current-password" required></label>
      <a class="text-link" href="{{ route('customer.password.request') }}">Lupa kata sandi?</a>
      <button class="button checkout-primary-btn" type="submit">Masuk &amp; lanjut checkout</button>
      <a class="text-link" href="{{ route('customer.register') }}">Belum punya akun? Daftar</a>
      <a class="text-link" href="{{ route('checkout.show') }}">Lanjut sebagai tamu</a>
    </form>
  </section>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
