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
</aside>
<script>
  const menu = document.querySelector('.admin-mobile-nav');
  const desktop = matchMedia('(min-width: 761px)');
  function syncMenu() { menu.open = desktop.matches; }
  syncMenu();
  desktop.addEventListener('change', syncMenu);
  window.addEventListener('pageshow', () => { if (desktop.matches) menu.open = true; });
</script>
<script>
  // Sidebar scroll persistence: the desktop sidebar scrolls independently
  // (position: sticky; overflow-y: auto), so a full page reload resets it to
  // the top and the admin loses their place in long menus. Restore before
  // first paint to avoid a visible jump, then save on every scroll (throttled
  // to rAF so the writes stay cheap). sessionStorage is per-tab and survives
  // reloads/navigation within the admin.
  (() => {
    const sidebar = document.querySelector('.admin-sidebar');
    if (!sidebar || !matchMedia('(min-width: 761px)').matches) return;
    const KEY = 'adminSidebarScroll';
    try { sidebar.scrollTop = sessionStorage.getItem(KEY) || 0; } catch {}
    let scheduled = false;
    sidebar.addEventListener('scroll', () => {
      if (scheduled) return;
      scheduled = true;
      requestAnimationFrame(() => { scheduled = false; try { sessionStorage.setItem(KEY, sidebar.scrollTop); } catch {} });
    }, { passive: true });
    // Also persist right before navigating away (belt and braces: the scroll
    // listener already saved it, this covers the final frame).
    addEventListener('pagehide', () => { try { sessionStorage.setItem(KEY, sidebar.scrollTop); } catch {} });
  })();
</script>
<div class="admin-workspace">
  <header class="admin-topbar">
    <div>
      <strong>{{ ($adminActiveBranch ?? null)?->name ?: 'Planet Shoes (Semua Cabang)' }}</strong>
      <span class="admin-tag">{{ ($adminActiveBranch ?? null)?->code() ?: 'ADMIN' }}</span>
      @if($user?->isSuperAdmin())
        @php($adminBranchOptions = $adminAllowedBranches ?? collect())
        <form class="admin-branch-switcher" method="get" action="{{ request()->url() }}">
          <label class="sr-only" for="admin-branch-switch">Cabang aktif admin</label>
          <select id="admin-branch-switch" name="cabang" onchange="this.form.submit()">
            <option value="" @selected(($adminActiveBranchId ?? null) === null)>Semua cabang</option>
            @foreach($adminBranchOptions as $branchOption)
              <option value="{{ $branchOption->slug }}" @selected(($adminActiveBranchId ?? null) === $branchOption->id)>{{ $branchOption->code() }} · {{ $branchOption->name }}</option>
            @endforeach
          </select>
          <noscript><button type="submit">Ganti</button></noscript>
        </form>
      @endif
    </div>
    <div class="admin-topbar-actions">
      <a class="admin-website-link" href="{{ route('home') }}" target="_blank" rel="noopener" aria-label="Lihat website di tab baru">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6m0-6L10 14m0-9H5a1 1 0 0 0-1 1v13a1 1 0 0 0 1 1h13a1 1 0 0 0 1-1v-5"/></svg>
        Lihat website
      </a>
      @if($user)
        @if($user->canManage('view-orders') || $user->canManage('view-inventory') || $user->canManage('manage-members'))
          <details class="admin-notifications" data-feed="{{ route('admin.notifications', [], false) }}" data-user="{{ $user->id }}">
            <summary aria-label="Notifikasi">
              <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 6-3 6-3 8h18c0-2-3-2-3-8M10 20a2 2 0 0 0 4 0"/></svg>
              <span class="admin-notification-count" hidden></span>
            </summary>
            <div class="admin-notification-panel">
              <div class="admin-notification-heading">
                <strong>Notifikasi</strong>
                <button type="button" aria-pressed="false" data-sound>Bunyi mati</button>
              </div>
              <p data-notice-status role="status">Memuat notifikasi…</p>
              <div class="admin-notification-list"></div>
              <button type="button" data-read hidden>Tandai semua dibaca</button>
            </div>
            <div class="admin-notification-toast" role="status" hidden></div>
          </details>
        @endif
        <details class="admin-account">
          <summary aria-label="Profil {{ $user->name }}, {{ $user->roleLabel() }}">
            <span class="admin-avatar">
              <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M5 21a7 7 0 0 1 14 0"/></svg>
            </span>
            <span class="admin-profile-name">{{ $user->name }}</span>
            <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="m3 6 5 5 5-5"/></svg>
          </summary>
          <div class="admin-account-panel">
            <div class="admin-account-info">
              <strong>{{ $user->name }}</strong>
              <span>{{ $user->roleLabel() }}</span>
              <span>{{ $user->email }}</span>
            </div>
            <a href="{{ route('admin.dashboard') }}">Dashboard</a>
            <a href="{{ route('admin.dashboard', ['period' => 'yesterday']) }}">Ringkasan kemarin</a>
            @if($user->canManage('manage-settings'))
              <a href="{{ route('admin.settings.index') }}">Pengaturan toko</a>
            @endif
            <form method="post" action="{{ route('admin.logout') }}">
              @csrf
              <button type="submit">Keluar dari admin</button>
            </form>
          </div>
        </details>
      @endif
    </div>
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
