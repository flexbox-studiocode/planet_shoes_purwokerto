<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="cart" class="customer-section-one" data-customer-authenticated="{{ auth('customer')->check() ? 'true' : 'false' }}">@include('partials.header')
<script id="server-cart-data" type="application/json">@json($cartTotals)</script>
<main id="main" class="wrap inner-page section-one-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><span aria-current="page">Keranjang</span></nav>
  @php($cartIsEmpty = collect($cartTotals['lines'] ?? [])->isEmpty() && collect($cartTotals['unavailable_items'] ?? [])->isEmpty())
  @if($errors->any() && !($cartIsEmpty && $errors->count() === 1 && $errors->has('cart')))<div class="admin-errors" role="alert">{{ $errors->first() }}</div>@endif
  @include('partials.cart-initial')
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
