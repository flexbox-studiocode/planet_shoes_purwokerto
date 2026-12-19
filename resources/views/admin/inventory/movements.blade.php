@extends('admin.layout')
@section('title', 'Histori Stok')
@section('content')
<div class="admin-title-row"><h1>Histori pergerakan stok</h1><a class="button" href="{{ route('admin.inventory.index') }}">Kembali ke stok</a></div>
@if($movements->isEmpty())<p class="empty">Belum ada pergerakan stok.</p>@else
<div class="admin-table-scroll"><table class="admin-table">
  <thead><tr><th>Waktu</th><th>SKU</th><th>Produk</th><th>Tipe</th><th>Delta</th><th>Sebelum</th><th>Sesudah</th><th>Alasan</th><th>Admin</th></tr></thead>
  <tbody>
  @foreach($movements as $movement)
    <tr>
      <td>{{ $movement->created_at->format('d/m/Y H:i') }}</td>
      <td>{{ $movement->variant?->sku }}</td>
      <td>{{ $movement->variant?->product?->name }}</td>
      <td>{{ $movement->movement_type }}</td>
      <td>{{ $movement->quantity_delta }}</td>
      <td>{{ $movement->quantity_before }}</td>
      <td>{{ $movement->quantity_after }}</td>
      <td>{{ $movement->reason }}</td>
      <td>{{ $movement->actor?->name ?? 'Sistem' }}</td>
    </tr>
  @endforeach
  </tbody>
</table></div>
@include('admin.partials.pagination', ['records' => $movements])
@endif
@endsection