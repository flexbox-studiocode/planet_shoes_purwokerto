<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="cart" class="customer-section-one" data-customer-authenticated="{{ auth('customer')->check() ? 'true' : 'false' }}">@include('partials.header')
<script id="server-cart-data" type="application/json">@json($cartTotals)</script>
<main id="main" class="wrap inner-page section-one-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><span aria-current="page">Keranjang</span></nav>
  @if($errors->any())<div class="admin-errors" role="alert">{{ $errors->first() }}</div>@endif
  <div class="page-heading" hidden><div><h1>Keranjang belanja</h1><p id="cart-page-count" class="muted"></p></div><a class="text-link" href="/katalog">Lanjut belanja</a></div>
  <div id="cart-page"><div class="cart-empty"><img class="cart-empty-icon is-loaded" src="/assets/1cad4aecc2d654b0.svg" alt="" width="48" height="48" data-asset="1cad4aecc2d654b0.svg"><h1>Keranjang masih kosong</h1><p>Pilih produk dan ukuran yang kamu perlukan, lalu tambahkan ke keranjang.</p><a class="button cart-empty-cta" href="/katalog">Mulai belanja</a></div></div>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
