<dialog id="account-help-dialog" class="info-dialog" aria-labelledby="account-help-title">
  <form method="dialog" class="dialog-close-form">
    <button class="icon-button dialog-close-red is-circle" aria-label="Tutup informasi">
      <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M3.5 3.5l9 9M12.5 3.5l-9 9"/></svg>
    </button>
  </form>
  <div class="dialog-badge-yellow" aria-hidden="true">
    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="12" r="4"/><path d="M12 12h9M18 12v3M21 12v2"/></svg>
  </div>
  <p class="eyebrow dialog-pill-eyebrow">BANTUAN AKUN</p>
  <h2 id="account-help-title" class="dialog-center-title">Lupa kata sandi?</h2>
  <p class="dialog-center-desc">Kami dapat mengirim tautan reset ke email terdaftarmu, atau dibantu langsung oleh admin via WhatsApp.</p>
  <div class="dialog-stacked-actions">
    <a class="button dialog-btn-dark" href="{{ route('customer.password.request') }}">Reset via Email</a>
    <a class="button dialog-btn-yellow" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Hubungi via WhatsApp</a>
  </div>
  <p class="dialog-foot-link"><a class="text-link" href="/kontak">Hubungi Planet Shoes</a></p>
</dialog>
<dialog id="size-dialog" class="info-dialog size-dialog" aria-labelledby="size-title">
  <div class="size-dialog-head">
    <h2 id="size-title">Panduan ukuran sepatu</h2>
    <form method="dialog">
      <button class="icon-button dialog-close-red is-square" aria-label="Tutup panduan ukuran">
        <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M3.5 3.5l9 9M12.5 3.5l-9 9"/></svg>
      </button>
    </form>
  </div>
  <div class="size-dialog-body">
    <div class="size-dialog-table-wrap">
      <table class="size-quick-table">
        <thead>
          <tr><th scope="col">EU</th><th scope="col">UK</th><th scope="col">Panjang kaki (cm)</th></tr>
        </thead>
        <tbody>
          <tr><td>38</td><td>5</td><td>23.3 cm</td></tr>
          <tr class="is-tinted"><td>39⅓</td><td>6</td><td>24.2 cm</td></tr>
          <tr><td>40</td><td>6.5</td><td>24.6 cm</td></tr>
          <tr class="is-tinted"><td>41⅓</td><td>7.5</td><td>25.5 cm</td></tr>
          <tr><td>42</td><td>8</td><td>25.9 cm</td></tr>
          <tr class="is-tinted"><td>43⅓</td><td>9</td><td>26.7 cm</td></tr>
          <tr><td>44</td><td>9.5</td><td>27.1 cm</td></tr>
        </tbody>
      </table>
    </div>
    <p class="size-dialog-diagram size-dialog-tip"><strong>Tip ukur kaki:</strong> letakkan kaki di kertas dengan tumit menempel dinding, tandai ujung jari terpanjang, lalu cocokkan panjang cm dengan tabel. Jika di antara dua ukuran, pilih lebih besar.</p>
  </div>
  <div class="size-dialog-footer">
    <a class="button dialog-btn-outline" href="/panduan-ukuran">Lihat panduan lengkap</a>
    <a class="button dialog-btn-yellow" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Tanya ukuran ke toko</a>
  </div>
</dialog>
<dialog id="photo-dialog" aria-labelledby="photo-title"><div class="dialog-head"><h2 id="photo-title">Foto produk</h2><form method="dialog"><button class="icon-button photo-dialog-close" aria-label="Tutup foto">&times;</button></form></div><div id="photo-preview"></div></dialog>
<dialog id="login-required-dialog" class="info-dialog login-required-dialog" aria-labelledby="login-required-title" aria-describedby="login-required-desc">
  <form method="dialog" class="login-dialog-close-form">
    <button class="icon-button login-dialog-close" aria-label="Tutup">
      <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M3.5 3.5l9 9M12.5 3.5l-9 9"/></svg>
    </button>
  </form>
  <div class="login-dialog-badge" aria-hidden="true">
    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8h12l1 12H5L6 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/><circle cx="12" cy="14" r="1.2" fill="currentColor"/></svg>
  </div>
  <p class="eyebrow login-dialog-eyebrow">MASUK AKUN</p>
  <h2 id="login-required-title" class="login-dialog-title">Wajib masuk untuk melanjutkan</h2>
  <p id="login-required-desc" class="login-dialog-desc">Masuk ke akun Planet Shoes atau buat akun baru untuk menyelesaikan pesananmu.</p>
  <div class="login-dialog-actions">
    <a class="button dark login-dialog-btn-login" href="/checkout/masuk" data-login-required-login>Masuk</a>
    <a class="button login-dialog-btn-register" href="/daftar" data-login-required-register>Buat akun</a>
  </div>
  <p class="login-dialog-reassurance">
    <span class="login-dialog-check" aria-hidden="true">
      <svg viewBox="0 0 20 20" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10.5l4 4L16 6"/></svg>
    </span>
    <span>Keranjang &amp; pilihan ukuranmu tetap tersimpan otomatis.</span>
  </p>
</dialog>
<dialog id="branch-dialog" class="branch-dialog" aria-labelledby="branch-dialog-title" aria-describedby="branch-dialog-desc">
  <div class="branch-dialog-intro">
    <h2 id="branch-dialog-title" tabindex="-1">Pilih cabang toko</h2>
    <img class="branch-dialog-shoe" src="/assets/14d14f2678ff9b79.webp" alt="" width="319" height="132" loading="lazy" decoding="async">
    <p id="branch-dialog-desc">Pilih lokasi toko untuk mulai belanja.</p>
    <p class="branch-picker-feedback" data-branch-feedback role="alert" hidden></p>
  </div>
  <div class="branch-picker-grid" role="group" aria-label="Daftar cabang Planet Shoes">
    <button type="button" class="branch-option" data-branch-select="purwokerto" aria-pressed="false">
      <span class="branch-option-label"><strong class="branch-option-name">Purwokerto</strong><span class="branch-option-area">Kab. Banyumas</span></span>
      <span class="branch-option-badge" hidden>Dipilih</span>
      <span class="branch-option-arrow" aria-hidden="true">&#8594;</span>
    </button>
    <button type="button" class="branch-option" data-branch-select="purbalingga" aria-pressed="false">
      <span class="branch-option-label"><strong class="branch-option-name">Purbalingga</strong><span class="branch-option-area">Kab. Purbalingga</span></span>
      <span class="branch-option-badge" hidden>Dipilih</span>
      <span class="branch-option-arrow" aria-hidden="true">&#8594;</span>
    </button>
  </div>
  <form id="branch-switch-form" method="post" action="{{ route('branch.switch') }}" data-status-url="{{ route('branch.status') }}" hidden>
    @csrf
    <input type="hidden" name="branch" value="">
  </form>
</dialog>
<dialog id="cart-success-dialog" class="info-dialog cart-success-dialog" aria-labelledby="cart-success-title" aria-describedby="cart-success-desc" aria-modal="true">
  <div class="cart-strip-head">
    <span class="cart-strip-title">
      <span class="cart-strip-check" aria-hidden="true">
        <svg viewBox="0 0 20 20" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10.5l4 4L16 6"/></svg>
      </span>
      <h2 id="cart-success-title">Berhasil ditambahkan ke keranjang</h2>
    </span>
    <form method="dialog">
      <button class="icon-button dialog-close-red is-outline" aria-label="Tutup pemberitahuan">
        <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M3.5 3.5l9 9M12.5 3.5l-9 9"/></svg>
      </button>
    </form>
  </div>
  <p id="cart-success-desc" class="sr-only">Konfirmasi produk masuk keranjang belanja.</p>
  <div class="cart-strip-body">
    <div class="cart-strip-thumb" aria-hidden="true">
      <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 16h18v2H3z"/><path d="M4 16v-3c0-2 1-3 3-3h3l3 2h5c1.5 0 2 1 2 2.5V16"/></svg>
    </div>
    <div class="cart-success-product" data-success-product></div>
  </div>
  <div class="cart-strip-actions">
    <a class="button dialog-btn-outline" href="/katalog" data-success-continue>Lanjut Belanja</a>
    <a class="button dialog-btn-dark cart-success-primary" href="/keranjang" data-success-cart-link>Lihat Keranjang</a>
  </div>
</dialog>
<dialog id="buy-now-dialog" class="info-dialog buy-now-dialog" aria-labelledby="buy-now-title" aria-describedby="buy-now-desc" aria-modal="true">
  <div class="buy-now-accent" aria-hidden="true"></div>
  <div class="buy-now-inner">
    <div class="buy-now-head">
      <div>
        <h2 id="buy-now-title">Konfirmasi pilihan</h2>
      </div>
      <form method="dialog">
        <button class="icon-button buy-now-close" aria-label="Tutup pilihan">
          <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M3.5 3.5l9 9M12.5 3.5l-9 9"/></svg>
        </button>
      </form>
    </div>
    <p id="buy-now-desc" class="sr-only">Periksa warna, ukuran, dan jumlah sebelum checkout.</p>
    <div class="buy-now-receipt">
      <div data-buy-photo></div>
      <div><strong data-buy-name></strong><span data-buy-price></span></div>
    </div>
    <div data-buy-options></div>
    <div class="buy-now-quantity"><strong>Jumlah</strong><div data-buy-quantity></div></div>
    <div class="buy-now-total"><span>Subtotal produk</span><strong data-buy-total aria-live="polite"></strong></div>
    <p class="muted">Ongkir dihitung saat checkout.</p>
    <p data-buy-error role="alert" hidden></p>
    <div class="buy-now-actions">
      <button type="button" class="button dialog-btn-outline" data-success-cancel>Batal</button>
      <button type="button" class="button dialog-btn-yellow" data-buy-confirm>Beli sekarang</button>
    </div>
  </div>
</dialog>
<p class="toast" id="toast" role="status" hidden></p>
