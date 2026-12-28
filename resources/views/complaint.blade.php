<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="complaint" class="customer-section-one customer-section-two">@include('partials.header')
<main id="main" class="wrap inner-page section-one-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><a href="/kontak">Bantuan</a><span>/</span><span aria-current="page">Pengaduan</span></nav>
  <div class="page-heading" id="complaint-heading"><div><h1>Bantuan &amp; pengaduan</h1><p class="muted">Ceritakan kendalamu—termasuk pengajuan retur atau pengembalian dana (refund)—agar tim admin dapat memeriksanya dan membalas melalui WhatsApp.</p></div></div>
  <div class="section-one-support-grid" id="complaint-form-region">
    <form id="complaint-draft" class="checkout-form section-one-fields" method="post">
      <label>Nama lengkap<input name="name" autocomplete="name" maxlength="100" required></label>
      <label>Email<input type="email" name="email" autocomplete="email" maxlength="254" required></label>
      <div class="checkout-grid">
        <label>Topik pengaduan<select name="topic" required><option>Pesanan &amp; pengiriman</option><option value="Pengembalian dana (Refund) &amp; retur">Pengembalian dana (Refund) &amp; retur</option><option>Produk &amp; ukuran</option><option>Pembayaran</option><option>Lainnya</option></select></label>
        <label>Nomor pesanan (opsional)<input name="order" maxlength="64"></label>
      </div>
      <label>Rincian kendala<textarea name="message" placeholder="Jelaskan kendala yang kamu alami…" maxlength="1500" required></textarea><span class="checkout-field-note">Sertakan produk dan kejadian yang perlu kami periksa.</span></label>
      <div>
        <p class="section-one-field-title">Lampiran (opsional)</p>
        <div class="section-one-attachment"><img class="phase-four-desktop-icon" data-asset="6c154ebefed63895.svg" alt=""><img class="phase-four-mobile-icon is-loaded" src="/assets/2006b1eed1a80982.svg" alt="" width="22" height="22"><p>Tambahkan foto atau bukti pendukung melalui chat WhatsApp.</p><small>Pengiriman lampiran melalui website belum tersedia.</small></div>
      </div>
      <label class="checkout-confirm-check"><input type="checkbox" required> Saya memastikan informasi pengaduan sudah benar.</label>
      <button class="button checkout-primary-btn" type="submit">Siapkan pesan WhatsApp</button>
      <p class="muted checkout-field-note">Pesan disiapkan di perangkatmu. Pengaduan dikirim melalui WhatsApp setelah kamu membuka dan mengirimkannya sendiri.</p>
    </form>
    <aside class="section-one-support-aside">
      <h2>Sebelum mengirim</h2><p>Untuk kendala pesanan, siapkan nomor pesanan dan informasi kontak yang dipakai saat checkout.</p>
      <a class="text-link" href="/akun#pesanan">Lihat pesanan saya</a>
      <button class="text-button" type="button" data-size-guide>Lihat panduan ukuran</button>
      <a class="text-link" href="/akun#pengaduan">Cek pengaduan saya</a>
      <hr><h2>Hubungi toko</h2><p>WhatsApp 0898 1103 354</p>
      <a class="text-link" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Buka WhatsApp</a>
      <a class="text-link" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer" data-branch-ig-link data-branch-ig-handle>@planetshoespwt.id</a>
    </aside>
  </div>
  <section id="complaint-result" hidden aria-labelledby="complaint-result-title">
    <div class="page-heading"><div><h1 id="complaint-result-title" tabindex="-1">Pengaduan saya</h1><p class="muted" id="complaint-result-order"></p></div><span class="section-one-badge">Draf lokal</span></div>
    <div class="section-two-complaint-grid">
      <div class="section-two-complaint-main">
        <div class="checkout-info-banner"><strong>Pesan siap dikirim</strong><br>Pengaduan belum dikirim ke toko. Periksa kembali rincian sebelum membuka WhatsApp.</div>
        <article class="section-one-panel"><h2 id="complaint-result-topic"></h2><p id="complaint-result-message"></p><p class="muted" id="complaint-result-author"></p></article>
        <div class="section-two-complaint-timeline"><h3>Pesan disiapkan</h3><p>Rincian tersedia pada perangkat ini sampai halaman ditutup.</p></div>
        <button type="button" class="text-button" id="complaint-edit">Ubah pengaduan</button>
      </div>
      <aside class="section-one-panel"><h2>Rincian pengaduan</h2><dl class="section-two-complaint-facts"><div><dt>Status</dt><dd>Draf lokal</dd></div><div><dt>Topik</dt><dd id="complaint-result-summary"></dd></div></dl><p class="muted">Untuk melihat tiket resmi dan balasan admin, kunjungi halaman <a href="/akun#pengaduan" class="text-link">akun saya</a>.</p><a class="button" id="complaint-whatsapp" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Buka WhatsApp</a></aside>
    </div>
  </section>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
