<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page customer-section-one customer-section-two section-two-auth" data-page="login" data-auth-demo="login">
@include('partials.header')
<main id="main" class="account-layout">
  @include('partials.accountart')
  <section class="account-content" aria-labelledby="account-title">
    <div class="account-form-shell">
      <h1 id="account-title">Masuk akun</h1>
      <p class="account-intro">Gunakan email yang terdaftar di Planet Shoes.</p>
      @include('authpreview.notice')
      <p class="account-status" data-demo-status role="status" hidden></p>
      <form class="account-form" method="post" action="/masuk" data-account-form="login">
        @csrf
        <div class="account-field">
          <label for="account-email">Email</label>
          <input id="account-email" name="email" type="email" autocomplete="email" required>
        </div>
        <div class="account-field">
          <label for="account-password">Kata sandi</label>
          <div class="account-password">
            <input id="account-password" name="password" type="password" autocomplete="current-password" required>
            <button type="button" data-password-toggle="account-password" aria-controls="account-password" aria-pressed="false" aria-label="Tampilkan kata sandi">Lihat</button>
          </div>
        </div>
        <div class="account-options">
          <label class="account-check">
            <input type="checkbox" name="remember" value="1" checked> Ingat saya
          </label>
          <a class="text-button" href="/akun/lupa-kata-sandi">Lupa kata sandi?</a>
        </div>
        <button class="button account-submit" type="submit" disabled>Masuk</button>
        <div class="account-divider">atau</div>
        <a class="button account-guest" href="/katalog">Lanjut belanja tanpa akun</a>
      </form>
      <p class="account-switch">Belum punya akun? <a href="/daftar">Daftar</a></p>
    </div>
  </section>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
