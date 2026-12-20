<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page customer-section-one customer-section-two section-two-auth" data-page="login">
@include('partials.header')
<main id="main" class="account-layout">
  @include('partials.accountart')
  <section class="account-content" aria-labelledby="account-title">
    <div class="account-form-shell">
      <h1 id="account-title">Masuk akun</h1>
      <p class="account-intro">Gunakan email yang terdaftar di Planet Shoes.</p>

      @if (session('status'))
        <p class="account-status" role="status">{{ session('status') }}</p>
      @endif

      @if ($errors->any())
        <div class="account-status account-errors" role="alert">
          <strong>Login gagal.</strong>
          <ul>
            @foreach ($errors->all() as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      <form class="account-form" method="post" action="{{ route('customer.login.submit') }}" data-account-form="login">
        @csrf
        <div class="account-field">
          <label for="account-email">Email</label>
          <input id="account-email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required maxlength="254" inputmode="email" autocapitalize="none" spellcheck="false">
          @error('email')<p class="account-field-error">{{ $message }}</p>@enderror
        </div>
        <div class="account-field">
          <label for="account-password">Kata sandi</label>
          <div class="account-password">
            <input id="account-password" name="password" type="password" required autocomplete="current-password">
            <button type="button" data-password-toggle="account-password" aria-controls="account-password" aria-pressed="false" aria-label="Tampilkan kata sandi">Lihat</button>
          </div>
        </div>
        <div class="account-options">
          <label class="account-check">
            <input type="checkbox" name="remember" value="1" checked> Ingat saya
          </label>
          <a class="text-button" href="{{ route('customer.password.request') }}">Lupa kata sandi?</a>
        </div>
        <button class="button account-submit" type="submit">Masuk</button>
        <div class="account-divider">atau</div>
        <a class="button account-guest" href="{{ route('catalog') }}">Lanjut belanja tanpa akun</a>
      </form>
      <p class="account-switch">Belum punya akun? <a href="{{ route('customer.register') }}">Daftar</a></p>
    </div>
  </section>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
