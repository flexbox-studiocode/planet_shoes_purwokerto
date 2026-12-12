<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page" data-page="login">
@include('partials.notice')
@include('partials.header')
<main id="main" class="account-layout">
  @include('partials.accountart')
  <section class="account-content" aria-labelledby="account-title">
    <div class="account-form-shell">
      <h1 id="account-title">Masuk akun</h1>
      <p class="account-intro">Gunakan email yang terdaftar di Planet Shoes.</p>
      <form class="account-form" data-account-form="login" autocomplete="off">
        <div class="account-field"><label for="account-email">Email</label><input id="account-email" type="email" autocomplete="off" required maxlength="254" inputmode="email" autocapitalize="none" spellcheck="false"></div>
        <div class="account-field"><label for="account-password">Kata sandi</label><div class="account-password"><input id="account-password" type="password" autocomplete="off" required><button type="button" data-password-toggle="account-password" aria-controls="account-password" aria-pressed="false" aria-label="Tampilkan kata sandi">Lihat</button></div></div>
        <div class="account-options"><label class="account-check"><input type="checkbox">Ingat saya</label><button type="button" class="text-button" data-account-help>Lupa kata sandi?</button></div>
        <button class="button account-submit" type="button" data-account-submit>Masuk</button>
        <p class="account-status" id="account-status" role="status" hidden></p>
        <div class="account-divider"><span>atau</span></div>
        <a class="button account-guest" href="/katalog">Lanjut belanja tanpa akun</a>
      </form>
      <p class="account-switch">Belum punya akun? <a href="/daftar">Daftar</a></p>
      <p class="account-preview">Pratinjau formulir. Masuk akun belum diaktifkan.<br>Jangan gunakan kata sandi asli.</p>
      <noscript><p class="account-preview">Aktifkan JavaScript untuk mencoba interaksi formulir.</p></noscript>
    </div>
  </section>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
