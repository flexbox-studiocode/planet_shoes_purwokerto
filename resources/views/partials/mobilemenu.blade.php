<dialog id="mobile-nav-dialog" class="section-six-drawer section-six-menu-drawer" aria-labelledby="mobile-nav-title">
  <div class="section-six-drawer-head">
    <a class="logo" href="/" aria-label="Planet Shoes, beranda"><span>planet<span>shoes</span></span><img class="is-loaded" src="/assets/551d40425f15fd56.webp" data-asset="551d40425f15fd56.png" alt="" width="157" height="117"></a>
    <form method="dialog"><button class="section-six-drawer-close" type="submit" aria-label="Tutup menu"><img class="is-loaded" src="/assets/998d1a66aa00687a.svg" alt="" width="20" height="20"></button></form>
  </div>
  <nav class="section-six-menu-content" aria-label="Navigasi mobile">
    <a href="/katalog" class="mobile-nav-cta" translate="no" data-mobile-menu-all-products>
      <svg class="mobile-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8h12l-1 12H7L6 8Z"/><path d="M9 8a3 3 0 0 1 6 0"/></svg>
      <span>Lihat Semua Produk</span>
    </a>

    <div class="mobile-nav-section">
      <h2 id="mobile-nav-title" class="mobile-nav-eyebrow">Mulai Belanja</h2>
      <a href="/" class="mobile-nav-row" data-mobile-nav-link="/">
        <svg class="mobile-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5.5 9.5V20h13V9.5"/></svg>
        <span>Beranda</span>
      </a>
      <div class="mobile-nav-row mobile-nav-row-static">
        <svg class="mobile-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/></svg>
        <span>Kategori</span>
      </div>
      <div id="mobile-shopping-categories" class="mobile-nav-chips" aria-label="Kategori produk"></div>
      <a href="/kategori" class="mobile-all-categories">Lihat semua kategori <span aria-hidden="true">&rarr;</span></a>
      <a href="/brand" class="mobile-nav-row" data-mobile-nav-link="/brand">
        <svg class="mobile-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.5 12.5 12 21l-8.5-8.5V4h8.5l8.5 8.5Z"/><circle cx="7.5" cy="8" r="1.2"/></svg>
        <span>Brand</span>
        <span class="mobile-nav-badge">49 brand</span>
      </a>
    </div>

    <div class="mobile-nav-section">
      <p class="mobile-nav-eyebrow">Tentang &amp; Lokasi</p>
      <a href="/kegiatan" class="mobile-nav-row" data-mobile-nav-link="/kegiatan">
        <svg class="mobile-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M8 3.5v3M16 3.5v3M3.5 10h17"/></svg>
        <span>Kegiatan</span>
      </a>
      <a href="/tentang" class="mobile-nav-row" data-mobile-nav-link="/tentang">
        <svg class="mobile-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 11v5M12 8h.01"/></svg>
        <span>Tentang Kami</span>
      </a>
      <div class="mobile-nav-branch-block">
        <div class="mobile-nav-row mobile-nav-row-static">
          <svg class="mobile-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
          <span data-mobile-menu-branch-label translate="no">Cabang</span>
          <button type="button" class="mobile-nav-branch-change" data-branch-open>Ganti</button>
        </div>
        <div class="mobile-nav-branches">
          <a href="/cabang#purwokerto" class="mobile-nav-branch-pill" data-branch-link="purwokerto"><span>Purwokerto</span><span class="branch-nav-badge" hidden>Aktif</span></a>
          <a href="/cabang#purbalingga" class="mobile-nav-branch-pill" data-branch-link="purbalingga"><span>Purbalingga</span><span class="branch-nav-badge" hidden>Aktif</span></a>
        </div>
      </div>
    </div>

    <div class="mobile-nav-section mobile-nav-account-section">
      <p class="mobile-nav-eyebrow">Akun</p>
      @auth('customer')
        @php
          $mobileCustomer = auth('customer')->user();
          $mobileIsMember = (bool) $mobileCustomer?->isMember();
          $mobilePoints = (int) ($mobileCustomer?->membership_points ?? 0);
        @endphp
        <div class="mobile-nav-account-card is-authenticated">
          <div class="mobile-nav-account-top">
            <span class="mobile-nav-account-avatar" aria-hidden="true">{{ collect(explode(' ', trim((string) $mobileCustomer->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') ?: 'PS' }}</span>
            <div class="mobile-nav-account-meta">
              <div class="mobile-nav-account-name-row">
                <p class="mobile-nav-account-name">{{ $mobileCustomer->name }}</p>
                @if ($mobileIsMember)
                  @include('partials.member-crown-mark', ['size' => 16, 'label' => 'Member Aktif'])
                @else
                  <span class="ps-regular-pill-badge">Reguler</span>
                @endif
              </div>
              <p class="mobile-nav-account-sub">{{ $mobileIsMember ? number_format($mobilePoints, 0, ',', '.').' Poin Member' : $mobileCustomer->email }}</p>
            </div>
            <a class="mobile-nav-account-profile" href="{{ route('customer.profile') }}">Profil</a>
          </div>
          <div class="mobile-nav-account-links">
            <a class="mobile-nav-account-link" href="{{ route('customer.profile') }}#member">{{ $mobileIsMember ? 'Member & Poin Saya' : 'Gabung Member' }}</a>
            <a class="mobile-nav-account-link" href="{{ route('customer.profile') }}#pesanan">Pesanan Saya</a>
            <a class="mobile-nav-account-logout" href="{{ route('customer.profile') }}#keluar">@include('partials.iconlogout')<span>Keluar dari akun</span></a>
          </div>
        </div>
      @else
        <div class="mobile-nav-account-card">
          <div class="mobile-nav-account-top">
            <span class="mobile-nav-account-avatar is-guest" aria-hidden="true">@include('partials.iconaccount')</span>
            <div class="mobile-nav-account-meta">
              <p class="mobile-nav-account-name">Belum masuk</p>
              <p class="mobile-nav-account-sub">Masuk untuk pantau pesanan</p>
            </div>
            <a class="mobile-nav-account-login" href="{{ route('customer.login') }}">Masuk</a>
          </div>
        </div>
      @endauth
    </div>

    <a class="section-six-layout-link text-link" href="/?tampilan=ringkas" hidden>Tampilan ringkas</a>
    <a class="section-six-layout-link text-link phase-four-secondary-layout" href="/tentang?tampilan=profil" hidden>Profil koleksi</a>
    <a class="section-six-layout-link text-link phase-four-contact-layout" href="/pengaduan?tampilan=kontak" hidden>Pengaduan &amp; kontak resmi</a>
  </nav>
  <div class="section-six-menu-footer">
    <div class="section-six-menu-language">
      <div translate="no" role="group" aria-label="Bahasa">
        <button type="button" data-mobile-language="id" aria-pressed="true">ID</button>
        <button type="button" data-mobile-language="en" aria-pressed="false">EN</button>
      </div>
    </div>
    <a class="mobile-nav-wa" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">
      <svg class="mobile-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.8 7L4 20.5l1.5-4.7A8 8 0 1 1 21 12Z"/></svg>
      <span>Bantuan WA</span>
    </a>
  </div>
</dialog>
