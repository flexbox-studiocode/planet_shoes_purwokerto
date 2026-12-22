<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="policy">@include('partials.header')
<main id="main" class="wrap inner-page policy-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><span aria-current="page">Kebijakan Cookie</span></nav>
  <div class="policy-layout">
    <nav class="policy-navigation" aria-label="Kebijakan Planet Shoes">
      <h2>Kebijakan Planet Shoes</h2>
      <a href="/kebijakan-privasi">Kebijakan Privasi</a>
      <a href="/syarat-dan-ketentuan">Syarat dan Ketentuan</a>
      <a href="/kebijakan-retur">Kebijakan Retur dan Refund</a>
      <a href="/kebijakan-pengiriman">Kebijakan Pengiriman</a>
      <a href="/kebijakan-cookie" aria-current="page">Kebijakan Cookie</a>
      <a href="/kebijakan-garansi">Kebijakan Garansi</a>
    </nav>
    <article class="policy-content">
      <header><h1>Kebijakan Cookie</h1><p class="muted">Penggunaan cookie, penyimpanan browser, dan pilihan analytics.</p><p class="policy-version">Versi 1.0</p></header>
      <div lang="id" translate="no">
        <section>
          <h2>Cookie dan penyimpanan perangkat</h2>
          <p>Planet Shoes menggunakan cookie dan penyimpanan browser agar layanan belanja bekerja. Cookie adalah data kecil yang disimpan oleh browser. Local storage dan session storage juga digunakan untuk fungsi website.</p>
        </section>
        <section>
          <h2>Penyimpanan yang digunakan</h2>
          <dl class="policy-storage">
            <div><dt>Cookie sesi Laravel dan token CSRF</dt><dd>Menjaga sesi akun, keranjang, keamanan permintaan dan checkout. Masa berlaku mengikuti konfigurasi sesi.</dd></div>
            <div><dt>Preferensi bahasa dan cabang</dt><dd>Menyimpan pilihan tampilan dan cabang pada perangkat sampai dihapus atau diubah.</dd></div>
            <div><dt>Session storage dan preferensi akun</dt><dd>Membantu menampilkan keranjang, pilihan tampilan dan preferensi lokal. Session storage umumnya berakhir ketika sesi tab selesai.</dd></div>
            <div><dt>planet-shoes:cookie-consent</dt><dd>Mengingat pilihan analytics selama 180 hari pada perangkat ini.</dd></div>
            <div><dt>Google Analytics (opsional)</dt><dd>Jika dikonfigurasi dan diizinkan, cookie seperti _ga dan _ga_* dapat digunakan untuk analisis kunjungan. Planet Shoes menggunakan masa cookie analytics 90 hari.</dd></div>
          </dl>
        </section>
        <section>
          <h2>Pilihanmu</h2>
          <p>Cookie yang diperlukan untuk fungsi dan keamanan tetap digunakan. Kamu dapat menerima atau menolak analytics opsional dan mengubah pilihan kapan saja. Jika ditolak, pembelian dan akun tetap dapat digunakan. Pengaturan ini berlaku pada browser dan perangkat ini.</p>
        </section>
        <section>
          <h2>Kelola preferensi</h2>
          <p><button type="button" class="button" data-cookie-settings>Kelola preferensi cookie</button></p>
          <p>Penghapusan cookie melalui browser dapat mengakhiri sesi atau menghapus preferensi tersimpan. Lihat juga <a href="/kebijakan-privasi">Kebijakan Privasi</a>.</p>
        </section>
        <div class="policy-contact"><h2>Butuh bantuan?</h2><p>Jika memiliki pertanyaan, hubungi tim Planet Shoes melalui <a href="/kontak">kontak toko</a>.</p></div>
      </div>
    </article>
  </div>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body></html>
