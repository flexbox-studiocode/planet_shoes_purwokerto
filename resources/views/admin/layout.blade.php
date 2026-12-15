<!doctype html>
<html lang="id"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'Admin') — Planet Shoes</title>
<link rel="icon" href="/favicon.ico" sizes="any">
@vite(['resources/css/app.css'])
</head>
<body data-page="admin" class="admin-page">
<header class="admin-header">
  <strong><a href="{{ route('admin.dashboard') }}">Planet Shoes Admin</a></strong>
  <nav aria-label="Navigasi admin">
    <a href="{{ route('admin.dashboard') }}">Dashboard</a>
    <a href="{{ route('admin.categories.index') }}">Kategori</a>
    <a href="{{ route('admin.brands.index') }}">Brand</a>
    <a href="{{ route('admin.products.index') }}">Produk</a>
    <a href="{{ route('admin.inventory.index') }}">Stok</a>
    <a href="{{ route('admin.orders.index') }}">Pesanan</a>
    <a href="{{ route('admin.payments.index') }}">Pembayaran</a>
    <a href="{{ route('admin.promotions.index') }}">Voucher</a>
    <a href="{{ route('admin.banners.index') }}">Banner</a>
    <a href="{{ route('admin.reviews.index') }}">Ulasan</a>
    <a href="{{ route('admin.branches.index') }}">Cabang</a>
    <a href="{{ route('admin.reports.index') }}">Laporan</a>
  </nav>
  <form method="post" action="{{ route('admin.logout') }}">@csrf<button type="submit" class="text-button">Keluar ({{ auth()->user()->name }})</button></form>
</header>
<main class="wrap admin-main">
  @if(session('success'))<p class="admin-flash" role="status">{{ session('success') }}</p>@endif
  @if($errors->any())<div class="admin-errors" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
  @yield('content')
</main>
</body></html>
