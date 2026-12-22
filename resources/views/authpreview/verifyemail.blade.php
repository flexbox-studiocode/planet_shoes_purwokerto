<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page customer-section-one customer-section-two section-two-auth" data-page="verify-email" data-auth-demo="verify-register">
@include('partials.header')
<main id="main" class="account-layout">
  @include('partials.accountart')
  <section class="account-content" aria-labelledby="account-title">
    <div class="account-form-shell">
      <p class="account-demo-step">Langkah 2 dari 2</p>
      <h1 id="account-title">Verifikasi email</h1>
      <p class="account-intro">Masukkan 6 digit kode verifikasi untuk menyelesaikan pendaftaran.</p>
      @include('authpreview.otpform')
      <p class="account-switch"><a href="/daftar" data-demo-restart>Ubah email</a></p>
    </div>
  </section>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
