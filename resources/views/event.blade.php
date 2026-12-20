<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="event" class="customer-section-one customer-section-two">@include('partials.header')
<main id="main" class="wrap inner-page section-two-page editorial-page event-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><a href="/kegiatan">Event</a><span>/</span><span aria-current="page">Sunday 5K Run</span></nav>
  <div class="event-detail-layout">
    @include('partials.eventposter')
    <section class="event-detail-copy" aria-labelledby="event-title"><span class="event-status">Segera hadir</span><h1 id="event-title">Sunday 5K Run</h1><p>Lari santai dengan jarak 5 km. Terbuka untuk pemula dan pelari yang ingin bergerak bersama komunitas.</p>
      <dl class="event-facts"><div><dt>Tanggal</dt><dd>Akan diumumkan</dd></div><div><dt>Lokasi</dt><dd>Akan diumumkan</dd></div><div><dt>Jarak</dt><dd>5 kilometer</dd></div><div><dt>Pendaftaran</dt><dd>Belum dibuka</dd></div></dl>
      <button class="button event-register" type="button" disabled>Pendaftaran belum dibuka</button><p>Pantau halaman event untuk informasi berikutnya.</p>
    </section>
  </div>
  <div class="event-help"><section><h2>Yang perlu dibawa</h2><p>Sepatu lari, air minum, dan perlengkapan pribadi. Sesuaikan pace dengan kemampuanmu.</p></section><section><h2>Pertanyaan tentang event?</h2><p>Gunakan halaman bantuan untuk menanyakan kegiatan Planet Shoes.</p><a class="text-link" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Hubungi layanan pelanggan</a></section></div>
  <a class="text-link event-back" href="/kegiatan">Kembali ke daftar event</a>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
