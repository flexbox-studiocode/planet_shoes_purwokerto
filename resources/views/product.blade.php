<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="product">@include('partials.notice')@include('partials.header')
<script>window.__PLANET_SHOES_PRODUCT__ = @json($product);</script>
<main id="main" class="wrap inner-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><a href="/katalog">Katalog</a><span id="product-category-separator" hidden>/</span><a id="product-category-breadcrumb" href="/katalog" hidden></a><span>/</span><span id="product-breadcrumb">Detail produk</span></nav>
  <div id="product-page"></div>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
