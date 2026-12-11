<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body id="beranda" class="antialiased" data-page="home">
@include('partials.notice')
@include('partials.header')
<main id="main">
    <section class="hero" aria-labelledby="hero-title">
      <div class="wrap hero-copy"><p>BANYUMAS · PURWOKERTO</p><h1 id="hero-title">DUA CABANG.<br>SATU TUJUAN.</h1><p>Temukan sepatu untuk aktivitasmu.</p><a class="button dark" href="/cabang">Lihat cabang</a></div>
      <img data-asset="6f5515a5e2a7de21.png" data-asset-mobile="3a00c57e38c5087c.png" alt="" fetchpriority="high">
      <a class="hero-mobile-cta button" href="/cabang">Lihat Cabang ›</a>
      <a class="hero-link" href="/cabang" aria-label="Lihat cabang Planet Shoes"></a>
    </section>
    <section id="brand" class="wrap brands" aria-labelledby="brand-title">
      <div class="section-title"><h2 id="brand-title">BELANJA BERDASARKAN BRAND</h2><p>Pilihan dari 49 brand dalam daftar koleksi</p></div>
      <div class="brand-list" id="brand-list" aria-label="Pilih brand"></div>
    </section>
    <section id="produk" class="wrap products" aria-labelledby="product-title">
      <div class="section-title"><p class="eyebrow">PILIHAN PLANET SHOES</p><h2 id="product-title">Temukan langkahmu.</h2></div>
      <div class="catalog-toolbar">
        <div class="filters" id="filters" aria-label="Filter kategori"></div>
        <label class="sort"><span class="sr-only">Urutkan produk</span><select id="sort"><option value="featured">Pilihan kami</option><option value="low">Harga terendah</option><option value="high">Harga tertinggi</option></select></label>
      </div>
      <div id="active-filter" class="active-filter" hidden><span id="filter-text"></span><button id="clear-filter" type="button">Hapus filter</button></div>
      <div id="product-grid" class="product-grid"></div>
      <div id="product-empty" class="empty" hidden><span class="catalog-placeholder-icon" aria-hidden="true">&#9633;</span><h2>Katalog sedang disiapkan</h2><p>Foto, harga, varian, dan ketersediaan produk akan tampil setelah katalog terhubung ke database.</p><button type="button" class="button" id="reset-products">Lihat semua produk</button></div>
    </section>
    <section id="kategori" class="wrap categories" aria-labelledby="category-title">
      <div class="section-title"><h2 id="category-title">BELANJA BERDASARKAN KATEGORI</h2><p>23 kategori untuk olahraga dan aktivitas sehari-hari</p></div>
      <div class="category-grid" id="category-grid"></div>
    </section>
    <section id="kegiatan" class="wrap community" aria-labelledby="community-title">
      <div class="community-copy"><p class="eyebrow">PLANET SHOES COMMUNITY</p><h2 id="community-title">GOOD SHOES.<br>GREAT COMPANY.</h2><p>Ketemu teman baru. Temukan ritme baru.<br>Kenali event dan aktivitas Planet Shoes.</p><a class="button" href="#run-club">Lihat Event</a></div>
      <article class="run-club" id="run-club" tabindex="-1"><img data-asset="81b47f3775978d62.png" alt="" loading="lazy"><div class="poster"><div class="poster-heading"><p>COMMUNITY SESSION / CONCEPT EVENT</p><span class="logo" aria-hidden="true"><span>planet<span>shoes</span></span><img data-asset="551d40425f15fd56.png" alt="" loading="lazy"></span></div><h3>THE BLACK<br>RUN CLUB</h3><div class="event-meta"><span>5K SOCIAL RUN</span><span>Segera hadir</span></div></div></article>
    </section>
    <section class="wrap assistant-slot" aria-label="Cari produk"><div class="assistant-panel"><div><h2><span aria-hidden="true">&#10022;</span> Cari Produk</h2><p>Temukan koleksi untuk langkahmu.</p></div><form id="quick-search"><label class="sr-only" for="quick-query">Cari berdasarkan nama, brand, atau kategori</label><input id="quick-query" type="search" required placeholder="Cari produk, brand, atau kategori"><button type="submit" aria-label="Cari di katalog"><img data-asset="484f1131466584c9.svg" alt=""></button></form></div></section>
    <section class="wrap about" id="tentang"><div><p class="eyebrow">PROFIL TOKO</p><h2>Kenali<br> Planet Shoes.</h2></div><div><p>Planet Shoes menyediakan pilihan sepatu, apparel, dan perlengkapan olahraga dari beragam brand. Temukan kategori untuk kebutuhan olahraga dan aktivitas sehari-hari.</p><a href="/cabang">Kenali Planet Shoes</a></div></section>
    <section class="contact" id="bantuan"><div class="contact-art" aria-hidden="true"><span>Planet</span><span>Shoes</span><img data-asset="c27184c006b84eb2.svg" alt="" loading="lazy"><img data-asset="6d1d6b5570774684.svg" alt="" loading="lazy"></div><div class="wrap contact-inner"><div><h2>Ada yang bisa kami bantu?</h2><p>Pertanyaan, masukan, atau pengaduan. Kami siap mendengarkan.</p></div><a class="button dark" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Hubungi Kami</a></div></section>
  <section class="social-wall" aria-label="Instagram Planet Shoes"><div class="social-grid" aria-hidden="true"><img data-asset="8b4943657a13b345.png" alt="" loading="lazy"><img data-asset="5b7591f2cfce6da7.png" alt="" loading="lazy"><img data-asset="0574f81f81918848.png" alt="" loading="lazy"><img data-asset="c46c2156509a57ab.png" alt="" loading="lazy"><img data-asset="bb51f8acd23544dd.png" alt="" loading="lazy"><img data-asset="1ea358b0969d194d.png" alt="" loading="lazy"><img data-asset="0402c2d9286e40b7.png" alt="" loading="lazy"><img data-asset="5f3ff42004760e6e.png" alt="" loading="lazy"><img data-asset="d350b052f76ff6de.png" alt="" loading="lazy"><img data-asset="561af4b1cfe623e2.png" alt="" loading="lazy"><img data-asset="44a7748818e67259.png" alt="" loading="lazy"><img data-asset="0b6c838f56588f76.png" alt="" loading="lazy"></div><a class="social-link" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer"><img data-asset="f5f4c6758942459d.png" alt="" loading="lazy"><span>@planetshoespwt.id</span><span class="sr-only"> — buka Instagram di tab baru</span></a></section>
</main>
  @include('partials.footer')
  @include('partials.dialogs')
</body>
</html>
