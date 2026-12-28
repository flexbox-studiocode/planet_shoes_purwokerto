<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>@yield('title', 'Admin') — Planet Shoes</title>
  <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="any">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  @vite('resources/css/admin.css')
  @vite('resources/js/admin.js')
</head>
<body class="admin-page{{ request()->routeIs('admin.products.*') ? ' admin-products-workspace' : '' }}">
@php
  $user = auth()->user();
  $membershipPage = request()->routeIs('admin.members.*');
  $sections = collect(config('admin_navigation'))->map(function ($section) use ($user) {
      $section['items'] = collect($section['items'])->filter(fn ($item) => !isset($item['only']) || request()->routeIs($item['only']))
        ->map(function ($item) use ($user) {
            if ($user?->canManage($item['ability'])) {
                return $item;
            }
            if (isset($item['fallback']) && $user?->canManage($item['fallback']['ability'])) {
                return array_replace($item, $item['fallback']);
            }
            return null;
        })->filter();
      return $section;
  })->filter(fn ($section) => $section['items']->isNotEmpty());
@endphp
<a class="admin-skip" href="#main">Lewati navigasi</a>
<aside class="admin-sidebar{{ $membershipPage ? ' admin-sidebar--membership' : '' }}">
  <a class="admin-logo" href="{{ route('admin.dashboard') }}" aria-label="Dashboard Planet Shoes"><img src="/assets/551d40425f15fd56.webp" alt="Planet Shoes" width="226" height="169" decoding="async"></a>
  <details class="admin-mobile-nav" open>
    <summary>Menu admin</summary>
    <nav aria-label="Navigasi admin">
      @foreach($sections as $section)
        <section class="admin-nav-section" aria-label="{{ $section['label'] }}">
          <p class="admin-nav-label">{{ $section['label'] }}</p>
          <div class="admin-nav-items">
            @foreach($section['items'] as $item)
              @php
                $isExact = request()->routeIs($item['route']);
                $active = $isExact || request()->routeIs(...($item['matches'] ?? []));
              @endphp
              <a class="admin-nav-link" href="{{ route($item['route']) }}" data-admin-nav-route="{{ $item['route'] }}" @if($active) aria-current="{{ $isExact ? 'page' : 'location' }}" @endif>
                <img src="/assets/{{ $active ? ($item['active_icon'] ?? $item['icon']) : $item['icon'] }}" alt="" width="17" height="17" decoding="async">
                <span class="admin-nav-text">{{ $item['label'] }}</span>
                @if(($item['badge'] ?? null) === 'orders' && $adminOrderBadgeCount !== null)
                  <span class="admin-nav-badge" aria-label="{{ $adminOrderBadgeCount }} pesanan perlu ditangani" title="Pesanan menunggu bayar, diproses atau siap dikirim">{{ $adminOrderBadgeCount }}</span>
                @elseif(($item['badge'] ?? null) === 'complaints')
                  <span class="admin-nav-badge" aria-label="Jumlah pengaduan belum tersedia" title="Jumlah pengaduan belum tersedia">—</span>
                @endif
              </a>
            @endforeach
          </div>
        </section>
      @endforeach
    </nav>
  </details>
  @if($user)
    <div class="admin-sidebar-user"><strong>{{ $user->roleLabel() }}</strong><span title="{{ $user->email }}">{{ $user->email }}</span>
      <form method="post" action="{{ route('admin.logout') }}">@csrf<button type="submit" class="admin-link">Keluar dari admin</button></form>
    </div>
  @endif
</aside>
<script>
  const menu = document.querySelector('.admin-mobile-nav');
  const desktop = matchMedia('(min-width: 761px)');
  function syncMenu() { menu.open = desktop.matches; }
  syncMenu();
  desktop.addEventListener('change', syncMenu);
  window.addEventListener('pageshow', () => { if (desktop.matches) menu.open = true; });
</script>
<div class="admin-workspace">
  <header class="admin-topbar">
    <div><strong>Planet Shoes Purwokerto</strong><span class="admin-tag">ADMIN</span></div>
    <div><a href="{{ route('home') }}">Lihat website</a>@if($user)<span class="admin-avatar" aria-label="{{ $user->roleLabel() }}">{{ $user->isAdmin() ? 'SA' : 'AD' }}</span>@endif</div>
  </header>
  <main class="admin-main" id="main" tabindex="-1">
    <div class="admin-breadcrumb"><a href="{{ route('admin.dashboard') }}">Admin</a><span>/</span><span>@yield('title', 'Admin')</span></div>
    @if(session('success'))<p class="admin-flash" role="status">{{ session('success') }}</p>@endif
    @if(session('error'))<p class="admin-flash admin-flash-error" role="alert">{{ session('error') }}</p>@endif
    @if($errors->any())<div class="admin-errors" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @yield('content')
  </main>
</div>
</body>
</html>
