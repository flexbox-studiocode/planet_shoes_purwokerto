<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>@yield('title', 'Admin') — Planet Shoes</title>
  <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
  @vite('resources/css/admin.css')
</head>
<body class="admin-page">
@php
  $user = auth()->user();
  $groups = config('admin_navigation');
  $links = collect($groups)->flatMap(fn ($group) => $group['children']);
  $activeLink = $links->first(fn ($link) => request()->routeIs($link['route']))
    ?? $links->first(fn ($link) => Str::endsWith($link['route'], '.index') && request()->routeIs(Str::replaceLast('.index', '.*', $link['route'])));
  $isGroupActive = fn (array $group) => collect($group['children'])->contains(fn ($link) => $link === $activeLink);
@endphp
<a class="admin-skip" href="#main">Lewati navigasi</a>
<aside class="admin-sidebar">
  <a class="admin-logo" href="{{ route('admin.dashboard') }}" aria-label="Dashboard Planet Shoes"><img src="{{ asset('assets/551d40425f15fd56.png') }}" alt="Planet Shoes"></a>
  <details class="admin-mobile-nav" open>
    <summary>Menu admin</summary>
    <nav aria-label="Navigasi admin">
      @foreach($groups as $group)
        @if(collect($group['children'])->contains(fn($link) => $user?->canManage($link['ability'])))
          <details class="admin-parent-nav" @if($isGroupActive($group)) open @endif>
            <summary>
              <img src="{{ asset('assets/'.$group['icon']) }}" alt="" width="17" height="17" class="admin-parent-icon">
              <span>{{ $group['label'] }}</span>
              <svg class="admin-parent-chevron" viewBox="0 0 24 24" fill="currentColor" width="16" height="16" aria-hidden="true">
                <path d="M7 10l5 5 5-5"/>
              </svg>
            </summary>
            <nav aria-label="Navigasi {{ $group['label'] }}">
              @foreach($group['children'] as $link)
                @if($user?->canManage($link['ability']))
                  <a class="admin-nav-link" href="{{ route($link['route']) }}" @if($link === $activeLink) aria-current="page" @endif>
                    {{ $link['label'] }}
                  </a>
                @endif
              @endforeach
            </nav>
          </details>
        @endif
      @endforeach
    </nav>
  </details>
  @if($user)
    <div class="admin-sidebar-user"><strong>{{ $user->roleLabel() }}</strong><span>{{ $user->email }}</span>
      <form method="post" action="{{ route('admin.logout') }}">@csrf<button type="submit" class="admin-link">Keluar dari admin</button></form>
    </div>
  @endif
</aside>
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
<script>
  const menu = document.querySelector('.admin-mobile-nav');
  const desktop = matchMedia('(min-width: 761px)');
  function syncMenu() { menu.open = desktop.matches; }
  syncMenu();
  desktop.addEventListener('change', syncMenu);
  window.addEventListener('pageshow', () => { if (desktop.matches) menu.open = true; });
</script>
</body>
</html>
