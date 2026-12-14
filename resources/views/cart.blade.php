<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="cart">@include('partials.notice')@include('partials.header')
<main id="main" class="wrap inner-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><span aria-current="page">Keranjang</span></nav>
  <div class="page-heading"><div><h1>Keranjang belanja</h1><p id="cart-page-count" class="muted"></p></div><a class="text-link" href="/katalog">Lanjut belanja</a></div>
  <div id="cart-page"></div>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
