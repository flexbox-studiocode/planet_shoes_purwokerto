<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="events" class="customer-section-one customer-section-two">@include('partials.header')
<script>window.__PLANET_SHOES_EVENTS__ = @json($events);window.__PLANET_SHOES_EVENTS_MANAGED__ = @json($hasManagedEvents);</script>
<main id="main" class="wrap inner-page section-two-page editorial-page events-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><span aria-current="page">Event</span></nav>
  <div class="editorial-heading"><h1>Event Planet Shoes</h1><p>Kegiatan toko dan komunitas. Jadwal akan diumumkan setelah terkonfirmasi.</p></div>
  <div class="event-cards" id="events-cards">
    <article class="event-card">
      <a class="event-poster-link" href="/kegiatan/sunday-5k-run" aria-label="Lihat detail Sunday 5K Run">@include('partials.eventposter')</a>
      <div class="event-card-body"><span class="event-status">Segera hadir</span><h2>Sunday 5K Run</h2><p>Lari santai 5 km bersama komunitas Planet Shoes.<br>Jadwal dan lokasi: akan diumumkan.</p><a class="button outline-button" href="/kegiatan/sunday-5k-run">Lihat detail event</a></div>
    </article>
    <article class="event-card">
      <div class="event-visual event-visual-fitting">
        <div class="event-texture" aria-hidden="true"><img class="is-loaded" src="/assets/b7915770d5f246e6.webp" data-asset="b7915770d5f246e6.png" alt="" width="640" height="854" loading="lazy" decoding="async"></div>
        <p class="event-kicker">PLANET SHOES / FITTING SESSION</p>
        <p class="event-poster-title">COBA<br>UKURAN.</p>
        <span class="event-distance" aria-hidden="true">EU</span>
        <div class="event-poster-footer"><span>CEK UKURAN</span><span>KONSULTASI FIT</span></div>
      </div>
      <div class="event-card-body"><span class="event-status">Segera hadir</span><h2>Sesi fitting sepatu</h2><p>Kenali ukuran dan pilih sepatu yang sesuai.<br>Jadwal dan lokasi: akan diumumkan.</p><a class="button outline-button" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Tanya informasi event</a></div>
    </article>
  </div>
  <p class="editorial-note" id="events-note">Kedua event di atas adalah usulan konten desain. Pendaftaran dibuka setelah jadwal dan lokasi resmi tersedia.</p>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
