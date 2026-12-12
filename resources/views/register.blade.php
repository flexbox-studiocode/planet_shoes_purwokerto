<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page" data-page="register">
@include('partials.notice')
@include('partials.header')
<main id="main" class="account-layout">
  @include('partials.accountart')
  <section class="account-content" aria-labelledby="account-title">
    <div class="account-form-shell">
      <h1 id="account-title">Buat akun</h1>
      <p class="account-intro">Isi data berikut untuk membuat akun Planet Shoes.</p>
      <form class="account-form" data-account-form="register" autocomplete="off">
        <div class="account-field"><label for="account-name">Nama lengkap</label><input id="account-name" type="text" autocomplete="off" required maxlength="100"></div>
        <div class="account-field"><label for="account-email">Email</label><input id="account-email" type="email" autocomplete="off" required maxlength="254" inputmode="email" autocapitalize="none" spellcheck="false"></div>
        <div class="account-field"><label for="account-password">Kata sandi</label><div class="account-password"><input id="account-password" type="password" autocomplete="off" required minlength="8" pattern="(?=.*[0-9]).{8,}" aria-describedby="password-hint"><button type="button" data-password-toggle="account-password" aria-controls="account-password" aria-pressed="false" aria-label="Tampilkan kata sandi">Lihat</button></div><p class="account-field-hint" id="password-hint">Gunakan minimal 8 karakter, termasuk angka.</p></div>
        <div class="account-field"><label for="account-confirm">Konfirmasi kata sandi</label><div class="account-password"><input id="account-confirm" type="password" autocomplete="off" required><button type="button" data-password-toggle="account-confirm" aria-controls="account-confirm" aria-pressed="false" aria-label="Tampilkan konfirmasi kata sandi">Lihat</button></div></div>
        <label class="account-check account-consent"><input type="checkbox" required>Saya menyetujui ketentuan belanja dan kebijakan privasi.</label>
        <button class="button account-submit" type="button" data-account-submit>Daftar</button>
        <p class="account-status" id="account-status" role="status" hidden></p>
      </form>
      <p class="account-switch"><a href="/masuk">Kembali ke halaman masuk</a></p>
      <p class="account-preview">Pratinjau formulir. Pendaftaran belum diaktifkan.<br>Jangan gunakan kata sandi asli.</p>
      <noscript><p class="account-preview">Aktifkan JavaScript untuk mencoba interaksi formulir.</p></noscript>
    </div>
  </section>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
