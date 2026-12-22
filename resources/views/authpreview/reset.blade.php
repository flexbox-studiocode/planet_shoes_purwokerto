<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page customer-section-one customer-section-two section-two-auth" data-page="reset-password" data-auth-demo="reset">
@include('partials.header')
<main id="main" class="account-layout">
  @include('partials.accountart')
  <section class="account-content" aria-labelledby="account-title">
    <div class="account-form-shell">
      <p class="account-demo-step">Langkah 3 dari 3</p>
      <h1 id="account-title">Buat kata sandi baru</h1>
      <p class="account-intro">Kode telah diverifikasi untuk <span data-demo-email translate="no">—</span>. Buat kata sandi baru untuk melanjutkan simulasi.</p>
      @include('authpreview.notice')
      <form class="account-form" data-demo-form data-account-form="reset" method="post" action="/akun/reset-kata-sandi">
        <div class="account-field">
          <label for="account-password">Kata sandi baru</label>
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
        <button class="button account-submit" type="submit" disabled>Simpan kata sandi</button>
      </form>
      <p class="account-status account-errors" data-demo-status role="alert" hidden></p>
      <p class="account-switch"><a href="/akun/lupa-kata-sandi" data-demo-restart>Mulai ulang reset</a></p>
    </div>
  </section>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
