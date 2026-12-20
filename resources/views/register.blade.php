<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page customer-section-one customer-section-two section-two-auth" data-page="register">
@include('partials.header')
<main id="main" class="account-layout">
  @include('partials.accountart')
  <section class="account-content" aria-labelledby="account-title">
    <div class="account-form-shell">
      <h1 id="account-title">Buat akun</h1>
      <p class="account-intro">Isi data berikut untuk membuat akun Planet Shoes.</p>
      <form class="account-form" method="post" action="/daftar" data-account-form="register">
        @csrf
        <div class="account-field">
          <label for="account-name">Nama lengkap</label>
          <input id="account-name" name="name" type="text" required autocomplete="name">
        </div>
        <div class="account-field">
          <label for="account-email">Email</label>
          <input id="account-email" name="email" type="email" autocomplete="email" required>
        </div>
        <div class="account-field">
          <label for="account-password">Kata sandi</label>
          <div class="account-password">
            <input id="account-password" name="password" type="password" required minlength="8">
            <button type="button" data-password-toggle="account-password" aria-controls="account-password" aria-pressed="false" aria-label="Tampilkan kata sandi">Lihat</button>
          </div>
          <p class="account-field-hint" id="password-hint">Minimal 8 karakter, sertakan huruf dan angka.</p>
        </div>
        <div class="account-field">
          <label for="account-confirm">Konfirmasi kata sandi</label>
          <div class="account-password">
            <input id="account-confirm" name="password_confirmation" type="password" required>
            <button type="button" data-password-toggle="account-confirm" aria-controls="account-confirm" aria-pressed="false" aria-label="Tampilkan konfirmasi kata sandi">Lihat</button>
          </div>
        </div>
        <label class="account-check account-consent">
          <input name="terms" type="checkbox" value="1" required>
          Saya menyetujui ketentuan belanja dan kebijakan privasi.
        </label>
        <button class="button account-submit" type="submit">Daftar</button>
      </form>
      <p class="account-status" id="account-status" role="status" hidden></p>
      <p class="account-switch">Sudah punya akun? <a href="/masuk">Masuk</a></p>
    </div>
  </section>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
