<section class="account-panel" data-account-panel="member" aria-labelledby="heading-member" @if ($initialSection !== 'member') hidden @endif>
  <header class="account-panel-header">
    <h1 id="heading-member">Member Planet Shoes</h1>
    <p>Diskon spesial dan hadiah dari admin, khusus untukmu.</p>
  </header>

  <div class="account-member-hero">
    <div class="account-member-hero-left">
      <p class="account-banner-eyebrow">PLANET SHOES / MEMBER</p>
      <h2>{{ $customer->name }}</h2>
      <p class="account-member-meta">{{ $memberCode }} &nbsp;·&nbsp; Bergabung {{ $joinedDate }}</p>
    </div>
    <div class="account-member-hero-right">
      <span class="account-yellow-pill">{{ $isMember ? 'Member aktif' : 'Status reguler' }}</span>
      <p class="account-member-benefit-count">2 benefit tersedia</p>
      <p class="account-member-note">Diberikan khusus oleh admin</p>
    </div>
  </div>

  <div class="account-subsection">
    <div class="account-subsection-header">
      <h2>Benefit untukmu</h2>
      <span>Periode Desember 2026</span>
    </div>

    <div class="account-benefit-grid">
      <article class="account-benefit-card">
        <span class="account-soft-badge">DISKON MEMBER</span>
        <h3>Diskon 10%</h3>
        <p>Hemat hingga Rp50.000 dengan minimum belanja Rp500.000.</p>
        <div class="account-benefit-expiry">
          <img src="{{ asset('assets/a68bbf7750d2b36c.svg') }}" alt="" width="16" height="16">
          <span>Berlaku s.d. 31 Desember 2026</span>
        </div>
        <p class="account-benefit-status">Tersedia · 1 kali penggunaan</p>
        <a href="{{ route('catalog') }}" class="account-btn account-btn-primary account-btn-block">Belanja dengan diskon</a>
      </article>

      <article class="account-benefit-card">
        <span class="account-soft-badge is-muted">HADIAH AKSESORIS</span>
        <h3>Kaos kaki gratis</h3>
        <p>1 pasang kaos kaki Planet Shoes, warna hitam.</p>
        <div class="account-benefit-expiry">
          <img src="{{ asset('assets/a68bbf7750d2b36c.svg') }}" alt="" width="16" height="16">
          <span>Berlaku s.d. 31 Desember 2026</span>
        </div>
        <p class="account-benefit-status">Siap diambil di toko</p>
        <a href="#hadiah" class="account-btn account-btn-outline account-btn-block" data-account-nav="hadiah">Lihat cara pengambilan</a>
      </article>
    </div>
  </div>

  <div class="account-guide-box">
    <h2>Benefitmu, cara pakainya mudah.</h2>
    <div class="account-guide-steps">
      <div>
        <p class="account-guide-step-title">01 &nbsp;Pilih benefit</p>
        <p class="account-guide-step-desc">Lihat diskon atau hadiah yang diberikan admin.</p>
      </div>
      <div>
        <p class="account-guide-step-title">02 &nbsp;Gunakan benefit</p>
        <p class="account-guide-step-desc">Pilih diskon di checkout atau tunjukkan detail hadiah di toko.</p>
      </div>
      <div>
        <p class="account-guide-step-title">03 &nbsp;Nikmati keuntungannya</p>
        <p class="account-guide-step-desc">Setiap benefit berlaku satu kali sesuai syarat program.</p>
      </div>
    </div>
  </div>

  <div class="account-card account-card-flush">
    <div class="account-history-header">
      <h2>Riwayat benefit</h2>
      <span>2 aktivitas</span>
    </div>
    <div class="account-history-row">
      <div>
        <p class="account-history-title">Member Desember · Diskon 10%</p>
        <p class="account-history-meta">Diberikan admin · 7 Des 2026</p>
      </div>
      <span class="account-soft-badge is-light">Tersedia</span>
    </div>
    <div class="account-history-row">
      <div>
        <p class="account-history-title">Hadiah kaos kaki · 1 pasang</p>
        <p class="account-history-meta">Diberikan admin · 7 Des 2026</p>
      </div>
      <span class="account-soft-badge is-light">Siap diambil</span>
    </div>
  </div>

  <div class="account-terms-note">
    <p class="account-terms-title">Benefit ditentukan oleh admin Planet Shoes.</p>
    <p>Diskon tidak dapat digabung dengan promo lain. Hadiah tersedia sesuai alokasi untuk akunmu dan tidak dapat ditukar dengan uang.</p>
  </div>
</section>
