<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>Masuk admin — Planet Shoes</title>
  <link rel="icon" href="{{ asset('favicon.ico') }}?v=2">
  @vite('resources/css/admin.css')
</head>
<body class="admin-login">
  <a class="admin-skip" href="#main">Lewati ke formulir masuk</a>
  <aside class="admin-login-brand">
    <a class="admin-logo" href="{{ route('home') }}"><img src="/assets/551d40425f15fd56.webp" alt="Planet Shoes" width="232" height="174" decoding="async"></a>
    <h1>ADMIN<br>PLANET SHOES</h1>
    <p>Kelola katalog, pesanan, dan layanan pelanggan dari satu tempat.</p>
    <p class="admin-login-footer">Area internal toko.<br>Akses menggunakan akun admin yang telah diberikan.</p>
  </aside>
  <main class="admin-login-main" id="main" tabindex="-1">
    <div class="admin-login-panel">
      <p class="admin-eyebrow">Akses admin</p>
      <h2>Masuk dashboard</h2>
      <p class="muted">Akun pelanggan tidak memiliki akses ke area ini.</p>
      <form method="post" action="{{ route('admin.login.submit') }}" class="admin-login-form">
        @csrf
        <label for="email">Email admin</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username">
        @error('email')<p class="form-error" role="alert">{{ $message }}</p>@enderror
        <label for="password">Kata sandi</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
        @error('password')<p class="form-error" role="alert">{{ $message }}</p>@enderror
        @php($loginBranches = \App\Models\Branch::query()->ordered()->get())
        @if($loginBranches->isNotEmpty())
          <label for="login_branch">Cabang</label>
          <select id="login_branch" name="branch">
            <option value="">Semua cabang (Super Admin)</option>
            @foreach($loginBranches as $loginBranch)
              <option value="{{ $loginBranch->slug }}" @selected(old('branch', request('cabang')) === $loginBranch->slug)>{{ $loginBranch->code() }} · {{ $loginBranch->name }}</option>
            @endforeach
          </select>
          <p class="muted">Akun admin cabang otomatis terkunci ke cabangnya sendiri.</p>
        @endif
        <div class="admin-login-options">
          <label class="check"><input type="checkbox" name="remember" value="1"> Ingat saya</label>
          <details><summary>Lupa kata sandi?</summary><p class="muted">Hubungi penanggung jawab toko untuk pemulihan akun.</p></details>
        </div>
        <button class="button primary" type="submit">Masuk sebagai admin</button>
      </form>
      <p class="muted">Gunakan akun admin resmi yang telah diberikan.</p>
    </div>
  </main>
</body>
</html>
