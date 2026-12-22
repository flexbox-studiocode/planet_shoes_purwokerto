<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page customer-section-one customer-section-two section-two-auth" data-page="register" data-auth-demo="register">
@include('partials.header')
<main id="main" class="account-layout">
  @include('partials.accountart')
  <section class="account-content" aria-labelledby="account-title">
    <div class="account-form-shell">
      <p class="account-demo-step">Langkah 1 dari 2</p>
      <h1 id="account-title">Buat akun</h1>
      <p class="account-intro">Isi formulir dan verifikasi email untuk menyelesaikan pendaftaran.</p>
      @include('authpreview.notice')
      <form class="account-form" method="post" action="/daftar" data-account-form="register">
        @csrf
        <div class="account-field">
          <label for="account-name">Nama lengkap</label>
          <input id="account-name" name="name" type="text" required autocomplete="name" maxlength="100">
        </div>
        <div class="account-field">
          <label for="account-email">Email</label>
          <input id="account-email" name="email" type="email" autocomplete="email" required>
        </div>
        <div class="account-field">
          <label for="account-password">Kata sandi</label>
          <div class="account-password">
          <input id="account-password" name="password" type="password" required minlength="8" autocomplete="new-password" aria-describedby="password-hint">
            <button type="button" data-password-toggle="account-password" aria-controls="account-password" aria-pressed="false" aria-label="Tampilkan kata sandi">Lihat</button>
          </div>
          <p class="account-field-hint" id="password-hint">Minimal 8 karakter, sertakan huruf dan angka.</p>
        </div>
        <div class="account-field">
          <label for="account-confirm">Konfirmasi kata sandi</label>
          <div class="account-password">
            <input id="account-confirm" name="password_confirmation" type="password" required autocomplete="new-password">
            <button type="button" data-password-toggle="account-confirm" aria-controls="account-confirm" aria-pressed="false" aria-label="Tampilkan konfirmasi kata sandi">Lihat</button>
          </div>
        </div>
        <label class="account-check account-consent">
          <input name="terms" type="checkbox" value="1" required>
          <span>Saya menyetujui <a href="/syarat-dan-ketentuan" target="_blank" rel="noopener">Syarat dan Ketentuan</a> serta telah membaca <a href="/kebijakan-privasi" target="_blank" rel="noopener">Kebijakan Privasi</a>.</span>
        </label>
        <button class="button account-submit" type="submit" disabled>Buat akun</button>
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
