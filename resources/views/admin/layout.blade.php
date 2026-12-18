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
  $groups = [
    'Operasional toko' => [
      ['Dashboard','dashboard','dashboard','699609f53b0ac986.svg'],
      ['Produk','products.index','view-catalog','889684a9d68f3b18.svg'],
      ['Kategori','categories.index','view-catalog','8a0de8bd55c1d8c9.svg'],
      ['Brand','brands.index','view-catalog','00a7190f115b1bed.svg'],
      ['Stok','inventory.index','view-inventory','00a7190f115b1bed.svg'],
      ['Pesanan','orders.index','view-orders','889684a9d68f3b18.svg'],
      ['Pembayaran','payments.index','view-payments','00a7190f115b1bed.svg'],
      ['Pelanggan','customers.index','view-customers','330c9a5d0cf57e46.svg'],
      ['Member','members.index','manage-members','330c9a5d0cf57e46.svg'],
    ],
    'Layanan & konten' => [
      ['Event','events.index','manage-content','1857f64e0538c303.svg'],
      ['Pengaduan','complaints.index','manage-support','30c320f76d8571a1.svg'],
      ['Promo & voucher','promotions.index','manage-promotions','6e77f9a0c4f0845c.svg'],
      ['Konten website','content.index','manage-content','67758af4d6f5f15b.svg'],
    ],
    'Pengelolaan' => [
      ['Laporan','reports.index','view-order-reports','6e77f9a0c4f0845c.svg'],
      ['Pengaturan','settings.index','manage-settings','fe65a24ac4be4493.svg'],
      ['Log aktivitas','settings.activity','view-order-logs','8a0de8bd55c1d8c9.svg'],
    ],
  ];
@endphp
<a class="admin-skip" href="#main">Lewati navigasi</a>
<aside class="admin-sidebar">
  <a class="admin-logo" href="{{ route('admin.dashboard') }}" aria-label="Dashboard Planet Shoes"><img src="{{ asset('assets/551d40425f15fd56.png') }}" alt="Planet Shoes"></a>
  <details class="admin-mobile-nav" open>
    <summary>Menu admin</summary>
    <nav aria-label="Navigasi admin">
      @foreach($groups as $label=>$links)
        @if(collect($links)->contains(fn($link) => $user?->canManage($link[2])))
          <p class="admin-nav-label">{{ $label }}</p>
          @foreach($links as [$name,$route,$ability,$icon])
            @if($user?->canManage($ability) && !($route === 'settings.activity' && $user?->canManage('manage-settings')))
              @php($active = request()->routeIs('admin.'.strtok($route,'.').'.*') || request()->routeIs('admin.'.$route))
              <a class="admin-nav-link" href="{{ route('admin.'.$route) }}" @if($active) aria-current="page" @endif>
                <img src="{{ asset('assets/'.$icon) }}" alt="" width="17" height="17">{{ $name }}
              </a>
            @endif
          @endforeach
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
</script>
</body>
</html>
