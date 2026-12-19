<section class="account-panel" data-account-panel="hadiah" aria-labelledby="heading-hadiah" @if ($initialSection !== 'hadiah') hidden @endif>
  <header class="account-panel-header">
    <h1 id="heading-hadiah">Detail hadiah member</h1>
    <p>Hadiah kecil untuk setiap langkahmu bersama Planet Shoes.</p>
  </header>

  <div class="account-card account-card-spacious">
    <div class="account-gift-head">
      <div>
        <p class="account-gift-eyebrow">HADIAH AKSESORIS MEMBER</p>
        <h2>Kaos kaki Planet Shoes</h2>
      </div>
      <span class="account-yellow-pill account-yellow-pill-lg">Siap diambil</span>
    </div>

    <p class="account-gift-intro">Terima kasih sudah menjadi bagian dari Planet Shoes. Hadiah ini diberikan admin khusus untuk akunmu.</p>

    <div class="account-gift-specs">
      <div>
        <span>Jumlah</span>
        <strong>1 pasang</strong>
      </div>
      <div>
        <span>Warna</span>
        <strong>Hitam</strong>
      </div>
      <div>
        <span>Program</span>
        <strong>Hadiah kaos kaki</strong>
      </div>
    </div>

    <div class="account-gift-meta-grid">
      <div>
        <span>Penerima hadiah</span>
        <strong>{{ $customer->name }}</strong>
        <p>{{ $memberCode }} · {{ $isMember ? 'Member aktif' : 'Status reguler' }}</p>
      </div>
      <div>
        <span>Batas pengambilan</span>
        <strong>31 Desember 2026</strong>
        <p>Diberikan admin · 7 Desember 2026</p>
      </div>
    </div>
  </div>

  <div class="account-pickup-card">
    <p class="account-banner-eyebrow">TUNJUKKAN KEPADA ADMIN DI TOKO</p>
    <div class="account-pickup-code-row">
      <p class="account-pickup-code" data-pickup-code="{{ $giftCode }}">{{ $giftCode }}</p>
      <button type="button" class="account-btn account-btn-outline-dark account-btn-sm" data-copy-pickup-code>Salin kode</button>
    </div>
    <p class="account-pickup-owner">Kode ini hanya untuk {{ $customer->name }} · {{ $memberCode }}</p>
    <p class="account-pickup-note">Buka halaman ini saat mengambil hadiah. Admin akan memverifikasi keanggotaan dan mencatat penyerahan.</p>
  </div>

  <div class="account-card">
    <h2>Cara mengambil hadiahmu</h2>
    <ol class="account-steps-list">
      <li>
        <span class="account-step-num">01</span>
        <div>
          <strong>Datang ke Planet Shoes Purwokerto</strong>
          <p>Hadiah diambil langsung di toko sebelum 31 Desember 2026.</p>
        </div>
      </li>
      <li>
        <span class="account-step-num">02</span>
        <div>
          <strong>Tunjukkan detail hadiah ini</strong>
          <p>Perlihatkan kode pengambilan dan ID member kepada admin.</p>
        </div>
      </li>
      <li>
        <span class="account-step-num">03</span>
        <div>
          <strong>Terima hadiah dari admin</strong>
          <p>Setelah diserahkan, status hadiah akan berubah menjadi Sudah diambil.</p>
        </div>
      </li>
    </ol>
  </div>

  <div class="account-info-box">
    <h3>Ketentuan hadiah</h3>
    <p>Hadiah berlaku satu kali untuk member yang tertera, tidak dapat dipindahtangankan, dan tidak dapat ditukar dengan uang. Penyerahan hanya dapat dikonfirmasi oleh admin.</p>
  </div>

  <div class="account-equal-actions">
    <a href="#member" class="account-btn account-btn-outline" data-account-nav="member">Kembali ke member</a>
    <a href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer" class="account-btn account-btn-primary">Hubungi admin</a>
  </div>
</section>
