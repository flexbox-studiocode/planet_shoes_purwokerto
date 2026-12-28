<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="contact" class="customer-section-one">@include('partials.header')
<main id="main" class="wrap inner-page section-one-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><span>Bantuan</span><span>/</span><span aria-current="page">Kontak</span></nav>
  <div class="page-heading"><div><h1>Hubungi Planet Shoes</h1><p class="muted">Untuk pertanyaan produk, ukuran, dan bantuan pesanan.</p></div></div>
  <section class="section-one-contact-grid" aria-label="Kontak resmi">
    <article class="section-one-panel contact-channel-card">
      <div class="contact-channel-head">
        <span class="contact-channel-icon contact-channel-icon-wa" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5Z"/></svg>
        </span>
        <span class="contact-channel-tag">Respon cepat</span>
      </div>
      <h2>WhatsApp toko</h2>
      <p class="muted">0898 1103 354</p>
      @include('partials.storehours')
      <a class="button" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Chat melalui WhatsApp</a>
      <p class="muted">Sertakan nomor pesanan jika kendalamu terkait transaksi.</p>
    </article>
    <article class="section-one-panel contact-channel-card">
      <div class="contact-channel-head">
        <span class="contact-channel-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".8" fill="currentColor"/></svg>
        </span>
        <span class="contact-channel-tag">Update koleksi</span>
      </div>
      <h2>Instagram</h2>
      <p class="muted"><span data-branch-ig-handle>@planetshoespwt.id</span><br><span data-branch-name>Planet Shoes Purwokerto</span></p>
      <a class="button section-one-outline" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer" data-branch-ig-link>Buka Instagram</a>
    </article>
  </section>
  <section class="section-one-banner">
    <div><h2>Pesanan, retur, atau refund?</h2><p>Planet Shoes tidak memakai menu refund terpisah. Ajukan lewat halaman pengaduan agar admin dapat memproses secara manual dan membalas via WhatsApp.</p></div>
    <a class="button dark" href="/pengaduan?topik=refund">Buat pengaduan</a>
  </section>
  <a class="section-one-location" href="/cabang"><span class="section-one-location-label"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0Z"/><circle cx="12" cy="10" r="3"/></svg><span>Lihat informasi dan lokasi kedua cabang Planet Shoes.</span></span><span aria-hidden="true">&#8594;</span></a>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
