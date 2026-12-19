<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page" data-page="forgot-password">
@include('partials.header')
<main id="main" class="account-layout">
  @include('partials.accountart')
  <section class="account-content" aria-labelledby="account-title">
    <div class="account-form-shell">
      <h1 id="account-title">Reset kata sandi</h1>
      <p class="account-intro">Kami akan mengirim instruksi untuk membuat kata sandi baru.</p>

      @if (session('status'))
        <p class="account-status" role="status">{{ session('status') }}</p>
      @endif

      @if ($errors->any())
        <div class="account-status account-errors" role="alert">
          <ul>
            @foreach ($errors->all() as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      <form class="account-form" method="post" action="{{ route('customer.password.email') }}">
        @csrf
        <div class="account-field">
          <label for="forgot-email">Email</label>
          <input id="forgot-email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email">
        </div>
        <button class="button account-submit" type="submit">Kirim instruksi</button>
      </form>
      <p class="account-switch"><a href="{{ route('customer.login') }}">Kembali ke halaman masuk</a></p>
    </div>
  </section>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
