<dialog id="account-help-dialog" class="info-dialog" aria-labelledby="account-help-title">
  <div class="dialog-head info-dialog-head">
    <div>
      <p class="eyebrow dialog-eyebrow">BANTUAN AKUN</p>
      <h2 id="account-help-title">Pemulihan kata sandi</h2>
    </div>
    <form method="dialog"><button class="icon-button" aria-label="Tutup informasi">&times;</button></form>
  </div>
  <div class="info-dialog-callout"><p class="muted">Pemulihan kata sandi belum diaktifkan.</p></div>
  <div class="info-dialog-actions">
    <a class="button dark" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Hubungi via WhatsApp</a>
    <a class="text-link" href="/kontak">Hubungi Planet Shoes</a>
  </div>
</dialog>
<dialog id="size-dialog" class="info-dialog size-dialog" aria-labelledby="size-title">
  <div class="dialog-head info-dialog-head">
    <div>
      <p class="eyebrow dialog-eyebrow">PANDUAN UKURAN</p>
      <h2 id="size-title">Memilih ukuran sepatu</h2>
    </div>
    <form method="dialog"><button class="icon-button" aria-label="Tutup panduan ukuran">×</button></form>
  </div>
  <div class="size-measure-diagram size-dialog-diagram" aria-hidden="true">
    <svg viewBox="0 0 320 112" width="320" height="112" fill="none" xmlns="http://www.w3.org/2000/svg">
      <rect x="20" y="10" width="6" height="70" rx="3" fill="#171717"/>
      <rect x="26" y="72" width="272" height="7" rx="3.5" fill="#e6e6de"/>
      <path d="M42 72c-3-14 0-30 8-42 5-8 12-10 21-6 8 4 13 12 17 22 4 10 12 18 26 18h100c20 0 36-6 42-14 5-8-1-14-12-16-14-2-28 2-42 4" stroke="#171717" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
      <path d="M42 72h218c14 0 22-7 22-16 0-11-12-18-26-20" stroke="#171717" stroke-width="2.2" stroke-linecap="round" fill="#ffea0026"/>
      <rect x="26" y="88" width="256" height="6" rx="3" fill="#ffea00"/>
      <path d="M26 91h256" stroke="#171717" stroke-width="1.3"/>
      <circle cx="26" cy="91" r="2.8" fill="#171717"/>
      <circle cx="282" cy="91" r="2.8" fill="#171717"/>
      <text x="34" y="22" font-family="Poppins, Arial, sans-serif" font-size="10" font-weight="600" fill="#55554d">Tumit</text>
      <text x="234" y="26" font-family="Poppins, Arial, sans-serif" font-size="10" font-weight="600" fill="#55554d">Ujung jari</text>
    </svg>
  </div>
  <ol class="size-instructions size-steps-list"><li>Letakkan kaki di atas kertas dengan tumit menyentuh dinding.</li><li>Tandai ujung jari terpanjang, lalu ukur jaraknya dari tumit.</li><li>Bandingkan dengan tabel ukuran resmi merek dan model yang ingin dibeli.</li></ol>
  <p class="info-dialog-note muted">Ukuran pada pratinjau adalah contoh. Konfirmasikan ukuran dan ketersediaan kepada toko sebelum membeli.</p>
  <div class="info-dialog-actions">
    <a class="button dark" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Tanya ukuran ke toko</a>
    <a class="text-link" href="/panduan-ukuran">Lihat panduan ukuran lengkap</a>
  </div>
</dialog>
<dialog id="photo-dialog" aria-labelledby="photo-title"><div class="dialog-head"><h2 id="photo-title">Foto produk</h2><form method="dialog"><button class="icon-button" aria-label="Tutup foto">&times;</button></form></div><div id="photo-preview"></div></dialog>
<dialog id="branch-dialog" class="branch-dialog" aria-labelledby="branch-dialog-title" aria-describedby="branch-dialog-desc">
  <div class="dialog-head branch-dialog-head">
    <div>
      <p class="eyebrow branch-dialog-eyebrow">DEKAT DENGAN LANGKAHMU</p>
      <h2 id="branch-dialog-title">Pilih Cabang Planet Shoes</h2>
    </div>
    <button type="button" class="icon-button" data-branch-dismiss aria-label="Tutup pilihan cabang">&times;</button>
  </div>
  <p id="branch-dialog-desc" class="muted branch-dialog-desc">Pilih cabang Planet Shoes yang ingin Anda kunjungi untuk mendapatkan pengalaman yang sesuai.</p>
  <div class="branch-picker-grid" role="group" aria-label="Daftar cabang Planet Shoes">
    <button type="button" class="branch-option" data-branch-select="purwokerto" aria-pressed="false">
      <span class="branch-option-meta"><span class="branch-option-tag">01 / BANYUMAS</span><span class="branch-option-badge" hidden>Dipilih</span></span>
      <strong class="branch-option-name">Planet Shoes Purwokerto</strong>
      <span class="branch-option-area">Purwokerto &middot; Jawa Tengah</span>
      <span class="branch-option-cta">Pilih cabang ini <span aria-hidden="true">&#8594;</span></span>
    </button>
    <button type="button" class="branch-option branch-option-dark" data-branch-select="purbalingga" aria-pressed="false">
      <span class="branch-option-meta"><span class="branch-option-tag">02 / PURBALINGGA</span><span class="branch-option-badge" hidden>Dipilih</span></span>
      <strong class="branch-option-name">Planet Shoes Purbalingga</strong>
      <span class="branch-option-area">Purbalingga &middot; Jawa Tengah</span>
      <span class="branch-option-cta">Pilih cabang ini <span aria-hidden="true">&#8594;</span></span>
    </button>
  </div>
  <div class="branch-dialog-footer">
    <button type="button" class="text-button" data-branch-dismiss>Lanjutkan tanpa memilih cabang</button>
    <a class="text-link" href="/cabang" data-branch-info-link>Lihat detail cabang</a>
  </div>
</dialog>
<p class="toast" id="toast" role="status" hidden></p>
