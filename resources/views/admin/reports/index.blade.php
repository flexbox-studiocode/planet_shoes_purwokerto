@extends('admin.layout')
@section('title', 'Laporan')
@section('content')
<div class="admin-title-row"><h1>Laporan penjualan</h1><a class="button" href="{{ route('admin.reports.export', request()->only(['from','to'])) }}">Ekspor CSV (Excel)</a></div>
<form method="get" class="admin-filters">
  <label>Dari <input type="date" name="from" value="{{ $from->toDateString() }}"></label>
  <label>Sampai <input type="date" name="to" value="{{ $to->toDateString() }}"></label>
  <button class="button" type="submit">Terapkan</button>
</form>
<p class="muted">Omzet = order dengan pembayaran <strong>paid</strong> dan status bukan <strong>cancelled</strong>. Order pending/failed tidak dihitung.</p>
<div class="admin-cards">
  @foreach($summary as $label => $value)<article><h2>{{ $label }}</h2><p>{{ $value }}</p></article>@endforeach
</div>
<h2>Order per status</h2>
<table class="admin-table"><thead><tr><th>Status</th><th>Jumlah</th></tr></thead><tbody>
@foreach(\App\Enums\OrderStatus::cases() as $status)<tr><td>{{ $status->label() }}</td><td>{{ $statusCounts[$status->value] ?? 0 }}</td></tr>@endforeach
</tbody></table>
<h2>Produk terlaris</h2>
@if($topProducts->isEmpty())<p class="empty">Belum ada penjualan lunas pada periode ini.</p>@else
<table class="admin-table"><thead><tr><th>Produk</th><th>SKU</th><th>Qty</th><th>Omzet</th></tr></thead><tbody>
@foreach($topProducts as $row)<tr><td>{{ $row->product_name }}</td><td>{{ $row->sku }}</td><td>{{ $row->quantity }}</td><td>Rp {{ number_format((float)$row->revenue, 0, ',', '.') }}</td></tr>@endforeach
</tbody></table>
@endif
<h2>Laporan stok</h2>
<table class="admin-table"><thead><tr><th>SKU</th><th>Produk</th><th>Ukuran</th><th>Stok</th></tr></thead><tbody>
@foreach($stock as $variant)<tr><td>{{ $variant->sku }}</td><td>{{ $variant->product?->name }}</td><td>{{ $variant->size }}</td><td>{{ $variant->inventory?->quantity_on_hand ?? 0 }}</td></tr>@endforeach
</tbody></table>
@endsection