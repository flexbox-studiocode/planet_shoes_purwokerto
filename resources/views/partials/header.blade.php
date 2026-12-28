@if (session('logout_success'))
  <div class="logout-success-toast" data-logout-toast role="status" aria-live="polite">
    <span class="logout-success-icon" aria-hidden="true">✓</span>
    <div><strong>Berhasil keluar!</strong><br><span>Kamu telah berhasil keluar dari akun Planet Shoes. Sampai jumpa kembali!</span></div>
    <span class="logout-success-countdown" data-logout-countdown>3</span>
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
            <div class="mega-heading"><div><span class="mega-eyebrow">PILIH MEREK FAVORITMU</span><h2>Jelajahi brand</h2></div><a class="mega-all" href="/brand">Lihat brand <span aria-hidden="true">&#8599;</span></a></div>
            <div class="brand-browser"><div class="brand-browser-sidebar"><label class="brand-menu-search"><span class="sr-only">Cari merek</span><input id="brand-menu-query" type="search" placeholder="Cari merek..." autocomplete="off" data-autofocus></label><p id="brand-menu-count" class="brand-menu-count" role="status">49 merek</p><ul id="brand-menu-list" class="brand-menu-list"></ul><p id="brand-menu-empty" class="brand-menu-empty" hidden>Merek tidak ditemukan.</p></div>
              <section class="brand-browser-detail" aria-labelledby="brand-menu-title"><div class="brand-detail-heading"><span class="mega-eyebrow">PILIH KATEGORI</span><h3 id="brand-menu-title">Mulai dari merekmu.</h3><a id="brand-menu-all" class="brand-menu-all" hidden>Lihat semua produk <span aria-hidden="true">&#8599;</span></a></div><p id="brand-menu-hint" class="brand-menu-hint">Pilih merek, lalu tentukan jenis produk yang ingin kamu lihat.</p><div id="brand-menu-categories" class="brand-menu-categories" hidden></div></section>
            </div>
          </div>
        </div><a href="/kegiatan"><span class="nav-label">Kegiatan</span></a><a href="/tentang"><span class="nav-label">Tentang Kami</span></a>
        <div class="nav-dropdown branch-nav-dropdown has-page-link"><a href="/cabang" class="nav-page-link"><span class="nav-label">Cabang</span></a><button type="button" class="nav-trigger nav-branch-trigger" data-nav-toggle="nav-branches" aria-label="Buka daftar cabang" aria-expanded="false" aria-controls="nav-branches"><span class="sr-only">Cabang</span><span class="nav-branch-pill" data-branch-nav-pill hidden><span class="nav-branch-dot" aria-hidden="true"></span><span class="nav-branch-city-slot"><span class="nav-branch-city" data-branch-nav-city>Purwokerto</span></span></span><span class="nav-chevron" aria-hidden="true"></span></button><div id="nav-branches" class="nav-panel branch-nav-panel" hidden><a href="/cabang#purwokerto" data-branch-link="purwokerto"><span>Planet Shoes Purwokerto</span><span class="branch-nav-badge" hidden>Aktif</span></a><a href="/cabang#purbalingga" data-branch-link="purbalingga"><span>Planet Shoes Purbalingga</span><span class="branch-nav-badge" hidden>Aktif</span></a></div></div>
        @auth('customer')
          <a class="mobile-account-link is-authenticated" href="{{ route('customer.profile') }}"><span class="nav-label">Akun Saya</span><span class="mobile-account-status">Aktif</span></a>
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
        <div class="account-menu-dropdown" data-account-dropdown>
          <button class="icon-button account-auth-trigger is-authenticated" id="open-account" type="button" data-account-toggle="header-account-menu" aria-label="Menu akun" aria-expanded="false" aria-controls="header-account-menu" aria-haspopup="menu"@if (request()->routeIs('customer.profile')) aria-current="page"@endif>
            <span class="account-auth-ring" aria-hidden="true">
              <svg class="account-auth-silhouette" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><circle cx="12" cy="8.5" r="4"/><path d="M4.5 19.5c0-3.6 3.4-6 7.5-6s7.5 2.4 7.5 6v.5h-15v-.5Z"/></svg>
              <span class="account-auth-check" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 6 9 17l-5-5"/></svg></span>
            </span>
          </button>
          <div id="header-account-menu" class="account-popover" role="menu" aria-label="Menu akun" hidden>
            <div class="account-popover-head">
              <span class="account-popover-avatar" aria-hidden="true">{{ collect(explode(' ', trim((string) auth('customer')->user()->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') ?: 'PS' }}</span>
              <div class="account-popover-identity">
                <p class="account-popover-name">{{ auth('customer')->user()->name }}</p>
                <p class="account-popover-email">{{ auth('customer')->user()->email }}</p>
              </div>
            </div>
            <a class="account-popover-item" role="menuitem" href="{{ route('customer.profile') }}">@include('partials.iconaccount')<span>Profil &amp; Akun Saya</span></a>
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
  <script>
    (() => {
      try {
        const b = localStorage.getItem('planet_shoes_preferred_branch');
        if (b !== 'purwokerto' && b !== 'purbalingga') return;
        const city = b === 'purbalingga' ? 'Purbalingga' : 'Purwokerto';
        document.querySelectorAll('[data-branch-nav-city]').forEach(el => { el.textContent = city; });
        document.querySelectorAll('[data-branch-nav-pill], [data-mobile-header-branch]').forEach(el => { el.hidden = false; });
        document.querySelectorAll('.branch-nav-dropdown').forEach(el => { el.classList.add('has-branch'); });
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
                <a href="/katalog?category=Running" class="header-search-tag">Sepatu Running</a>
                <a href="/katalog?category=Futsal" class="header-search-tag">Sepatu Futsal</a>
                <a href="/katalog?brand=Ortuseight" class="header-search-tag">Ortuseight</a>
                <a href="/katalog?brand=Specs" class="header-search-tag">Specs</a>
                <a href="/katalog?brand=Mills" class="header-search-tag">Mills</a>
                <a href="/katalog?brand=Nineten" class="header-search-tag">Nineten</a>
                <a href="/katalog?category=Sepak%20Bola" class="header-search-tag">Sepatu Bola</a>
                <a href="/katalog?category=Jersey" class="header-search-tag">Jersey</a>
                <a href="/katalog?category=Sandal" class="header-search-tag">Sandal</a>
              </div>
            </div>
            <div class="header-search-group">
              <p class="header-search-eyebrow">Brand Favorit</p>
              <div class="header-search-brands">
                <a href="/katalog?brand=Specs">Specs</a>
                <a href="/katalog?brand=Ortuseight">Ortuseight</a>
                <a href="/katalog?brand=Mills">Mills</a>
                <a href="/katalog?brand=Nineten">Nineten</a>
                <a href="/katalog?brand=Eagle">Eagle</a>
                <a href="/katalog?brand=Mizuno">Mizuno</a>
              </div>
            </div>
          </div>
          <div class="header-search-categories">
            <p class="header-search-eyebrow">Kategori Cepat</p>
            <div class="header-search-cards">
              <a href="/katalog?category=Running" class="header-search-card">
                <span class="header-search-card-media"><img class="is-loaded" src="/assets/d29a61c785f8acb7.webp" data-asset="d29a61c785f8acb7.png" alt="" width="160" height="160" loading="lazy" decoding="async"></span>
                <span class="header-search-card-title">Sepatu Running</span>
              </a>
              <a href="/katalog?category=Futsal" class="header-search-card">
                <span class="header-search-card-media"><img class="is-loaded" src="/assets/c5e751cc96e980dd.webp" data-asset="c5e751cc96e980dd.png" alt="" width="160" height="160" loading="lazy" decoding="async"></span>
                <span class="header-search-card-title">Sepatu Futsal</span>
              </a>
              <a href="/katalog?category=Sepak%20Bola" class="header-search-card">
                <span class="header-search-card-media"><img class="is-loaded" src="/assets/533897aa1596aabd.webp" data-asset="533897aa1596aabd.png" alt="" width="160" height="160" loading="lazy" decoding="async"></span>
                <span class="header-search-card-title">Sepatu Bola</span>
              </a>
              <a href="/katalog?category=Lifestyle" class="header-search-card">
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
