<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page" data-page="reset-password">
@include('partials.header')
<main id="main" class="account-layout">
  @include('partials.accountart')
  <section class="account-content" aria-labelledby="account-title">
    <div class="account-form-shell">
      <h1 id="account-title">Buat kata sandi baru</h1>

      @if ($errors->any())
        <div class="account-status account-errors" role="alert">
          <strong>Permintaan belum berhasil.</strong>
          <ul>
            @foreach ($errors->all() as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      <form class="account-form" method="post" action="{{ route('customer.password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="account-field">
          <label for="reset-email">Email</label>
          <input id="reset-email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="email">
        </div>
        <div class="account-field">
          <label for="reset-password">Kata sandi</label>
          <div class="account-password">
            <input id="reset-password" name="password" type="password" required minlength="8" autocomplete="new-password" aria-describedby="reset-password-hint">
            <button type="button" data-password-toggle="reset-password" aria-controls="reset-password" aria-pressed="false" aria-label="Tampilkan kata sandi">Lihat</button>
          </div>
          <div class="password-policy" data-password-policy="reset-password">
            <div class="policy-strength"><span class="policy-strength-bar" data-policy-bar></span></div>
            <ul class="policy-checklist" data-policy-checks aria-label="Persyaratan kata sandi"></ul>
          </div>
          <p class="account-field-hint" id="reset-password-hint">Minimal 8 karakter dengan huruf besar, huruf kecil, angka, dan simbol.</p>
        </div>
        <div class="account-field">
          <label for="reset-confirm">Ulangi kata sandi</label>
          <div class="account-password">
            <input id="reset-confirm" name="password_confirmation" type="password" required autocomplete="new-password">
            <button type="button" data-password-toggle="reset-confirm" aria-controls="reset-confirm" aria-pressed="false" aria-label="Tampilkan konfirmasi kata sandi">Lihat</button>
          </div>
        </div>
        <button class="button account-submit" type="submit">Simpan</button>
      </form>
      <p class="account-switch"><a href="{{ route('customer.login') }}">Kembali ke halaman masuk</a></p>
    </div>
  </section>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
