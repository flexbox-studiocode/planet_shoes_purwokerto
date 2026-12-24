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

      @if (session('status'))
        <p class="account-status" role="status">{{ session('status') }}</p>
      @endif

      @if ($errors->any())
        <div class="account-status account-errors" role="alert">
          <strong>Pendaftaran belum berhasil.</strong>
          <ul>
            @foreach ($errors->all() as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      <form class="account-form" method="post" action="{{ route('customer.register.submit') }}" data-account-form="register">
        @csrf
        <div class="account-field">
          <label for="account-name">Nama lengkap</label>
          <input id="account-name" name="name" type="text" value="{{ old('name') }}" autocomplete="name" placeholder="Nama lengkap kamu" required maxlength="100">
          @error('name')<p class="account-field-error">{{ $message }}</p>@enderror
        </div>
        <div class="account-field">
          <label for="account-email">Email</label>
          <input id="account-email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" placeholder="nama@contoh.com" required maxlength="254" inputmode="email" autocapitalize="none" spellcheck="false">
          @error('email')<p class="account-field-error">{{ $message }}</p>@enderror
        </div>
        <div class="account-field">
          <label for="account-password">Kata sandi</label>
          <div class="account-password">
            <input id="account-password" name="password" type="password" autocomplete="new-password" placeholder="Buat kata sandi" required minlength="{{ \App\Rules\StrongPassword::MIN_LENGTH }}" aria-describedby="register-password-checks @error('password') register-password-error @enderror" @error('password') aria-invalid="true" @enderror>
            <button type="button" data-password-toggle="account-password" aria-controls="account-password" aria-pressed="false" aria-label="Tampilkan kata sandi">Lihat</button>
          </div>
          <div data-password-policy="account-password">
            <ul class="policy-checklist register-password-checklist" id="register-password-checks" data-policy-checks role="list" aria-label="Persyaratan kata sandi">
              <li data-policy-item="length">Minimal {{ \App\Rules\StrongPassword::MIN_LENGTH }} karakter</li>
              <li data-policy-item="upper">Huruf besar</li>
              <li data-policy-item="lower">Huruf kecil</li>
              <li data-policy-item="number">Angka</li>
              <li data-policy-item="symbol">Simbol</li>
            </ul>
            <p class="sr-only" role="status" data-policy-status></p>
          </div>
          @error('password')<p class="account-field-error" id="register-password-error">{{ $message }}</p>@enderror
        </div>
        <div class="account-field">
          <label for="account-confirm">Konfirmasi kata sandi</label>
          <div class="account-password">
            <input id="account-confirm" name="password_confirmation" type="password" autocomplete="new-password" placeholder="Ulangi kata sandi" aria-describedby="register-confirm-status" required>
            <button type="button" data-password-toggle="account-confirm" aria-controls="account-confirm" aria-pressed="false" aria-label="Tampilkan konfirmasi kata sandi">Lihat</button>
          </div>
          <p class="account-field-hint register-confirm-status" id="register-confirm-status" data-confirm-status role="status" translate="no"></p>
        </div>
        <label class="account-check account-consent">
          <input name="terms" type="checkbox" value="1" @checked(old('terms')) required>
          <span>Saya menyetujui <a href="/syarat-dan-ketentuan" target="_blank" rel="noopener">Syarat dan Ketentuan</a> serta telah membaca <a href="/kebijakan-privasi" target="_blank" rel="noopener">Kebijakan Privasi</a>.</span>
        </label>
        @error('terms')<p class="account-field-error">{{ $message }}</p>@enderror
        <button class="button account-submit" type="submit">Buat akun</button>
      </form>
      <p class="account-switch"><a href="{{ route('customer.login') }}">Kembali ke halaman masuk</a></p>
    </div>
  </section>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
