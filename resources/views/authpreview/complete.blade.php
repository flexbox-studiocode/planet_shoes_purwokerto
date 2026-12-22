<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page customer-section-one customer-section-two section-two-auth" data-page="registration-complete" data-auth-demo="complete">
@include('partials.header')
<main id="main" class="account-layout">
  @include('partials.accountart')
  <section class="account-content" aria-labelledby="account-title">
    <div class="account-form-shell account-demo-complete" data-demo-complete hidden>
      <span class="account-demo-success-icon" aria-hidden="true">✓</span>
      <p class="account-demo-step">Langkah 2 dari 2 selesai</p>
      <h1 id="account-title">Email berhasil diverifikasi!</h1>
      <p class="account-intro">Selamat datang di Planet Shoes. Simulasi pendaftaran dengan <span data-demo-email translate="no">—</span> telah selesai.</p>
      @include('authpreview.notice')
      <div class="account-form"><a class="button account-submit" href="/katalog" data-demo-restart>Mulai belanja</a></div>
      <p class="account-switch"><a href="/masuk" data-demo-restart>Kembali ke halaman masuk</a></p>
    </div>
  </section>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
