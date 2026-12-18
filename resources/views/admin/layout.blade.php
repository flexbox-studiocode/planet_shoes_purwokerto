@extends('layouts.admin' . (!defined('BASE_PATH') ? '' : BASE_PATH))

@push('admin_css')
    {{-- Admin sidebar CSS will be injected automatically via admin layout --}}
@pop

@section('title', 'Admin — Planet Shoes')

@php
  $user = auth()->user() ?? new stdClass();
  $isAdmin = $user->isAdmin() ?? false;
  $groups = [
    // ---- Dashboard ----
    'Dashboard' => [
      ['Dashboard', 'admin.dashboard', 'dashboard', 'dashboard'],
    ],
    // ---- Katalog ----
    'Katalog' => [
      ['Produk', 'admin.products.index', 'view-catalog', 'products'],
      ['Kategori', 'admin.categories.index', 'view-catalog', 'categories'],
      ['Brand', 'admin.brands.index', 'view-catalog', 'brands'],
      ['Varian dan SKU', 'admin.products.index', 'view-catalog', 'products'],
    ],
    // ---- Inventory ----
    'Inventory' => [
      ['Stok', 'admin.inventory.index', 'view-inventory', 'inventory'],
      ['Riwayat pergerakan stok', 'admin.inventory.movements', 'manage-inventory', 'inventory-movements'],
    ],
    // ---- Transaksi ----
    'Transaksi' => [
      ['Pesanan', 'admin.orders.index', 'view-orders', 'orders'],
      ['Pembayaran', 'admin.payments.index', 'view-payments', 'payments'],
      ['Pengiriman', 'admin.orders.index', 'view-orders', 'orders'],
    ],
    // ---- Pelanggan ----
    'Pelanggan' => [
      ['Daftar pelanggan', 'admin.customers.index', 'view-customers', 'customers'],
      ['Member', 'admin.members.index', 'manage-members', 'members'],
      ['Pengaduan', 'admin.complaints.index', 'manage-support', 'complaints'],
    ],
    // ---- Marketing ----
    'Marketing' => [
      ['Promosi dan voucher', 'admin.promotions.index', 'manage-promotions', 'promotions'],
      ['Banner', 'admin.banners.index', 'manage-content', 'banners'],
      ['Ulasan', 'admin.reviews.index', 'manage-reviews', 'reviews'],
      ['Event dan kegiatan', 'admin.operations.events', 'manage-content', 'events'],
    ],
    // ---- CMS ----
    'CMS' => [
      ['Beranda', 'admin.content.index', 'manage-content', 'content'],
      ['Konten halaman', 'admin.operations.content', 'manage-content', 'content'],
      ['Informasi cabang', 'admin.operations.settings', 'manage-settings', 'settings'],
      ['Konten website', 'admin.operations.content', 'manage-content', 'content'],
    ],
    // ---- Laporan ----
    'Laporan' => [
      ['Laporan penjualan', 'admin.reports.index', 'view-order-reports', 'reports'],
      ['Laporan operasional', 'admin.operations.activity', 'view-order-logs', 'activity'],
      ['Ekspor laporan', 'admin.reports.export', 'view-order-reports', 'reports'],
    ],
    // ---- Pengaturan ----
    'Pengaturan' => [
      ['Akun administrator', 'admin.operations.roles', 'manage-settings', 'roles'],
      ['Role dan permission', 'admin.operations.roles', 'manage-settings', 'roles'],
      ['Pengaturan toko', 'admin.operations.settings', 'manage-settings', 'settings'],
      ['Pengaturan sistem', 'admin.operations.settings', 'manage-settings', 'settings'],
      ['Integrasi eksternal', 'admin.operations.integrations', 'manage-settings', 'integrations'],
      ['Audit log', 'admin.operations.activity', 'view-order-logs', 'activity'],
    ],
  ];
@endphp

<a class="admin-skip" href="#main">Lewati navigasi</a>

<aside class="admin-sidebar">
  <a class="admin-logo" href="{{ route('admin.dashboard') }}" aria-label="Dashboard Planet Shoes"><img src="{{ asset('assets/551d40425f15fd56.png') }}" alt="Planet Shoes"></a>

  {{-- Mobile expandable menu (details element) ----}}
  <details class="admin-mobile-nav" open aria-label="Menu admin">
    <summary>Menu admin</summary>
    <nav aria-label="Navigasi admin">
      {{-- Render parent groups with collapsible submenus ----}}
      @foreach($groups as $label => $links)
        {{-- Count visible links in this group to decide if submenu should be rendered ----}}
        @php
          $visibleLinks = collect($links)->filter(fn($link) => $user->canManage($link[2]))->all();
        @endphp

        {{-- Only show group label if there are visible links ----}}
        @if($visibleLinks->isNotEmpty())
          {{-- Build submenu: each link that user can manage gets an entry ----}}
          <p class="admin-nav-label">{{ $label }}</p>
          <nav aria-label="Submenu {{ $label }}">
            {{-- Group links by first letter for compact display ----}}
            @php
              $grouped = collect($visibleLinks)->groupBy(fn($link) => Str::slug($link[0])->substr(0, 2));
            @endphp
            @foreach($grouped as $letter => $items)
              {{-- If only one link, show directly; otherwise show as expandable ----}}
              @if($items->count() === 1)
                <a class="admin-nav-link" href="{{ route('admin.'.$items->first()[1]) }}" @if(request()->routeIs('admin.'.$items->first()[1].'.*') || request()->routeIs('admin.'.$items->first()[1]))
                  aria-current="page"
                @endif>
                  <img src="{{ asset('assets/'.$items->first()[3]) }}" alt="" width="17" height="17">{{ $items->first()[0] }}
                </a>
              @else
                {{-- Multiple links: show label + expandable list ----}}
                {{-- We'll render each link but add a subtle indicator ----}}
                @foreach($items as [$name, $route, $ability, $icon])
                  @if($user->canManage($ability) && !($route === 'settings.activity' && $user->canManage('manage-settings')))
                    @php($active = request()->routeIs('admin.'.strtok($route,'.').'.*') || request()->routeIs('admin.'.$route))
                    <a class="admin-nav-link" href="{{ route('admin.'.$route) }}" @if($active) aria-current="page" @endif>
                      <img src="{{ asset('assets/'.$icon) }}" alt="" width="17" height="17">{{ $name }}
                    </a>
                  @endif
                @endforeach
              @endfork
            @endforeach
          </nav>
        @endif
      @endforeach
    </nav>
  </details>

  {{-- Desktop: always visible links ----}}
  @if($user)
    <div class="admin-sidebar-user">
      <strong>{{ $user->roleLabel() }}</strong><span>{{ $user->email }}</span>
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
