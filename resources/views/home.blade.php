<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body id="beranda" class="antialiased customer-section-one" data-page="home" data-customer-authenticated="{{ auth('customer')->check() ? 'true' : 'false' }}">
@include('partials.header')
<script>window.__PLANET_SHOES_CATALOG__ = @json($catalogProducts);window.__PLANET_SHOES_HOME_TOTAL__ = @json($homeCatalogTotal ?? 0);</script>
<script id="home-taxonomy-data" type="application/json">@json(['brandNames' => $homeBrands->pluck('name')->all(), 'categories' => $homeCategories->pluck('name', 'slug')->all()])</script>
<script id="home-banner-data" type="application/json">@json($banners)</script>
<script>
  document.body.classList.toggle('section-six-compact-home', matchMedia('(max-width: 760px)').matches && new URLSearchParams(location.search).get('tampilan') === 'ringkas');
</script>
<main id="main" tabindex="-1">
    <nav class="mobile-shopping-start wrap" aria-label="Mulai belanja">
      <div class="mobile-shopping-heading"><div><p>PILIH SESUAI AKTIVITASMU</p><h2>Mau cari apa?</h2></div><a href="/katalog">Semua produk <svg class="inline-arrow-icon" viewBox="0 0 16 16" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 11.5 11.5 4.5M6 4.5h5.5V10"/></svg></a></div>
      <div class="mobile-shopping-categories">
        <a href="/katalog?category=Sepatu%20Running"><span class="mobile-shopping-media"><img class="is-loaded" src="/assets/d29a61c785f8acb7.webp" data-asset="d29a61c785f8acb7.png" alt="" width="160" height="141" decoding="async"></span><span class="mobile-shopping-label">Running</span></a>
        <a href="/katalog?category=Sepatu%20Futsal"><span class="mobile-shopping-media"><img class="is-loaded" src="/assets/c5e751cc96e980dd.webp" data-asset="c5e751cc96e980dd.png" alt="" width="160" height="141" decoding="async"></span><span class="mobile-shopping-label">Futsal</span></a>
        <a href="/katalog?category=Sepatu%20Bola"><span class="mobile-shopping-media"><img class="is-loaded" src="/assets/533897aa1596aabd.webp" data-asset="533897aa1596aabd.png" alt="" width="160" height="141" decoding="async"></span><span class="mobile-shopping-label">Sepak bola</span></a>
        <a href="/katalog?category=Sepatu%20Lifestyle"><span class="mobile-shopping-media"><img class="is-loaded" src="/assets/75d8fe35848a11ce.webp" data-asset="75d8fe35848a11ce.png" alt="" width="160" height="141" decoding="async"></span><span class="mobile-shopping-label">Lifestyle</span></a>
      </div>
    </nav>
    <section class="hero-carousel home-banner-carousel" data-hero-carousel aria-label="Sorotan Planet Shoes" aria-roledescription="carousel">
      <div class="home-banner-stage">
        <div class="home-banner-viewport" data-hero-viewport>
          <div class="hero-slide home-banner-slide home-banner-store" data-hero-slide data-title="Planet Shoes Purwokerto &amp; Purbalingga" role="group" aria-roledescription="slide" aria-label="1 dari 7">
            <a class="home-banner-link" href="/cabang" data-hero-branch-link>
              <picture class="home-banner-art">
                <source media="(max-width: 760px)" srcset="/assets/28666f20069ebe6b.webp" width="760" height="281">
                <img src="/assets/0b7cccd73f176122.webp" alt="" width="1281" height="474" fetchpriority="high" decoding="async">
              </picture>
              <div class="home-banner-copy">
                <h1>Planet Shoes Purwokerto &amp; Purbalingga</h1>
                <span class="home-banner-cta">Lihat cabang <span aria-hidden="true">&rarr;</span></span>
              </div>
            </a>
          </div>
          <div class="hero-slide home-banner-slide home-banner-shipping" data-hero-slide data-title="Gratis ongkir ke seluruh Indonesia" role="group" aria-roledescription="slide" aria-label="2 dari 7" hidden inert>
            <a class="home-banner-link" href="/katalog">
              <picture class="home-banner-art">
                <source media="(max-width: 760px)" srcset="/assets/1f8c8c9003e7a2b6.webp" width="960" height="355">
                <img src="/assets/c6d4ff9857bb8769.webp" alt="" width="1281" height="474" loading="lazy" decoding="async">
              </picture>
              <div class="home-banner-copy">
                <h2>Gratis ongkir ke seluruh Indonesia</h2>
                <span class="home-banner-cta">Belanja sekarang <span aria-hidden="true">&rarr;</span></span>
              </div>
            </a>
          </div>
          <div class="hero-slide home-banner-slide" data-hero-slide data-title="Koleksi terbaru" role="group" aria-roledescription="slide" aria-label="3 dari 7" hidden inert>
            <a class="home-banner-link" href="/katalog?sort=newest">
              <picture class="home-banner-art">
                <source media="(max-width: 760px)" srcset="/assets/6e856619807845fe.webp" width="960" height="355">
                <img src="/assets/c32fab9aad0a79db.webp" alt="" width="1281" height="474" loading="lazy" decoding="async">
              </picture>
              <div class="home-banner-copy">
                <h2>Koleksi terbaru</h2>
                <span class="home-banner-cta">Lihat koleksi <span aria-hidden="true">&rarr;</span></span>
              </div>
            </a>
          </div>
          <div class="hero-slide home-banner-slide" data-hero-slide data-title="Mills Astro Spartan M2 Elite" role="group" aria-roledescription="slide" aria-label="4 dari 7" hidden inert>
            <a class="home-banner-link" href="/katalog?q=Astro%20Spartan%20M2%20Elite">
              <picture class="home-banner-art">
                <source media="(max-width: 760px)" srcset="/assets/eb941c00ed538a82.webp" width="960" height="355">
                <img src="/assets/69c541fb5f0d8170.webp" alt="" width="1281" height="474" loading="lazy" decoding="async">
              </picture>
              <div class="home-banner-copy">
                <h2>Mills Astro Spartan M2 Elite</h2>
                <span class="home-banner-cta">Cari produk <span aria-hidden="true">&rarr;</span></span>
              </div>
            </a>
          </div>
          <div class="hero-slide home-banner-slide" data-hero-slide data-title="Specs Accelerator Alpha Fury Pro" role="group" aria-roledescription="slide" aria-label="5 dari 7" hidden inert>
            <a class="home-banner-link" href="/katalog?q=Accelerator%20Alpha%20Fury%20Pro">
              <picture class="home-banner-art">
                <source media="(max-width: 760px)" srcset="/assets/a35cad934814f725.webp" width="960" height="355">
                <img src="/assets/204e6624a1e6146a.webp" alt="" width="1281" height="474" loading="lazy" decoding="async">
              </picture>
              <div class="home-banner-copy">
                <h2>Specs Accelerator Alpha Fury Pro</h2>
                <span class="home-banner-cta">Cari produk <span aria-hidden="true">&rarr;</span></span>
              </div>
            </a>
          </div>
          <div class="hero-slide home-banner-slide" data-hero-slide data-title="Ortuseight Hypersonic Pikachu" role="group" aria-roledescription="slide" aria-label="6 dari 7" hidden inert>
            <a class="home-banner-link" href="/katalog?q=Hypersonic%20Pikachu">
              <picture class="home-banner-art">
                <source media="(max-width: 760px)" srcset="/assets/b9765163333a5693.webp" width="960" height="355">
                <img src="/assets/55477a426361450d.webp" alt="" width="1281" height="474" loading="lazy" decoding="async">
              </picture>
              <div class="home-banner-copy">
                <h2>Ortuseight Hypersonic Pikachu</h2>
                <span class="home-banner-cta">Cari produk <span aria-hidden="true">&rarr;</span></span>
              </div>
            </a>
          </div>
          <div class="hero-slide home-banner-slide" data-hero-slide data-title="Nike Vapor 17 Academy" role="group" aria-roledescription="slide" aria-label="7 dari 7" hidden inert>
            <a class="home-banner-link" href="/katalog?q=Vapor%2017%20Academy">
              <picture class="home-banner-art">
                <source media="(max-width: 760px)" srcset="/assets/0a4dcfdfe98bb34d.webp" width="960" height="355">
                <img src="/assets/236797bd1d710234.webp" alt="" width="1281" height="474" loading="lazy" decoding="async">
              </picture>
              <div class="home-banner-copy">
                <h2>Nike Vapor 17 Academy</h2>
                <span class="home-banner-cta">Cari produk <span aria-hidden="true">&rarr;</span></span>
              </div>
            </a>
          </div>
        </div>
        <button class="hero-arrow hero-prev" type="button" data-hero-prev aria-label="Banner sebelumnya">
          <img class="hero-arrow-disc" src="/assets/a23206a75f43421d.svg" alt="" width="55" height="55" decoding="async">
          <img class="hero-arrow-icon" src="/assets/484f1131466584c9.svg" alt="" width="24" height="24" decoding="async">
        </button>
        <button class="hero-arrow hero-next" type="button" data-hero-next aria-label="Banner berikutnya">
          <img class="hero-arrow-disc" src="/assets/4e365035d4d7ba50.svg" alt="" width="55" height="55" decoding="async">
          <img class="hero-arrow-icon" src="/assets/6e9b461beb92d822.svg" alt="" width="24" height="24" decoding="async">
        </button>
      </div>
      <p class="sr-only" data-hero-status aria-live="polite" aria-atomic="true"></p>
    </section>
    <div class="section-one-benefits home-revised"><div class="wrap">
      <button type="button" data-size-guide><img src="/assets/f884b662e8bc9929.svg" data-asset="f884b662e8bc9929.svg" alt="" width="22" height="22" loading="lazy" decoding="async">Detail produk &amp; panduan ukuran</button>
      <a href="/katalog"><img src="/assets/59a4ea4cad109c20.svg" data-asset="59a4ea4cad109c20.svg" alt="" width="22" height="22" loading="lazy" decoding="async">Checkout langsung di website</a>
      <a href="/kontak"><img src="/assets/5edd7e17a96fd73d.svg" data-asset="5edd7e17a96fd73d.svg" alt="" width="22" height="22" loading="lazy" decoding="async">WhatsApp: 0898 1103 354</a>
    </div></div>
    <section class="wrap section-one-category-links home-revised"><h2>Belanja berdasarkan kategori</h2>
      <div><a href="/katalog?category=Sepatu%20Lifestyle">Lifestyle</a><a href="/katalog?category=Sepatu%20Running">Running</a><a href="/katalog?category=Aksesoris">Aksesoris</a><a href="/katalog">Semua produk</a></div>
    </section>
    <section id="produk" class="wrap products" aria-label="Koleksi produk">
      <div class="section-title home-original"><p class="eyebrow">PILIHAN PLANET SHOES</p><h2 id="product-title">Temukan langkahmu.</h2></div>
      <div class="section-one-section-head home-revised"><h2>Produk baru</h2><a class="text-link" href="/katalog">Lihat semua</a></div>
      <div class="catalog-toolbar">
        <div class="filters" id="filters" aria-label="Filter kategori"></div>
        <label class="sort"><span class="sr-only">Urutkan produk</span><select id="sort"><option value="featured">Pilihan kami</option><option value="low">Harga terendah</option><option value="high">Harga tertinggi</option></select></label>
      </div>
      <div id="active-filter" class="active-filter" hidden><span id="filter-text"></span><button id="clear-filter" type="button">Hapus filter</button></div>
      <div id="product-grid" class="product-grid">@include('partials.catalog-initial')</div>
      <nav id="home-pagination" class="catalog-pagination" aria-label="Halaman produk beranda" hidden></nav>
      <div class="home-products-more" id="home-products-more"><a class="button" href="/kategori">Lihat semua produk</a></div>
      <div id="product-empty" class="empty" hidden><span class="catalog-placeholder-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l1 13H5L6 7Z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg></span><h2>Katalog sedang disiapkan</h2><p>Foto, harga, varian, dan ketersediaan produk akan tampil setelah katalog terhubung ke database.</p><a class="button" id="reset-products" href="/kategori">Lihat semua produk</a></div>
    </section>
    <section class="wrap section-one-banner section-one-running-banner home-revised">
      <div><h2>Cari sepatu untuk lari</h2><p>Bandingkan pilihan sepatu running.</p></div><img src="/assets/52c3c0ba26f8b62e.png" data-asset="52c3c0ba26f8b62e.png" alt="" width="265" height="253" loading="lazy" decoding="async"><a class="button dark" href="/katalog?category=Sepatu%20Running">Lihat running</a>
    </section>
    <section class="wrap section-one-product-group home-revised" aria-labelledby="bestseller-title">
      <div class="section-one-section-head"><h2 id="bestseller-title">Terlaris</h2><a class="button" href="/katalog?sort=popular">Lihat semua</a></div>
      <div id="home-bestsellers" class="product-grid"></div><p id="home-bestsellers-empty" class="section-one-empty-note muted">Belum ada data penjualan produk yang terbayar.</p>
    </section>
    <section class="wrap section-one-product-group home-revised" aria-labelledby="special-title">
      <div class="section-one-section-head"><h2 id="special-title">Penawaran khusus</h2><a class="button" href="/katalog?sort=discount">Lihat produk</a></div>
      <div id="home-discounts" class="product-grid"></div><p id="home-discounts-empty" class="section-one-empty-note muted">Belum ada produk dengan potongan harga.</p>
    </section>
    <section class="wrap section-one-banner home-revised"><div><h2>Event Planet Shoes</h2><p>Ikuti agenda dan informasi kegiatan toko.</p></div><a class="button dark" href="/kegiatan">Lihat event</a></section>
    <section class="wrap section-one-profile-summary home-revised"><div><h2>Planet Shoes Purwokerto &amp; Purbalingga</h2><p class="muted">WhatsApp 0898 1103 354</p></div><a class="text-link" href="/tentang">Profil toko</a></section>
    <section id="brand" class="wrap brands home-original" aria-labelledby="brand-title">
      <div class="section-title"><h2 id="brand-title">BELANJA BERDASARKAN BRAND</h2><p>Pilihan dari 49 brand dalam daftar koleksi</p></div>
      <div class="brand-list" id="brand-list" aria-label="Pilih brand"></div>
      <div class="rail-scrollbar-bar" data-rail-scrollbar-bar hidden>
        <button class="rail-scrollbar-arrow rail-scrollbar-prev" type="button" data-rail-prev aria-label="Geser brand ke kiri" aria-controls="brand-list" disabled><svg viewBox="0 0 10 10" width="8" height="8" aria-hidden="true"><path d="M7.4 1.8 2.2 5l5.2 3.2V1.8Z" fill="currentColor" stroke="currentColor" stroke-width="1" stroke-linejoin="round"/></svg></button>
        <input class="rail-scrollbar" id="brand-scrollbar" type="range" min="0" max="1000" value="0" aria-label="Geser daftar brand" aria-controls="brand-list" hidden>
        <button class="rail-scrollbar-arrow rail-scrollbar-next" type="button" data-rail-next aria-label="Geser brand ke kanan" aria-controls="brand-list"><svg viewBox="0 0 10 10" width="8" height="8" aria-hidden="true"><path d="M2.6 1.8 7.8 5 2.6 8.2V1.8Z" fill="currentColor" stroke="currentColor" stroke-width="1" stroke-linejoin="round"/></svg></button>
      </div>
    </section>
    <section id="kategori" class="wrap categories home-original" aria-labelledby="category-title">
      <div class="section-title"><h2 id="category-title">BELANJA BERDASARKAN KATEGORI</h2><p>23 kategori untuk olahraga dan aktivitas sehari-hari</p></div>
      @include('partials.categoryrail')
      <a class="category-directory-link text-link" href="/kategori">Semua kategori</a>
    </section>
    <section id="kegiatan" class="wrap community home-original" aria-labelledby="community-title">
      <div class="community-copy"><p class="eyebrow">PLANET SHOES COMMUNITY</p><h2 id="community-title">GOOD SHOES.<br>GREAT COMPANY.</h2><p>Ketemu teman baru. Temukan ritme baru.<br>Kenali event dan aktivitas Planet Shoes.</p><a class="button" href="/kegiatan">Lihat Event</a></div>
      <article class="run-club" id="run-club" tabindex="-1"><img src="/assets/81b47f3775978d62.webp" data-asset="81b47f3775978d62.png" alt="" width="720" height="732" loading="lazy" decoding="async"><div class="poster"><div class="poster-heading"><p>COMMUNITY SESSION / CONCEPT EVENT</p><span class="logo" aria-hidden="true"><span>planet<span>shoes</span></span><img src="/assets/551d40425f15fd56.webp" data-asset="551d40425f15fd56.png" alt="" width="480" height="360" loading="lazy" decoding="async"></span></div><h3>THE BLACK<br>RUN CLUB</h3><div class="event-meta"><span>5K SOCIAL RUN</span><span>Segera hadir</span></div></div></article>
    </section>
    <section class="wrap assistant-slot home-original" aria-label="Cari produk"><div class="assistant-panel"><div><h2><span aria-hidden="true">&#10022;</span> Cari Produk</h2><p>Temukan koleksi untuk langkahmu.</p></div><form id="quick-search"><label class="sr-only" for="quick-query">Cari berdasarkan nama, brand, atau kategori</label><input id="quick-query" type="search" required placeholder="Cari produk, brand, atau kategori"><button type="submit" aria-label="Cari di katalog"><img src="/assets/484f1131466584c9.svg" data-asset="484f1131466584c9.svg" alt="" width="24" height="24" decoding="async"></button></form></div></section>
    <section class="wrap about home-original" id="tentang" aria-labelledby="about-title">
      <div class="about-copy">
        <p class="eyebrow">PROFIL TOKO</p>
        <h2 id="about-title"><mark>Kenali Planet Shoes.</mark></h2>
        <p>Planet Shoes menyediakan pilihan sepatu, apparel, dan perlengkapan olahraga dari beragam brand. Temukan kategori untuk kebutuhan olahraga dan aktivitas sehari-hari.</p>
        <a href="/tentang">Kenali Planet Shoes</a>
        <div class="about-motto" aria-label="Planet Shoes Ngangeni">
          <div class="about-motto-row is-top">
            <span class="about-motto-text"><span class="about-motto-quote">&ldquo;</span>PLANET SHOES</span>
            <span class="about-motto-stage is-black" aria-hidden="true">
              <img class="about-motto-black is-loaded" src="/assets/14d14f2678ff9b79.webp" data-asset="14d14f2678ff9b79.png" alt="" width="319" height="132" loading="lazy" decoding="async">
            </span>
          </div>
          <div class="about-motto-row is-bottom">
            <span class="about-motto-stage is-white" aria-hidden="true">
              <img class="about-motto-white is-loaded" src="/assets/713b9095e664ca42.webp" data-asset="713b9095e664ca42.png" alt="" width="242" height="103" loading="lazy" decoding="async">
            </span>
            <span class="about-motto-text is-bottom">NGANGENI<span class="about-motto-quote">&rdquo;</span></span>
          </div>
        </div>
      </div>
      <figure class="about-storefront"><img src="/assets/04d1f2180453be51.webp" data-asset="04d1f2180453be51.png" alt="Bagian depan toko Planet Shoes dengan papan nama hitam dan kuning" loading="lazy" decoding="async" width="598" height="380"></figure>
    </section>
    <section class="contact home-original" id="bantuan"><div class="contact-art" aria-hidden="true"><span>Planet</span><span>Shoes</span></div><div class="wrap contact-inner"><div><h2>Ada yang bisa kami bantu?</h2><p>Pertanyaan, masukan, atau pengaduan. Kami siap mendengarkan.</p></div><a class="button dark" href="/kontak">Hubungi Kami</a></div></section>
  <section class="social-wall" data-home-original aria-label="Instagram Planet Shoes"><div class="social-grid"><a class="social-tile" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer" aria-label="Buka Instagram Planet Shoes (@planetshoespwt.id) — foto koleksi 1"><img data-asset="8b4943657a13b345.png" class="is-loaded" src="/assets/8b4943657a13b345.webp" alt="" width="212" height="189" loading="lazy" decoding="async"></a><a class="social-tile" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer" aria-label="Buka Instagram Planet Shoes (@planetshoespwt.id) — foto koleksi 2"><img data-asset="5b7591f2cfce6da7.png" class="is-loaded" src="/assets/5b7591f2cfce6da7.webp" alt="" width="215" height="189" loading="lazy" decoding="async"></a><a class="social-tile" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer" aria-label="Buka Instagram Planet Shoes (@planetshoespwt.id) — foto koleksi 3"><img data-asset="0574f81f81918848.png" class="is-loaded" src="/assets/0574f81f81918848.webp" alt="" width="215" height="189" loading="lazy" decoding="async"></a><a class="social-tile" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer" aria-label="Buka Instagram Planet Shoes (@planetshoespwt.id) — foto koleksi 4"><img data-asset="c46c2156509a57ab.png" class="is-loaded" src="/assets/c46c2156509a57ab.webp" alt="" width="213" height="189" loading="lazy" decoding="async"></a><a class="social-tile" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer" aria-label="Buka Instagram Planet Shoes (@planetshoespwt.id) — foto koleksi 5"><img data-asset="bb51f8acd23544dd.png" class="is-loaded" src="/assets/bb51f8acd23544dd.webp" alt="" width="214" height="189" loading="lazy" decoding="async"></a><a class="social-tile" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer" aria-label="Buka Instagram Planet Shoes (@planetshoespwt.id) — foto koleksi 6"><img data-asset="1ea358b0969d194d.png" class="is-loaded" src="/assets/1ea358b0969d194d.webp" alt="" width="215" height="189" loading="lazy" decoding="async"></a><a class="social-tile" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer" aria-label="Buka Instagram Planet Shoes (@planetshoespwt.id) — foto koleksi 7"><img data-asset="0402c2d9286e40b7.png" class="is-loaded" src="/assets/0402c2d9286e40b7.webp" alt="" width="212" height="189" loading="lazy" decoding="async"></a><a class="social-tile" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer" aria-label="Buka Instagram Planet Shoes (@planetshoespwt.id) — foto koleksi 8"><img data-asset="5f3ff42004760e6e.png" class="is-loaded" src="/assets/5f3ff42004760e6e.webp" alt="" width="213" height="189" loading="lazy" decoding="async"></a><a class="social-tile" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer" aria-label="Buka Instagram Planet Shoes (@planetshoespwt.id) — foto koleksi 9"><img data-asset="d350b052f76ff6de.png" class="is-loaded" src="/assets/d350b052f76ff6de.webp" alt="" width="214" height="189" loading="lazy" decoding="async"></a><a class="social-tile" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer" aria-label="Buka Instagram Planet Shoes (@planetshoespwt.id) — foto koleksi 10"><img data-asset="561af4b1cfe623e2.png" class="is-loaded" src="/assets/561af4b1cfe623e2.webp" alt="" width="213" height="189" loading="lazy" decoding="async"></a><a class="social-tile" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer" aria-label="Buka Instagram Planet Shoes (@planetshoespwt.id) — foto koleksi 11"><img data-asset="44a7748818e67259.png" class="is-loaded" src="/assets/44a7748818e67259.webp" alt="" width="212" height="189" loading="lazy" decoding="async"></a><a class="social-tile" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer" aria-label="Buka Instagram Planet Shoes (@planetshoespwt.id) — foto koleksi 12"><img data-asset="0b6c838f56588f76.png" class="is-loaded" src="/assets/0b6c838f56588f76.webp" alt="" width="215" height="189" loading="lazy" decoding="async"></a></div><div class="social-panel"><p>Dapatkan Update Koleksi &amp;<br>Penawaran Spesial Melalui:</p><a class="social-link" href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer"><img data-asset="f5f4c6758942459d.png" class="is-loaded" src="/assets/f5f4c6758942459d.webp" alt="" width="225" height="225" loading="lazy" decoding="async"><span>@planetshoespwt.id</span><span class="sr-only"> — buka Instagram di tab baru</span></a></div></section>
</main>
  @include('partials.footer')
  @include('partials.dialogs')
</body>
</html>
