<section class="account-panel" data-account-panel="keluar" aria-labelledby="heading-keluar" @if ($initialSection !== 'keluar') hidden @endif>
  <header class="account-panel-header">
    <h1 id="heading-keluar">Keluar akun</h1>
    <p>Kelola sesi masuk akun Planet Shoes di perangkat ini.</p>
  </header>

  <div class="account-card account-logout-card">
    <span class="account-yellow-pill account-yellow-pill-square">SESI AKUN</span>
    <h2>Yakin ingin keluar?</h2>
    <p class="account-logout-intro">Kamu akan keluar dari akun Planet Shoes di perangkat ini. Pastikan semua perubahan profil sudah disimpan.</p>

    <div class="account-logout-identity">
      <p class="account-logout-identity-label">Akun yang sedang digunakan</p>
      <p class="account-logout-identity-name">{{ $customer->name }}</p>
      <p class="account-logout-identity-email">{{ $customer->email }}</p>
    </div>

    <div class="account-logout-keep">
      <h3>Data dan benefitmu tetap tersimpan.</h3>
      <p>Pesanan, alamat, dan keanggotaan tetap tersimpan di akun. Draf pengaduan tersimpan pada perangkat ini.</p>
    </div>

    <div class="account-equal-actions">
      <a href="#profil" class="account-btn account-btn-outline" data-account-nav="profil">Tetap masuk</a>
      <form class="account-logout-form" method="post" action="{{ route('customer.logout') }}">
        @csrf
        <button type="submit" class="account-btn account-btn-primary account-btn-block">Ya, keluar akun</button>
      </form>
    </div>

    <p class="account-helper-text">Setelah keluar, kamu tetap dapat melihat katalog dan kembali masuk kapan saja.</p>
  </div>

  <div class="account-info-box">
    <h3>Menggunakan perangkat bersama?</h3>
    <p>Keluar dari akun sebelum meninggalkan perangkat untuk melindungi informasi pribadimu.</p>
  </div>
</section>
