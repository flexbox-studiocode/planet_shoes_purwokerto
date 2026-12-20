<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="cart" class="customer-section-one" data-customer-authenticated="{{ auth('customer')->check() ? 'true' : 'false' }}">@include('partials.header')
<script id="server-cart-data" type="application/json">@json($cartTotals)</script>
<main id="main" class="wrap inner-page section-one-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><span aria-current="page">Keranjang</span></nav>
  @if($errors->any())<div class="admin-errors" role="alert">{{ $errors->first() }}</div>@endif
  <div class="page-heading" hidden><div><h1>Keranjang belanja</h1><p id="cart-page-count" class="muted"></p></div><a class="text-link" href="/katalog">Lanjut belanja</a></div>
  <div id="cart-page"><div class="cart-empty"><svg class="cart-empty-icon" viewBox="0 0 24 24" width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 7.5h14l1 13H4l1-13Z"/><path d="M8.5 8V6a3.5 3.5 0 0 1 7 0v2"/></svg><h1>Keranjang masih kosong</h1><p>Pilih produk dan ukuran yang kamu perlukan, lalu tambahkan ke keranjang.</p><a class="button cart-empty-cta" href="/katalog">Mulai belanja</a></div></div>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
