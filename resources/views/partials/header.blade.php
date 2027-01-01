@php
  $headerCustomer = auth('customer')->user();
  // Active brands + managed CMS logos bridged into the header brand menu,
  // /brand directory, and catalog brand filter. A CMS upload always takes
  // precedence over bundled static artwork.
  $headerActiveBrands = \App\Models\Brand::query()
      ->where('is_active', true)
      ->orderBy('name')
      ->get();
  $headerBrandLogos = $headerActiveBrands
      ->filter(fn ($brand) => $brand->logo_path !== null)
      ->mapWithKeys(fn ($brand) => [$brand->name => $brand->logoUrl()])
      ->filter()
      ->all();
  $headerBrandMenu = $headerActiveBrands
      ->map(fn ($brand) => [
          'name' => (string) $brand->name,
          'slug' => (string) $brand->slug,
          'logo_url' => $brand->logoUrl(),
          'bundled_logo_url' => $brand->bundledLogoUrl(),
          'is_cropped' => ! $brand->hasCustomLogo() && $brand->isBundledLogoCropped(),
          'is_inverted' => ! $brand->hasCustomLogo() && $brand->isBundledLogoInverted(),
          'initials' => $brand->initials(),
      ])
      ->values()
      ->all();
  $headerIsMember = (bool) $headerCustomer?->isMember();
  $headerInitials = $headerCustomer
    ? (collect(explode(' ', trim((string) $headerCustomer->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') ?: 'PS')
    : 'PS';
  $headerPoints = (int) ($headerCustomer?->membership_points ?? 0);
  $headerMemberEnds = $headerCustomer?->membership_ends_at?->copy()->locale('id')->translatedFormat('M Y');
  $headerNotifItems = $headerNotifications ?? collect();
  $headerNotifUnread = (int) ($headerUnreadNotifications ?? 0);
@endphp
@if (session('logout_success'))
  <div class="logout-success-toast" data-logout-toast role="status" aria-live="polite">
    <span class="logout-success-icon" aria-hidden="true">✓</span>
    <div><strong>Berhasil keluar!</strong><br><span>Kamu telah berhasil keluar dari akun Planet Shoes. Sampai jumpa kembali!</span></div>
    <span class="logout-success-countdown" data-logout-countdown>3</span>
  </div>
@endif
@if (!empty($pendingNotificationToast))
  <div
    class="ps-notif-toast"
    data-notif-toast
    data-toast-id="{{ $pendingNotificationToast->id }}"
    data-toast-seen-url="{{ route('customer.notifications.toast-seen', $pendingNotificationToast) }}"
    role="status"
    aria-live="polite"
  >
    <span class="ps-notif-toast-icon" aria-hidden="true">{{ $pendingNotificationToast->type === \App\Models\CustomerNotification::TYPE_PAYMENT_CONFIRMED ? '✓' : '★' }}</span>
    <div class="ps-notif-toast-body">
      <p class="ps-notif-toast-title">{{ $pendingNotificationToast->title }}</p>
      <p class="ps-notif-toast-text">{{ $pendingNotificationToast->body }}</p>
      @if ($pendingNotificationToast->action_url)
        <a class="ps-notif-toast-link" href="{{ $pendingNotificationToast->action_url }}">Lihat detail</a>
      @endif
    </div>
    <button type="button" class="ps-notif-toast-close" data-notif-toast-close aria-label="Tutup notifikasi">&times;</button>
  </div>
@endif
<a class="skip" href="#main">Lewati ke isi halaman</a>
<header class="site-header">
  <div class="wrap header-inner">
    <a class="logo" href="/" aria-label="Planet Shoes, beranda"><span>planet<span>shoes</span></span><img src="/assets/551d40425f15fd56.webp" data-asset="551d40425f15fd56.png" alt="" width="146" height="50" decoding="async"></a>
    <details class="navigation" open>
      <summary aria-label="Buka menu navigasi"><img src="/assets/f825d6ce4984f221.svg" data-asset="f825d6ce4984f221.svg" alt="" width="22" height="22"><img class="section-six-menu-icon is-loaded" src="/assets/8d92fda6a701962d.svg" alt="" width="44" height="44" data-asset="8d92fda6a701962d.svg"><svg class="mobile-menu-glyph" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg><span class="mobile-menu-label">Menu</span></summary>
      <nav aria-label="Navigasi utama">
        <a href="/" class="nav-home"><span class="nav-label">Beranda</span></a>
        <div class="nav-dropdown category-dropdown has-page-link"><a href="/kategori" class="nav-page-link nav-category-link"><span class="nav-label">Kategori</span></a><button type="button" class="nav-trigger nav-category-toggle" data-nav-toggle="nav-categories" aria-label="Buka daftar kategori" aria-expanded="false" aria-controls="nav-categories"><span class="sr-only">Daftar kategori</span><span class="nav-chevron" aria-hidden="true"></span></button>
          <div id="nav-categories" class="nav-panel category-nav-panel mega-panel" hidden>
            <div class="category-menu-heading"><div><p class="category-menu-eyebrow">MULAI BELANJA</p><h2>Mau cari apa?</h2><p class="category-menu-description">Pilih jenis produk, lalu temukan koleksi yang kamu butuhkan.</p></div><a href="/kategori">Lihat semua kategori <span aria-hidden="true">&#8594;</span></a></div>
            <div id="category-menu-groups" class="category-menu-groups"></div>
          </div>
        </div>
        <div class="nav-dropdown brand-dropdown has-page-link"><a href="/brand" class="nav-page-link nav-brand-link"><span class="nav-label">Brand</span></a><button type="button" class="nav-trigger" data-nav-toggle="nav-brands" aria-label="Buka daftar brand" aria-expanded="false" aria-controls="nav-brands"><span class="sr-only">Daftar Brand</span><span class="nav-chevron" aria-hidden="true"></span></button>
          <div id="nav-brands" class="nav-panel brand-nav-panel mega-panel" hidden>
            <div class="brand-choice-heading"><div><p class="category-menu-eyebrow">BELANJA BERDASARKAN BRAND</p><h2>Pilih brand favoritmu</h2><p>Klik brand untuk langsung melihat koleksinya.</p></div><a href="/brand">Semua brand <span aria-hidden="true">→</span></a></div>
            <div class="brand-choice-search"><label for="brand-menu-query">Cari brand</label><div><input id="brand-menu-query" type="search" placeholder="Contoh: Nike, Specs, Ortuseight" autocomplete="off" data-autofocus><button id="brand-menu-clear" type="button" hidden aria-label="Hapus pencarian brand">×</button></div></div>
            <div class="brand-choice-meta"><p id="brand-menu-count" role="status" aria-live="polite">{{ count($headerBrandMenu) }} merek</p><span>Urut A–Z</span></div>
            <ul id="brand-menu-list" class="brand-menu-list brand-choice-list" aria-label="Pilih brand"></ul>
            <p id="brand-menu-empty" class="brand-choice-empty" hidden>Brand tidak ditemukan. Coba nama lain atau hapus pencarian.</p>
          </div>
        </div><a href="/kegiatan"><span class="nav-label">Kegiatan</span></a><a href="/tentang"><span class="nav-label">Tentang Kami</span></a>
        <div class="nav-dropdown branch-nav-dropdown has-page-link"><a href="/cabang" class="nav-page-link"><span class="nav-label">Cabang</span></a><button type="button" class="nav-trigger nav-branch-trigger" data-nav-toggle="nav-branches" aria-label="Buka daftar cabang" aria-expanded="false" aria-controls="nav-branches"><span class="sr-only">Cabang</span><span class="nav-branch-pill" data-branch-nav-pill hidden><span class="nav-branch-dot" aria-hidden="true"></span><span class="nav-branch-city-slot"><span class="nav-branch-city" data-branch-nav-city>Purwokerto</span></span></span><span class="nav-chevron" aria-hidden="true"></span></button><div id="nav-branches" class="nav-panel branch-nav-panel" hidden><a href="{{ route('branch.switch', ['branch' => 'purwokerto']) }}" data-branch-link="purwokerto"><span>Planet Shoes Purwokerto</span><span class="branch-nav-badge" hidden>Aktif</span></a><a href="{{ route('branch.switch', ['branch' => 'purbalingga']) }}" data-branch-link="purbalingga"><span>Planet Shoes Purbalingga</span><span class="branch-nav-badge" hidden>Aktif</span></a></div></div>
        @auth('customer')
          <a class="mobile-account-link is-authenticated" href="{{ route('customer.profile') }}"><span class="nav-label">Akun Saya</span><span class="mobile-account-status">{{ $headerIsMember ? 'Member' : 'Aktif' }}</span></a>
          <a class="mobile-account-link mobile-account-logout" href="{{ route('customer.profile') }}#keluar"><span class="nav-label">Keluar dari akun</span></a>
        @else
          <a class="mobile-account-link" href="{{ route('customer.login') }}"><span class="nav-label">Masuk atau daftar akun</span></a>
        @endauth
      </nav>
    </details>
    <div class="header-actions">
      <div class="language-picker" translate="no">
        <button class="locale" id="language-toggle" type="button" aria-label="Ubah bahasa ke Inggris" title="Ubah bahasa ke Inggris"><img src="/assets/60195c9fab881f16.svg" data-asset="60195c9fab881f16.svg" alt="" width="19" height="19"><span id="language-code">ID</span></button>
        <span class="sr-only" id="language-status" role="status" aria-live="polite" aria-atomic="true"></span>
      </div>
      <button class="icon-button" id="open-search" type="button" aria-label="Cari produk" aria-expanded="false" aria-controls="header-search">@include('partials.iconsearch')<img class="section-six-header-icon is-loaded" src="/assets/9969b9e9a6593670.svg" alt="" width="22" height="22" data-asset="9969b9e9a6593670.svg"></button>
      @auth('customer')
        <div class="notif-menu-dropdown" data-notif-dropdown>
          <button
            class="icon-button notif-bell-trigger"
            id="open-notifications"
            type="button"
            aria-label="Notifikasi{{ $headerNotifUnread > 0 ? ', '.$headerNotifUnread.' belum dibaca' : '' }}"
            aria-expanded="false"
            aria-controls="header-notifications-menu"
            aria-haspopup="true"
          >
            <span class="notif-bell-ring" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
              <span id="notif-unread-badge" class="notif-unread-badge" @if ($headerNotifUnread === 0) hidden @endif>{{ $headerNotifUnread > 99 ? '99+' : $headerNotifUnread }}</span>
            </span>
          </button>
          <div id="header-notifications-menu" class="notif-popover" role="region" aria-label="Notifikasi akun" hidden>
            <div class="notif-popover-head">
              <p class="notif-popover-title">Notifikasi</p>
              @if ($headerNotifUnread > 0)
                <button type="button" class="notif-read-all-btn" data-notif-read-all="{{ route('customer.notifications.read-all') }}">Tandai semua dibaca</button>
              @endif
            </div>
            @if ($headerNotifItems->isNotEmpty())
              <ul class="notif-list">
                @foreach ($headerNotifItems as $notifItem)
                  @php
                    $iconClass = match ($notifItem->type) {
                      \App\Models\CustomerNotification::TYPE_POINTS_EARNED => 'is-points',
                      \App\Models\CustomerNotification::TYPE_POINTS_REVERSED => 'is-reversal',
                      \App\Models\CustomerNotification::TYPE_MEMBERSHIP_APPROVED => 'is-member',
                      default => '',
                    };
                    $iconGlyph = match ($notifItem->type) {
                      \App\Models\CustomerNotification::TYPE_POINTS_EARNED => '★',
                      \App\Models\CustomerNotification::TYPE_POINTS_REVERSED => '−',
                      \App\Models\CustomerNotification::TYPE_MEMBERSHIP_APPROVED, \App\Models\CustomerNotification::TYPE_PAYMENT_CONFIRMED => '✓',
                      default => '•',
                    };
                  @endphp
                  <li class="notif-item{{ $notifItem->isUnread() ? ' is-unread' : '' }}">
                    <a
                      class="notif-item-link"
                      href="{{ $notifItem->action_url ?: route('customer.profile') }}"
                      data-notif-read-url="{{ route('customer.notifications.read', $notifItem) }}"
                    >
                      <span class="notif-item-icon {{ $iconClass }}" aria-hidden="true">{{ $iconGlyph }}</span>
                      <div class="notif-item-copy">
                        <div class="notif-item-top">
                          <p class="notif-item-title">{{ $notifItem->title }}</p>
                          @if ($notifItem->isUnread())
                            <span class="notif-unread-dot" aria-label="Belum dibaca"></span>
                          @endif
                        </div>
                        <p class="notif-item-body">{{ $notifItem->body }}</p>
                        <span class="notif-item-time">{{ $notifItem->created_at?->copy()->locale('id')->diffForHumans() }}</span>
                      </div>
                    </a>
                  </li>
                @endforeach
              </ul>
            @else
              <p class="notif-empty">Belum ada notifikasi. Aktivitas poin dan pesananmu akan tampil di sini.</p>
            @endif
          </div>
        </div>
        <div class="account-menu-dropdown" data-account-dropdown>
          <button
            class="icon-button account-auth-trigger is-authenticated{{ $headerIsMember ? ' is-member-crown' : '' }}"
            id="open-account"
            type="button"
            data-account-toggle="header-account-menu"
            aria-label="{{ $headerIsMember ? 'Menu akun Member ('.number_format($headerPoints, 0, ',', '.').' poin)' : 'Menu akun' }}"
            aria-expanded="false"
            aria-controls="header-account-menu"
            aria-haspopup="menu"@if (request()->routeIs('customer.profile')) aria-current="page"@endif
          >
            @if ($headerIsMember)
              <span class="account-member-crown-avatar" aria-hidden="true">
                {{ $headerInitials }}
                <span class="account-member-crown-corner">@include('partials.member-crown-mark', ['size' => 16, 'decorative' => true])</span>
              </span>
            @else
              <span class="account-auth-ring" aria-hidden="true">
                <svg class="account-auth-silhouette" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><circle cx="12" cy="8.5" r="4"/><path d="M4.5 19.5c0-3.6 3.4-6 7.5-6s7.5 2.4 7.5 6v.5h-15v-.5Z"/></svg>
                <span class="account-auth-check" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 6 9 17l-5-5"/></svg></span>
              </span>
            @endif
          </button>
          @if ($headerIsMember)
            <span class="account-member-tooltip" aria-hidden="true">Member Aktif · {{ number_format($headerPoints, 0, ',', '.') }} Poin</span>
          @endif
          <div id="header-account-menu" class="account-popover" role="menu" aria-label="Menu akun" hidden>
            @if ($headerIsMember)
              <div class="account-popover-head is-member-head">
                <div class="account-popover-head-row">
                  <span class="account-popover-avatar-wrap" aria-hidden="true">
                    <span class="account-popover-avatar is-clean-member">{{ $headerInitials }}</span>
                    <span class="account-member-crown-corner">@include('partials.member-crown-mark', ['size' => 16, 'decorative' => true])</span>
                  </span>
                  <div class="account-popover-identity">
                    <div class="account-popover-name-row">
                      <p class="account-popover-name">{{ $headerCustomer->name }}</p>
                      @include('partials.member-crown-mark', ['size' => 16, 'label' => 'Member Aktif'])
                    </div>
                    <p class="account-popover-email">{{ $headerCustomer->email }}</p>
                  </div>
                </div>
                <div class="account-popover-stats">
                  <div class="account-popover-stat">
                    <span>Saldo Poin</span>
                    <strong>{{ number_format($headerPoints, 0, ',', '.') }} Poin</strong>
                  </div>
                  <div class="account-popover-stat">
                    <span>Berlaku s.d.</span>
                    <strong>{{ $headerMemberEnds ?: 'Aktif' }}</strong>
                  </div>
                </div>
              </div>
            @else
              <div class="account-popover-head">
                <span class="account-popover-avatar" aria-hidden="true">{{ $headerInitials }}</span>
                <div class="account-popover-identity">
                  <div class="account-popover-name-row">
                    <p class="account-popover-name">{{ $headerCustomer->name }}</p>
                    <span class="ps-regular-pill-badge">Reguler</span>
                  </div>
                  <p class="account-popover-email">{{ $headerCustomer->email }}</p>
                </div>
              </div>
            @endif
            <a class="account-popover-item" role="menuitem" href="{{ route('customer.profile') }}">@include('partials.iconaccount')<span>Profil &amp; Akun Saya</span></a>
            <a class="account-popover-item" role="menuitem" href="{{ route('customer.profile') }}#member"><svg class="account-popover-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3 6.4 20.2l1.1-6.2L3 9.6l6.2-.9L12 3Z"/></svg><span>{{ $headerIsMember ? 'Member & Poin Saya' : 'Gabung Member' }}</span>@if ($headerIsMember)<span class="account-popover-item-meta">{{ number_format($headerPoints, 0, ',', '.') }} pt</span>@endif</a>
            <a class="account-popover-item" role="menuitem" href="{{ route('customer.profile') }}#pesanan"><svg class="account-popover-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M21 8.5 12 3 3 8.5v7L12 21l9-5.5v-7Z"/><path d="M3 8.5 12 14l9-5.5M12 14v7"/></svg><span>Pesanan Saya</span></a>
            <div class="account-popover-divider" role="separator"></div>
            <a class="account-popover-item account-popover-logout" role="menuitem" href="{{ route('customer.profile') }}#keluar">@include('partials.iconlogout')<span>Keluar dari akun</span></a>
          </div>
        </div>
      @else
        <a class="icon-button account-guest-link" id="open-account" href="{{ route('customer.login') }}" aria-label="Masuk atau daftar akun">@include('partials.iconaccount')<img class="section-six-header-icon is-loaded" src="/assets/091637c6ec74ac56.svg" alt="" width="22" height="22" data-asset="091637c6ec74ac56.svg"></a>
      @endauth
      <a class="icon-button" id="open-cart" href="/keranjang" aria-label="Buka keranjang">@include('partials.iconbag')<img class="section-six-header-icon is-loaded" src="/assets/d1031dee73c4eb18.svg" alt="" width="22" height="22" data-asset="d1031dee73c4eb18.svg"><span id="cart-count" class="count" aria-hidden="true">0</span></a>
    </div>
  </div>
  <form class="mobile-store-search" action="/katalog" method="get" role="search" aria-label="Cari produk di toko">
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4"/></svg>
    <label class="sr-only" for="mobile-store-query">Cari produk atau brand</label>
    <input id="mobile-store-query" name="q" type="search" maxlength="100" placeholder="Cari sepatu, jersey, atau brand" required>
    <button type="submit">Cari</button>
  </form>
  <div class="mobile-header-branch-bar" data-mobile-header-branch hidden>
    <button type="button" class="mobile-header-branch-btn" data-branch-open aria-label="Ganti cabang aktif">
      <span class="mobile-header-branch-meta">
        <svg class="mobile-header-branch-icon" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0Z"/><circle cx="12" cy="10" r="3"/></svg>
        <span class="mobile-header-branch-label">Cabang aktif</span>
        <span class="nav-branch-pill mobile-header-branch-pill"><span class="nav-branch-dot" aria-hidden="true"></span><span data-branch-nav-city>Purwokerto</span></span>
      </span>
      <span class="mobile-header-branch-action"><span>Ganti</span><span aria-hidden="true">&#8250;</span></span>
    </button>
  </div>
  <script id="brand-logo-data" type="application/json">{!! json_encode($headerBrandLogos, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) !!}</script>
  <script id="brand-menu-data" type="application/json">{!! json_encode($headerBrandMenu, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) !!}</script>
  <script>
    (() => {
      // The active branch is resolved server-side (BranchContext) and shared as
      // $activeBranch — never decided by localStorage. The script below only
      // mirrors that server value into the header UI.
      const serverBranch = @json($activeBranch?->slug ?? null);
      try {
        if (serverBranch !== 'purwokerto' && serverBranch !== 'purbalingga') return;
        document.documentElement.dataset.serverBranch = serverBranch;
        const city = serverBranch === 'purbalingga' ? 'Purbalingga' : 'Purwokerto';
        document.querySelectorAll('[data-branch-nav-city]').forEach(el => { el.textContent = city; });
        document.querySelectorAll('[data-branch-nav-pill], [data-mobile-header-branch]').forEach(el => { el.hidden = false; });
        document.querySelectorAll('.branch-nav-dropdown').forEach(el => { el.classList.add('has-branch'); });
        document.querySelectorAll('[data-branch-link]').forEach(el => {
          const active = el.dataset.branchLink === serverBranch;
          el.toggleAttribute('data-branch-active', active);
          const badge = el.querySelector('.branch-nav-badge');
          if (badge) badge.hidden = !active;
        });
      } catch {}
    })();
  </script>
  <nav class="phase-four-compact-nav" aria-label="Navigasi utama ringkas">
    <a href="/katalog">Koleksi</a>
    <a href="/brand">Brand</a>
    <a href="/kegiatan?tampilan=ringkas">Event</a>
    <a href="/tentang?tampilan=ringkas">Tentang Kami</a>
  </nav>
  <div id="header-search" class="header-search" hidden>
    <div class="header-search-backdrop" data-search-backdrop aria-hidden="true"></div>
    <div class="header-search-panel" role="region" aria-label="Pencarian produk">
      <div class="wrap header-search-inner">
        <div class="header-search-top">
          <form id="search-form" class="header-search-form" role="search" action="/katalog" method="get">
            <span class="header-search-icon" aria-hidden="true">@include('partials.iconsearch')</span>
            <label class="sr-only" for="query">Nama, kategori, atau brand</label>
            <input id="query" name="q" type="search" placeholder="Cari sepatu, brand (Specs, Ortuseight), atau kategori..." autocomplete="off" required>
            <button type="submit" class="button header-search-submit">Cari</button>
          </form>
          <button id="close-search" class="header-search-close" type="button" aria-label="Tutup pencarian">
            <span class="header-search-close-label">Tutup</span>
            <kbd class="header-search-kbd" aria-hidden="true">ESC</kbd>
            <span class="header-search-close-x" aria-hidden="true">&times;</span>
          </button>
        </div>
        <div class="header-search-body">
          <div class="header-search-suggestions">
            <div class="header-search-group">
              <p class="header-search-eyebrow">Pencarian Populer</p>
              <div class="header-search-tags">
                <a href="/katalog?category=Sepatu%20Running" class="header-search-tag">Sepatu Running</a>
                <a href="/katalog?category=Sepatu%20Futsal" class="header-search-tag">Sepatu Futsal</a>
                <a href="/brand?brand=Ortuseight" class="header-search-tag">Ortuseight</a>
                <a href="/brand?brand=Specs" class="header-search-tag">Specs</a>
                <a href="/brand?brand=Mills" class="header-search-tag">Mills</a>
                <a href="/brand?brand=Nineten" class="header-search-tag">Nineten</a>
                <a href="/katalog?category=Sepatu%20Bola" class="header-search-tag">Sepatu Bola</a>
                <a href="/katalog?category=Jersey" class="header-search-tag">Jersey</a>
                <a href="/katalog?category=Sandal" class="header-search-tag">Sandal</a>
              </div>
            </div>
            <div class="header-search-group">
              <p class="header-search-eyebrow">Brand Favorit</p>
              <div class="header-search-brands">
                <a href="/brand?brand=Specs">Specs</a>
                <a href="/brand?brand=Ortuseight">Ortuseight</a>
                <a href="/brand?brand=Mills">Mills</a>
                <a href="/brand?brand=Nineten">Nineten</a>
                <a href="/brand?brand=Eagle">Eagle</a>
                <a href="/brand?brand=Mizuno">Mizuno</a>
              </div>
            </div>
          </div>
          <div class="header-search-categories">
            <p class="header-search-eyebrow">Kategori Cepat</p>
            <div class="header-search-cards">
              <a href="/katalog?category=Sepatu%20Running" class="header-search-card">
                <span class="header-search-card-media"><img class="is-loaded" src="/assets/d29a61c785f8acb7.webp" data-asset="d29a61c785f8acb7.png" alt="" width="160" height="160" loading="lazy" decoding="async"></span>
                <span class="header-search-card-title">Sepatu Running</span>
              </a>
              <a href="/katalog?category=Sepatu%20Futsal" class="header-search-card">
                <span class="header-search-card-media"><img class="is-loaded" src="/assets/c5e751cc96e980dd.webp" data-asset="c5e751cc96e980dd.png" alt="" width="160" height="160" loading="lazy" decoding="async"></span>
                <span class="header-search-card-title">Sepatu Futsal</span>
              </a>
              <a href="/katalog?category=Sepatu%20Bola" class="header-search-card">
                <span class="header-search-card-media"><img class="is-loaded" src="/assets/533897aa1596aabd.webp" data-asset="533897aa1596aabd.png" alt="" width="160" height="160" loading="lazy" decoding="async"></span>
                <span class="header-search-card-title">Sepatu Bola</span>
              </a>
              <a href="/katalog?category=Sepatu%20Lifestyle" class="header-search-card">
                <span class="header-search-card-media"><img class="is-loaded" src="/assets/75d8fe35848a11ce.webp" data-asset="75d8fe35848a11ce.png" alt="" width="160" height="160" loading="lazy" decoding="async"></span>
                <span class="header-search-card-title">Sepatu Lifestyle</span>
              </a>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
  @include('partials.mobilemenu')
</header>
