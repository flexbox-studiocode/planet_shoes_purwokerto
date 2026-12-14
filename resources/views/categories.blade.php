<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="categories">@include('partials.notice')@include('partials.header')
<main id="main" class="wrap inner-page categories-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><span aria-current="page">Kategori</span></nav>
  <div class="page-heading"><div><p class="eyebrow">KOLEKSI PLANET SHOES</p><h1>Belanja berdasarkan kategori</h1><p class="muted">Pilih kategori untuk melihat koleksinya.</p></div><a class="text-link" href="/katalog">Semua produk →</a></div>
  @include('partials.categoryrail')
  <section class="category-directory" aria-labelledby="directory-title"><h2 id="directory-title">Semua kategori</h2><div id="category-directory-groups" class="category-directory-groups">{!! $seoCategoryDirectory !!}</div></section>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
