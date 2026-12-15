@extends('admin.layout')
@section('title', 'Dashboard')
@section('content')
<h1>Dashboard</h1>
<div class="admin-cards">
  <article><h2>Order hari ini</h2><p>{{ $ordersToday }}</p></article>
  <article><h2>Menunggu pembayaran</h2><p>{{ $ordersPendingPayment }}</p></article>
  <article><h2>Perlu diproses</h2><p>{{ $ordersProcessing }}</p></article>
  <article><h2>Omzet hari ini (paid)</h2><p>Rp {{ number_format((float)$revenueToday, 0, ',', '.') }}</p></article>
  <article><h2>Omzet total (paid)</h2><p>Rp {{ number_format((float)$revenueTotal, 0, ',', '.') }}</p></article>
  <article><h2>Produk aktif</h2><p>{{ $productsActive }}</p></article>
  <article><h2>Bukti transfer menunggu verifikasi</h2><p>{{ $manualPaymentsPending }}</p></article>
</div>
<h2>Stok menipis (≤ 3)</h2>
@if($lowStock->isEmpty())<p class="empty">Tidak ada stok menipis.</p>@else
<table class="admin-table"><thead><tr><th>SKU</th><th>Produk</th><th>Ukuran</th><th>Stok</th></tr></thead><tbody>
@foreach($lowStock as $inv)<tr><td>{{ $inv->variant?->sku }}</td><td>{{ $inv->variant?->product?->name }}</td><td>{{ $inv->variant?->size }}</td><td>{{ $inv->quantity_on_hand }}</td></tr>@endforeach
</tbody></table>
@endif
@endsection
