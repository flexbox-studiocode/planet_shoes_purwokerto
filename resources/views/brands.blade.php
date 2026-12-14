<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="brands">@include('partials.notice')@include('partials.header')
<main id="main" class="wrap inner-page editorial-page brands-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><span aria-current="page">Brand</span></nav>
  <div class="editorial-heading"><h1>Brand</h1><p>Jelajahi koleksi berdasarkan brand.</p></div>
  <section class="brand-feature" aria-labelledby="brand-feature-title"><div class="brand-feature-mark" id="brand-feature-mark" aria-hidden="true"><span class="adidas-wordmark">adidas</span></div><div><h2 id="brand-feature-title">Adidas</h2><p id="brand-feature-description">Pilihan sepatu hitam dari lini Originals dan Performance. Temukan koleksi untuk kegiatan sehari-hari dan kebutuhan lari.</p><a class="button" id="brand-feature-link" href="/katalog?brand=Adidas">Lihat koleksi Adidas</a></div></section>
  <nav class="brand-collection-links" id="brand-collection-links" aria-label="Kategori koleksi brand"><a href="/katalog?brand=Adidas">Semua</a><a href="/katalog?brand=Adidas&amp;category=Lifestyle">Lifestyle</a><a href="/katalog?brand=Adidas&amp;category=Running">Running</a></nav>
  <section class="brand-directory-section" aria-labelledby="brand-directory-title"><div class="brand-directory-heading"><h2 id="brand-directory-title">Daftar Brand</h2><label><span class="sr-only">Cari merek</span><input id="brand-directory-query" type="search" placeholder="Cari merek..." autocomplete="off"></label></div><p id="brand-directory-count" class="muted" role="status"></p><div id="brand-directory" class="brand-directory">{!! $seoBrandDirectory !!}</div><p id="brand-directory-empty" class="empty" hidden>Merek tidak ditemukan.</p></section>
  <p class="editorial-note">Katalog sedang disiapkan. Foto, harga, varian, dan ketersediaan produk akan tampil setelah katalog terhubung ke database.</p>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
