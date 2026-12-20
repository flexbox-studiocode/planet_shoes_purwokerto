<section class="account-panel" data-account-panel="pengaduan" aria-labelledby="heading-pengaduan" @if ($initialSection !== 'pengaduan') hidden @endif>
  <header class="account-panel-header">
    <h1 id="heading-pengaduan">Pengaduan saya</h1>
    <p>Siapkan rincian pengaduan di perangkat ini untuk dikirim melalui WhatsApp resmi toko.</p>
  </header>

  <div class="account-complaint-list" data-complaint-list></div>

  <form class="account-card" data-complaint-form data-backend-contract="customer-complaints" novalidate>
    <div class="account-card-header">
      <h2>Buat pengaduan baru</h2>
      <p>Jelaskan kendalamu agar admin dapat membantu dengan tepat.</p>
    </div>

    <div class="account-card-fields account-card-fields-compact">
      <div class="account-input-row">
        <div class="account-input-group">
          <label for="complaint-order">Nomor pesanan (opsional)</label>
          <select id="complaint-order" name="order_number">
            <option value="">Pilih pesanan terkait</option>
            @foreach ($orders as $order)
              <option value="{{ $order->order_number }}">{{ $order->order_number }} · {{ $order->order_status?->label() }}</option>
            @endforeach
          </select>
        </div>

        <div class="account-input-group">
          <label for="complaint-topic">Topik pengaduan</label>
          <select id="complaint-topic" name="topic" required>
            <option value="">Pilih topik</option>
            <option value="Pesanan &amp; pengiriman">Pesanan &amp; pengiriman</option>
            <option value="Pembayaran &amp; verifikasi">Pembayaran &amp; verifikasi</option>
            <option value="Produk &amp; ukuran">Produk &amp; ukuran</option>
            <option value="Benefit member">Benefit member</option>
            <option value="Lainnya">Lainnya</option>
          </select>
        </div>
      </div>

      <div class="account-input-group">
        <label for="complaint-subject">Subjek</label>
        <input id="complaint-subject" name="subject" type="text" placeholder="Tulis ringkasan kendala" required>
      </div>

      <div class="account-input-group">
        <label for="complaint-message">Ceritakan kendalamu</label>
        <textarea id="complaint-message" name="message" rows="4" placeholder="Jelaskan kronologi, produk, dan bantuan yang kamu butuhkan." required></textarea>
      </div>

      <div class="account-attachment-row">
        <div>
          <p class="account-attachment-label">Lampiran (opsional)</p>
          <p class="account-attachment-hint">JPG atau PNG · Maks. 5 MB per gambar</p>
          <p class="account-attachment-file" data-attachment-name hidden></p>
        </div>
        <div class="account-attachment-actions">
          <input id="complaint-attachment" name="attachment" type="file" accept="image/jpeg,image/png" class="sr-only" data-attachment-input>
          <button type="button" class="account-btn account-btn-outline account-btn-sm" data-attachment-trigger>Tambah gambar</button>
          <button type="button" class="account-btn account-btn-outline account-btn-sm" data-attachment-clear hidden>Hapus</button>
        </div>
      </div>
    </div>

    <div class="account-action-bar">
      <p>Pengaduan disimpan sebagai draf lokal. Kamu dapat membukanya dan mengirimkan rincian melalui WhatsApp.</p>
      <div class="account-action-buttons">
        <button type="submit" class="account-btn account-btn-primary account-btn-sm">Simpan draf pengaduan</button>
      </div>
    </div>
  </form>

  <p class="account-footnote">Tiket resmi dan balasan admin melalui website belum tersedia. Lampiran perlu dikirim langsung melalui WhatsApp.</p>

  <dialog class="account-ticket-dialog" data-ticket-dialog aria-labelledby="ticket-dialog-title">
    <div class="account-ticket-dialog-body">
      <div class="account-ticket-dialog-head">
        <div>
          <p class="account-gift-eyebrow" data-ticket-dialog-id>Draf lokal</p>
          <h2 id="ticket-dialog-title" data-ticket-dialog-subject>Detail pengaduan</h2>
        </div>
        <span class="account-soft-badge" data-ticket-dialog-status>Draf lokal</span>
      </div>
      <p class="account-ticket-dialog-topic" data-ticket-dialog-topic></p>
      <p class="account-ticket-dialog-message" data-ticket-dialog-message></p>
      <p class="account-ticket-dialog-meta" data-ticket-dialog-meta></p>
      <div class="account-ticket-update-box">
        <strong data-ticket-dialog-note-title>Tersimpan di perangkat</strong>
        <p data-ticket-dialog-note-body>Pengaduan belum diterima oleh admin melalui website.</p>
      </div>
      <div class="account-ticket-dialog-actions">
        <a href="https://wa.me/628981103354" data-ticket-whatsapp target="_blank" rel="noopener noreferrer" class="account-btn account-btn-outline account-btn-sm">Hubungi via WhatsApp</a>
        <button type="button" class="account-btn account-btn-primary account-btn-sm" data-ticket-dialog-close>Tutup</button>
      </div>
    </div>
  </dialog>
</section>
