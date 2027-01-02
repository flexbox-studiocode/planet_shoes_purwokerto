<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="catalog" class="customer-section-one customer-section-two" data-customer-authenticated="{{ auth('customer')->check() ? 'true' : 'false' }}">@include('partials.header')
<script>window.__PLANET_SHOES_CATALOG__ = @json($catalogProducts);</script>
<main id="main" tabindex="-1" class="wrap inner-page section-two-page catalog-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><a id="catalog-crumb" href="/katalog">Katalog</a><span id="catalog-category-separator" hidden>/</span><span id="catalog-category-breadcrumb" aria-current="page" hidden></span></nav>
  <div class="page-heading"><div><p class="eyebrow" id="catalog-eyebrow">KOLEKSI PLANET SHOES</p><h1 id="catalog-title">Semua produk</h1><p id="catalog-description" class="muted">Temukan sepatu dan perlengkapan untuk aktivitasmu.</p></div><p id="catalog-count" class="muted" role="status"></p></div>
  <form id="catalog-search" class="section-two-catalog-search" role="search" action="/katalog">
    <span class="catalog-search-icon">@include('partials.iconsearch')<img class="section-six-search-icon is-loaded" src="/assets/76e871b8163e7729.svg" alt="" width="22" height="22" data-asset="76e871b8163e7729.svg"></span>
    <label class="sr-only" for="catalog-query">Cari koleksi</label><input id="catalog-query" name="q" type="search" maxlength="100" placeholder="Cari nama produk atau merek"><button type="submit" aria-label="Cari">Cari</button>
  </form>
  <div class="catalog-layout">
    <details class="catalog-sidebar" id="catalog-sidebar" open><summary>Filter produk</summary>
      <form id="catalog-filters">
        <details class="catalog-filter-group" open><summary>Kategori</summary><div id="catalog-categories"></div></details>
        <details class="catalog-filter-group" open><summary>Brand</summary><div id="catalog-brands"></div></details>
        <details class="catalog-filter-group" open><summary>Ukuran (EU)</summary><div class="size-filter" id="catalog-sizes"></div></details>
        <details class="catalog-filter-group" open><summary>Harga</summary><div class="price-range"><label><span class="sr-only">Harga minimum</span><input name="minimum" type="number" min="0" placeholder="Minimum"></label><label><span class="sr-only">Harga maksimum</span><input name="maximum" type="number" min="0" placeholder="Maksimum"></label></div></details>
        <details class="catalog-filter-group" open><summary>Warna</summary><div id="catalog-colors"></div></details>
        <button type="reset" class="text-button">Reset filter</button>
      </form>
    </details>
    <section class="catalog-results" aria-label="Hasil katalog">
      <div class="catalog-topline"><p id="catalog-result-count" class="muted" role="status"></p><label class="sort"><span class="sr-only">Urutkan produk</span><select id="catalog-sort"><option value="featured">Pilihan kami</option><option value="high">Termahal</option><option value="low">Termurah</option><option value="popular">Terlaris</option><option value="newest">Paling baru</option><option value="discount">Diskon terbesar</option></select></label><button class="button section-six-filter-button" id="mobile-catalog-filter" type="button" aria-controls="mobile-filter-dialog" aria-haspopup="dialog" aria-expanded="false"><img class="is-loaded" src="/assets/1399399b26bc93a6.svg" alt="" width="22" height="22" data-asset="1399399b26bc93a6.svg">Filter</button><button class="button" id="catalog-clear-query" type="button" hidden>Hapus pencarian</button></div>
      <div id="catalog-active" class="active-filter" hidden aria-label="Filter aktif"></div>
      <h2 class="sr-only">Daftar produk</h2>
      <div id="catalog-grid" class="product-grid">@include('partials.catalog-initial')</div>
      <nav id="catalog-pagination" class="catalog-pagination" aria-label="Halaman katalog" hidden></nav>
      <noscript>@include('partials.catalog-pagination')</noscript>
      <div id="catalog-empty" class="empty" hidden><span class="catalog-placeholder-icon" aria-hidden="true">@include('partials.iconsearch')<img class="section-six-empty-icon is-loaded" src="/assets/3b4d22157422db66.svg" alt="" width="48" height="48" data-asset="3b4d22157422db66.svg"></span><h2>Katalog sedang disiapkan</h2><p>Foto, harga, varian, dan ketersediaan produk akan tampil setelah katalog terhubung ke database.</p><button class="button" type="button" id="catalog-reset">Lihat semua produk</button></div>
    </section>
  </div>
  <dialog class="section-six-drawer section-six-filter-drawer" id="mobile-filter-dialog" aria-labelledby="mobile-filter-title">
    <div class="section-six-drawer-head"><h2 id="mobile-filter-title">Filter produk</h2><form method="dialog"><button class="section-six-drawer-close" type="submit" aria-label="Tutup filter"><img class="is-loaded" src="/assets/998d1a66aa00687a.svg" alt="" width="22" height="22"></button></form></div>
    <div id="mobile-filter-content"></div>
    <form method="dialog" class="mobile-filter-footer"><p>Filter langsung memperbarui hasil.</p><button class="button dark" type="submit">Lihat hasil produk <span aria-hidden="true">→</span></button></form>
  </dialog>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
