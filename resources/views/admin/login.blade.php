<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="admin-login">
<main id="main" class="wrap inner-page admin-auth">
  <div class="page-heading"><div><p class="eyebrow">ADMIN CONSOLE</p><h1>Masuk admin</h1><p class="muted">Panel internal Planet Shoes Purwokerto &amp; Purbalingga.</p></div></div>
  <form method="post" action="{{ route('admin.login.submit') }}" class="admin-login-form">
    @csrf
    <label for="email">Email</label>
    <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username">
    @error('email')<p class="form-error" role="alert">{{ $message }}</p>@enderror
    <label for="password">Kata sandi</label>
    <input id="password" name="password" type="password" required autocomplete="current-password">
    @error('password')<p class="form-error" role="alert">{{ $message }}</p>@enderror
    <label class="remember"><input type="checkbox" name="remember" value="1"> Ingat saya</label>
    <button class="button dark" type="submit">Masuk</button>
  </form>
</main>
</body></html>
