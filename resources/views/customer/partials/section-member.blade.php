<section class="account-panel" data-account-panel="member" aria-labelledby="heading-member" @if ($initialSection !== 'member') hidden @endif>
  <header class="account-panel-header"><h1 id="heading-member">Member Planet Shoes</h1><p>Informasi keanggotaan dan benefit dari Planet Shoes.</p></header>
  <div class="account-member-hero">
    <div class="account-member-hero-left"><p class="account-banner-eyebrow">PLANET SHOES / MEMBER</p><h2>{{ $customer->name }}</h2><p class="account-member-meta">ID akun {{ $memberCode }} · Bergabung {{ $joinedDate }}</p></div>
    <div class="account-member-hero-right"><span class="account-yellow-pill">{{ $isMember ? 'Member aktif' : 'Status reguler' }}</span><p class="account-member-benefit-count">{{ number_format((int) $customer->membership_points, 0, ',', '.') }} poin</p>@if($customer->membership_ends_at)<p class="account-member-note">Berlaku s.d. {{ $customer->membership_ends_at->locale('id')->translatedFormat('j F Y') }}</p>@endif</div>
  </div>
  <div class="account-subsection">
    <div class="account-subsection-header"><h2>Benefit untukmu</h2></div>
    <div class="account-benefit-grid">
      <article class="account-benefit-card"><span class="account-soft-badge">DISKON MEMBER</span><h3>Informasi diskon</h3><p>Konfirmasi benefit dan syarat diskon dengan admin Planet Shoes.</p><p class="account-benefit-status">Belum ada diskon terverifikasi untuk akun ini.</p><a href="/kontak" class="account-btn account-btn-outline account-btn-block">Tanya diskon member</a></article>
      <article class="account-benefit-card"><span class="account-soft-badge is-muted">HADIAH AKSESORIS</span><h3>Informasi hadiah</h3><p>Hadiah yang diberikan admin akan tersedia setelah program dikonfirmasi.</p><p class="account-benefit-status">Belum ada alokasi hadiah terverifikasi.</p><a href="#hadiah" class="account-btn account-btn-outline account-btn-block" data-account-nav="hadiah">Lihat informasi hadiah</a></article>
    </div>
  </div>
  <div class="account-guide-box"><h2>Benefit member</h2><p>Konfirmasi status keanggotaan, diskon, dan hadiah melalui kontak resmi toko.</p><a href="/kontak" class="text-link">Hubungi Planet Shoes</a></div>
  <div class="account-card account-card-flush"><div class="account-history-header"><h2>Riwayat benefit</h2></div><p class="account-footnote">Riwayat benefit belum tersedia pada sistem.</p></div>
</section>
