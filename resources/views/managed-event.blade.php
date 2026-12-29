<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="event" class="customer-section-one customer-section-two" @if($event->title_en) data-english-page-title="{{ $event->title_en }} — Planet Shoes Purwokerto" @endif @if($event->description_en) data-english-page-description="{{ strip_tags($event->description_en) }}" @endif>@include('partials.header')
<main id="main" class="wrap inner-page section-two-page editorial-page event-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><a href="/kegiatan">Event</a><span>/</span><span aria-current="page" data-english-text="{{ $event->title_en ?: $event->title_id }}">{{ $event->title_id }}</span></nav>
  <div class="event-detail-layout">
    @if($event->banner_path)
      <figure class="section-two-event-image"><img class="is-loaded" src="{{ \Illuminate\Support\Facades\Storage::url($event->banner_path) }}" alt="{{ $event->title_id }}" data-english-alt="{{ $event->title_en ?: $event->title_id }}" width="1200" height="675" fetchpriority="high" decoding="async"></figure>
    @else
      <div class="event-visual event-visual-fallback">
        <div class="event-texture" aria-hidden="true"><img class="is-loaded" src="/assets/b7915770d5f246e6.webp" data-asset="b7915770d5f246e6.png" alt="" width="640" height="854" loading="lazy" decoding="async"></div>
        <p class="event-kicker">PLANET SHOES / COMMUNITY</p>
        <h2 class="event-poster-title" data-english-text="{{ $event->title_en ?: $event->title_id }}">{{ $event->title_id }}</h2>
        <div class="event-poster-footer"><span>PLANET SHOES COMMUNITY</span><span>EVENT RESMI</span></div>
      </div>
    @endif
    <section class="event-detail-copy" aria-labelledby="event-title">
      <span class="event-status">{{ $event->starts_at ? 'Jadwal event' : 'Segera hadir' }}</span>
      <h1 id="event-title" data-english-text="{{ $event->title_en ?: $event->title_id }}">{{ $event->title_id }}</h1><p class="section-two-event-description" data-english-text="{{ $event->description_en ?: $event->description_id }}">{{ $event->description_id ?: $event->description_en }}</p>
      <dl class="event-facts"><div><dt>Tanggal</dt><dd>{{ $event->starts_at?->format('d M Y · H:i') ?? 'Akan diumumkan' }}</dd></div>@if($event->ends_at)<div><dt>Selesai</dt><dd>{{ $event->ends_at->format('d M Y · H:i') }}</dd></div>@endif<div><dt>Lokasi</dt><dd>{{ $event->location ?: 'Akan diumumkan' }}</dd></div><div><dt>Pendaftaran</dt><dd>Konfirmasi melalui kontak resmi toko</dd></div></dl>
      <a class="button event-register" href="/kontak">Tanya informasi event</a>
      <p>Informasi pendaftaran dapat dikonfirmasi melalui kontak resmi toko.</p>
    </section>
  </div>
  @if($event->images->isNotEmpty())
    <section class="event-documentation" aria-labelledby="event-documentation-title"><h2 id="event-documentation-title">Dokumentasi event</h2><div class="event-documentation-grid">@foreach($event->images as $image)<a href="{{ \Illuminate\Support\Facades\Storage::url($image->path) }}" target="_blank" rel="noopener noreferrer"><img class="is-loaded" src="{{ \Illuminate\Support\Facades\Storage::url($image->path) }}" alt="{{ $image->alt ?: $event->title_id }}" width="640" height="480" loading="lazy" decoding="async"></a>@endforeach</div></section>
  @endif
  <div class="event-help"><section><h2>Informasi kegiatan</h2><p>Pantau halaman event untuk jadwal dan informasi resmi terbaru.</p></section><section><h2>Pertanyaan tentang event?</h2><p>Hubungi Planet Shoes untuk informasi kegiatan.</p><a class="text-link" href="/kontak">Hubungi layanan pelanggan</a></section></div>
  <a class="text-link event-back" href="/kegiatan">Kembali ke daftar event</a>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
