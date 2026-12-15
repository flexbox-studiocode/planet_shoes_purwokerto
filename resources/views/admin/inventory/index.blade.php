@extends('admin.layout')
@section('title', 'Stok Global')
@section('content')
<div class="admin-title-row"><h1>Stok global</h1><a class="button" href="{{ route('admin.inventory.movements') }}">Histori pergerakan</a></div>
<p class="muted">Satu stok global per varian. Tidak ada stok terpisah per cabang.</p>
<form method="get" class="admin-filters"><input name="q" type="search" value="{{ request('q') }}" placeholder="Cari SKU atau produk"><button class="button" type="submit">Cari</button></form>
@if($variants->isEmpty())<p class="empty">Belum ada varian produk.</p>@else
<table class="admin-table">
  <thead><tr><th>SKU</th><th>Produk</th><th>Ukuran</th><th>Stok</th><th>Penyesuaian</th></tr></thead>
  <tbody>
  @foreach($variants as $variant)
    <tr>
      <td>{{ $variant->sku }}</td>
      <td>{{ $variant->product?->name }}</td>
      <td>{{ $variant->size }}</td>
      <td>{{ $variant->inventory?->quantity_on_hand ?? 0 }}</td>
      <td>
        <form method="post" action="{{ route('admin.inventory.adjust', $variant) }}" class="admin-inline-form">
          @csrf
          <input name="quantity" type="number" placeholder="+10 / -2" required>
          <input name="reason" placeholder="Alasan" required>
          <button class="text-button" type="submit">Simpan</button>
        </form>
      </td>
    </tr>
  @endforeach
  </tbody>
</table>
{{ $variants->links() }}
@endif
@endsection