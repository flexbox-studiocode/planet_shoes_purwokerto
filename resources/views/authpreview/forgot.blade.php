<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page customer-section-one customer-section-two section-two-auth" data-page="forgot-password" data-auth-demo="forgot">
@include('partials.header')
<main id="main" class="account-layout">
  @include('partials.accountart')
  <section class="account-content" aria-labelledby="account-title">
    <div class="account-form-shell">
      <p class="account-demo-step">Langkah 1 dari 3</p>
      <h1 id="account-title">Lupa kata sandi?</h1>
      <p class="account-intro">Masukkan email akunmu untuk mendapatkan kode reset kata sandi.</p>
      @include('authpreview.notice')
      <form class="account-form" data-demo-form method="post" action="/akun/lupa-kata-sandi">
        <div class="account-field">
          <label for="forgot-email">Email</label>
          <input id="forgot-email" name="email" type="email" required autocomplete="email" maxlength="254" inputmode="email" autocapitalize="none" spellcheck="false">
        </div>
        <button class="button account-submit" type="submit" disabled>Kirim kode</button>
      </form>
      <p class="account-status" data-demo-status role="status" hidden></p>
      <p class="account-switch"><a href="/masuk">Kembali ke halaman masuk</a></p>
    </div>
  </section>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
