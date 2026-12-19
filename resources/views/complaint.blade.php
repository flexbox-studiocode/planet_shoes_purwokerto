<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="complaint" class="customer-section-one">@include('partials.header')
<main id="main" class="wrap inner-page section-one-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><a href="/kontak">Bantuan</a><span>/</span><span aria-current="page">Pengaduan</span></nav>
  <div class="page-heading"><div><h1>Bantuan &amp; pengaduan</h1><p class="muted">Ceritakan kendalamu agar tim toko dapat memeriksanya.</p></div></div>
  <div class="section-one-support-grid">
    <form id="complaint-draft" class="checkout-form section-one-fields" method="post">
      <label>Nama lengkap<input name="name" autocomplete="name" maxlength="100" required></label>
      <label>Email<input type="email" name="email" autocomplete="email" maxlength="254" required></label>
      <div class="checkout-grid">
        <label>Topik pengaduan<select name="topic" required><option>Pesanan &amp; pengiriman</option><option>Produk &amp; ukuran</option><option>Pembayaran</option><option>Lainnya</option></select></label>
        <label>Nomor pesanan (opsional)<input name="order" maxlength="64"></label>
      </div>
      <label>Rincian kendala<textarea name="message" placeholder="Jelaskan kendala yang kamu alami…" maxlength="1500" required></textarea><span class="checkout-field-note">Sertakan produk dan kejadian yang perlu kami periksa.</span></label>
      <div>
        <p class="section-one-field-title">Lampiran (opsional)</p>
        <div class="section-one-attachment"><img data-asset="6c154ebefed63895.svg" alt=""><p>Tambahkan foto atau bukti pendukung melalui chat WhatsApp.</p><small>Pengiriman lampiran melalui website belum tersedia.</small></div>
      </div>
      <label class="checkout-confirm-check"><input type="checkbox" required> Saya memastikan informasi pengaduan sudah benar.</label>
      <button class="button checkout-primary-btn" type="submit">Siapkan pesan WhatsApp</button>
      <p class="muted checkout-field-note">Pesan disiapkan di perangkatmu. Pengaduan dikirim melalui WhatsApp setelah kamu membuka dan mengirimkannya sendiri.</p>
      <div class="section-one-panel" id="complaint-result" hidden>
        <h2>Pesan siap dikirim</h2><p class="muted">Periksa kembali rincian sebelum menghubungi toko.</p>
        <a class="button" id="complaint-whatsapp" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Buka WhatsApp</a>
      </div>
    </form>
    <aside class="section-one-support-aside">
      <h2>Sebelum mengirim</h2><p>Untuk kendala pesanan, siapkan nomor pesanan dan informasi kontak yang dipakai saat checkout.</p>
      <a class="text-link" href="/akun#pesanan">Lihat pesanan saya</a>
      <button class="text-button" type="button" data-size-guide>Lihat panduan ukuran</button>
      <a class="text-link" href="/akun#pengaduan">Cek pengaduan saya</a>
      <hr><h2>Hubungi toko</h2><p>WhatsApp 0898 1103 354</p>
      <a class="text-link" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Buka WhatsApp</a>
      <a class="text-link" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer">@planetshoespwt.id</a>
    </aside>
  </div>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
