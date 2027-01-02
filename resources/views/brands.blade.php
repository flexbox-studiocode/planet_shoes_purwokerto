<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="brands" class="customer-section-one customer-section-two">@include('partials.header')
<script>window.__PLANET_SHOES_CATALOG__ = @json($catalogProducts);</script>
<main id="main" class="wrap inner-page section-two-page editorial-page brands-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><span aria-current="page">Brand</span></nav>
  <div class="editorial-heading"><h1>Brand</h1><p>Jelajahi koleksi berdasarkan brand.</p></div>
  <section class="brand-feature" aria-labelledby="brand-feature-title"><div class="brand-feature-mark" id="brand-feature-mark" aria-hidden="true"><span class="adidas-wordmark">adidas</span><img class="section-six-brand-logo is-loaded" src="/assets/710d2ea6c4db68af.webp" data-asset="710d2ea6c4db68af.png" alt="" width="76" height="52"></div><div><p class="eyebrow brand-feature-eyebrow">KOLEKSI BRAND</p><h2 id="brand-feature-title">Adidas</h2><p id="brand-feature-description">Pilihan sepatu hitam dari lini Originals dan Performance. Temukan koleksi untuk kegiatan sehari-hari dan kebutuhan lari.</p><a class="button" id="brand-feature-link" href="/katalog?brand=Adidas">Lihat koleksi Adidas</a></div></section>
  <div class="brand-controls-bar">
    <nav class="brand-collection-links" id="brand-collection-links" aria-label="Kategori koleksi brand"><a href="/katalog?brand=Adidas">Semua</a><a href="/katalog?brand=Adidas&amp;category=Sepatu%20Lifestyle">Lifestyle</a><a href="/katalog?brand=Adidas&amp;category=Sepatu%20Running">Running</a></nav>
    <div class="brand-products-toolbar"><a href="/brand" class="text-link">Semua brand</a><label class="sort">Urutkan: <select id="brand-sort"><option value="featured">Paling relevan</option><option value="high">Termahal</option><option value="low">Termurah</option><option value="popular">Terlaris</option><option value="newest">Paling baru</option><option value="discount">Diskon terbesar</option></select></label></div>
  </div>
  <section id="brand-products" class="brand-products" aria-label="Produk brand">
    <div id="brand-product-grid" class="product-grid">@include('partials.catalog-initial')</div>
    <nav id="brand-pagination" class="catalog-pagination" aria-label="Halaman produk brand" hidden></nav>
    <div id="brand-products-empty" class="empty"@if($products->isNotEmpty()) hidden @endif><h2>Produk belum tersedia</h2><p>Jelajahi koleksi brand lainnya.</p><a class="button" href="/brand">Lihat semua brand</a></div>
  </section>
  <section class="brand-directory-section" aria-labelledby="brand-directory-title"><div class="brand-directory-heading"><h2 id="brand-directory-title">Daftar Brand</h2><label><span class="sr-only">Cari merek</span><input id="brand-directory-query" type="search" placeholder="Cari merek..." autocomplete="off"></label></div><p id="brand-directory-count" class="muted" role="status"></p><div id="brand-directory" class="brand-directory">{!! $seoBrandDirectory !!}</div><p id="brand-directory-empty" class="empty" hidden>Merek tidak ditemukan.</p></section>
  <p class="editorial-note">Koleksi, harga, dan ketersediaan produk mengikuti katalog Planet Shoes.</p>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
