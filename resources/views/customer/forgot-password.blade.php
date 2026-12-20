<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page customer-section-one customer-section-two section-two-auth" data-page="forgot-password">
@include('partials.header')
@if(session('status'))
<main id="main" class="wrap section-two-reset">
  <section aria-labelledby="reset-confirmation-title">
    <img class="section-one-state-icon" data-asset="a9189eeb394f07fb.svg" alt="">
    <h1 id="reset-confirmation-title">Periksa emailmu</h1>
    <p class="muted" role="status">Jika email terdaftar, tautan pengaturan ulang kata sandi akan dikirim ke alamat tersebut.</p>
    <p class="checkout-info-banner">Belum menerima email? Periksa folder spam sebelum mencoba lagi.</p>
    <a class="button checkout-primary-btn" href="{{ route('customer.login') }}">Kembali ke halaman masuk</a>
    <a class="text-link" href="{{ route('customer.password.request') }}">Kirim ulang tautan</a>
  </section>
</main>
@else
<main id="main" class="account-layout">
  @include('partials.accountart')
  <section class="account-content" aria-labelledby="account-title">
    <div class="account-form-shell">
      <h1 id="account-title">Lupa kata sandi?</h1>
      <p class="account-intro">Masukkan email yang terdaftar. Kami akan mengirim tautan untuk membuat kata sandi baru.</p>

      @if ($errors->any())
        <div class="account-status account-errors" role="alert">
          <ul>
            @foreach ($errors->all() as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      <form class="account-form" method="post" action="{{ route('customer.password.email') }}">
        @csrf
        <div class="account-field">
          <label for="forgot-email">Email</label>
          <input id="forgot-email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email">
        </div>
        <button class="button account-submit" type="submit">Kirim tautan reset</button>
      </form>
      <p class="account-switch"><a href="{{ route('customer.login') }}">Kembali ke halaman masuk</a></p>
    </div>
  </section>
</main>
@endif
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
