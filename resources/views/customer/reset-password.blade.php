<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page customer-section-one customer-section-two section-two-auth" data-page="reset-password">
@include('partials.header')
<main id="main" class="account-layout">
  @include('partials.accountart')
  <section class="account-content" aria-labelledby="account-title">
    <div class="account-form-shell">
      <h1 id="account-title">Buat kata sandi baru</h1>
      <p class="account-intro">Masukkan kata sandi baru untuk akun Planet Shoes Anda.</p>

      @if (session('status'))
        <p class="account-status" role="status">{{ session('status') }}</p>
      @endif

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

      <form class="account-form" method="post" action="{{ route('customer.password.update') }}" data-account-form="reset">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div class="account-field">
          <label for="reset-email">Email</label>
          <input id="reset-email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="email" placeholder="nama@contoh.com" maxlength="254" inputmode="email" autocapitalize="none" spellcheck="false">
          @error('email')<p class="account-field-error">{{ $message }}</p>@enderror
        </div>

        <div class="account-field">
          <label for="reset-password">Kata sandi baru</label>
          <div class="account-password">
            <input id="reset-password" name="password" type="password" required minlength="{{ \App\Rules\StrongPassword::MIN_LENGTH }}" autocomplete="new-password" placeholder="Buat kata sandi baru" aria-describedby="reset-password-checks @error('password') reset-password-error @enderror" @error('password') aria-invalid="true" @enderror>
            <button type="button" data-password-toggle="reset-password" aria-controls="reset-password" aria-pressed="false" aria-label="Tampilkan kata sandi">Lihat</button>
          </div>
          <div data-password-policy="reset-password">
            <div class="policy-strength"><span class="policy-strength-bar" data-policy-bar></span></div>
            <ul class="policy-checklist register-password-checklist" id="reset-password-checks" data-policy-checks role="list" aria-label="Persyaratan kata sandi">
              <li data-policy-item="length">Minimal {{ \App\Rules\StrongPassword::MIN_LENGTH }} karakter</li>
              <li data-policy-item="upper">Huruf besar</li>
              <li data-policy-item="lower">Huruf kecil</li>
              <li data-policy-item="number">Angka</li>
              <li data-policy-item="symbol">Simbol</li>
            </ul>
            <p class="sr-only" role="status" data-policy-status></p>
          </div>
          @error('password')<p class="account-field-error" id="reset-password-error">{{ $message }}</p>@enderror
        </div>

        <div class="account-field">
          <label for="reset-confirm">Ulangi kata sandi baru</label>
          <div class="account-password">
            <input id="reset-confirm" name="password_confirmation" type="password" required autocomplete="new-password" placeholder="Ulangi kata sandi baru" aria-describedby="reset-confirm-status">
            <button type="button" data-password-toggle="reset-confirm" aria-controls="reset-confirm" aria-pressed="false" aria-label="Tampilkan konfirmasi kata sandi">Lihat</button>
          </div>
          <p class="account-field-hint register-confirm-status" id="reset-confirm-status" data-confirm-status role="status" translate="no"></p>
        </div>

        <button class="button account-submit" type="submit">Simpan kata sandi</button>
      </form>
      <p class="account-switch"><a href="{{ route('customer.login') }}">Kembali ke halaman masuk</a></p>
    </div>
  </section>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>