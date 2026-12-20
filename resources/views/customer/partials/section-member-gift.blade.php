<section class="account-panel" data-account-panel="hadiah" aria-labelledby="heading-hadiah" @if ($initialSection !== 'hadiah') hidden @endif>
  <header class="account-panel-header"><h1 id="heading-hadiah">Detail hadiah member</h1><p>Informasi hadiah aksesori yang diberikan Planet Shoes.</p></header>
  <div class="account-card account-card-spacious">
    <div class="account-gift-head"><div><p class="account-gift-eyebrow">HADIAH AKSESORIS MEMBER</p><h2>Belum ada hadiah terverifikasi</h2></div><span class="account-soft-badge">Belum tersedia</span></div>
    <p class="account-gift-intro">Konfirmasi ketersediaan program dan hadiah ke admin toko.</p>
    <div class="account-gift-meta-grid"><div><span>Nama akun</span><strong>{{ $customer->name }}</strong><p>ID akun {{ $memberCode }} · {{ $isMember ? 'Member aktif' : 'Status reguler' }}</p></div><div><span>Batas pengambilan</span><strong>—</strong><p>Menunggu informasi program resmi.</p></div></div>
  </div>
  <div class="account-info-box"><h3>Informasi pengambilan</h3><p>Admin akan memberikan informasi pengambilan saat hadiah dialokasikan. Kode pengambilan belum tersedia.</p></div>
  <div class="account-equal-actions"><a href="#member" class="account-btn account-btn-outline" data-account-nav="member">Kembali ke member</a><a href="/kontak" class="account-btn account-btn-primary">Hubungi admin</a></div>
</section>
