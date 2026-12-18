@extends('admin.layout')
@section('title','Laporan penjualan')
@section('content')
<div class="admin-title-row"><div><h1>Laporan penjualan</h1><p class="admin-description">Rekap transaksi yang telah dibayar pada periode terpilih.</p></div><a class="button" href="{{ route('admin.reports.export',request()->only(['from','to'])) }}">Ekspor CSV</a></div>
<form method="get" class="admin-filters"><label>Dari<input type="date" name="from" value="{{ $from->toDateString() }}"></label><label>Sampai<input type="date" name="to" value="{{ $to->toDateString() }}"></label><button class="button">Terapkan</button></form>
<div class="admin-cards">
@foreach(['Subtotal produk'=>'subtotal','Diskon voucher'=>'discount_total','Ongkir'=>'shipping_cost','Total diterima'=>'grand_total'] as $label=>$key)<article><h2>{{ $label }}</h2><p>Rp{{ number_format((float)($totals->{$key} ?? 0),0,',','.') }}</p></article>@endforeach
</div>
<section class="admin-list"><h2>Rincian transaksi</h2><div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Tanggal</th><th>Pesanan</th><th>Subtotal produk</th><th>Diskon</th><th>Ongkir</th><th>Total diterima</th></tr></thead><tbody>
@forelse($transactions as $order)<tr><td>{{ $order->placed_at->format('d M Y') }}</td><td><a href="{{ route('admin.orders.show',$order) }}">{{ $order->order_number }}</a></td><td>Rp{{ number_format((float)$order->subtotal,0,',','.') }}</td><td>Rp{{ number_format((float)$order->discount_total,0,',','.') }}</td><td>Rp{{ number_format((float)$order->shipping_cost,0,',','.') }}</td><td>Rp{{ number_format((float)$order->grand_total,0,',','.') }}</td></tr>@empty<tr><td colspan="6" class="empty">Belum ada pembayaran lunas pada periode ini.</td></tr>@endforelse
</tbody></table></div>@include('admin.partials.pagination',['records'=>$transactions])</section>
<section class="admin-panel"><h2>Rekonsiliasi</h2><p>{{ $statusCounts['pending_payment'] ?? 0 }} pesanan menunggu pembayaran pada periode terpilih.</p><p class="muted">Omzet mengikuti order lunas dan belum dibatalkan. Refund gateway belum terintegrasi.</p></section>
<section class="admin-panel"><h2>Produk terlaris</h2><div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Produk</th><th>SKU</th><th>Jumlah</th><th>Omzet</th></tr></thead><tbody>@forelse($topProducts as $row)<tr><td>{{ $row->product_name }}</td><td>{{ $row->sku }}</td><td>{{ $row->quantity }}</td><td>Rp{{ number_format((float)$row->revenue,0,',','.') }}</td></tr>@empty<tr><td colspan="4" class="empty">Belum ada penjualan.</td></tr>@endforelse</tbody></table></div></section>
@endsection
