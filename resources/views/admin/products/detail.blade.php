@extends('admin.layout')
@section('title','Detail produk')
@section('content')
<div class="admin-title-row"><div><h1>{{ $record->name }}</h1><p class="admin-description">{{ $record->brand?->name }} · {{ $record->category?->name }}</p></div><a class="button" href="{{ route('admin.products.index') }}">Kembali</a></div>
<section class="admin-panel"><h2>Informasi produk</h2><p>{{ $record->description ?? '—' }}</p></section>
<section class="admin-panel"><h2>Varian & harga</h2><div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>SKU</th><th>Ukuran</th><th>Harga jual</th><th>Stok</th></tr></thead><tbody>@forelse($record->variants as $variant)<tr><td>{{ $variant->sku }}</td><td>{{ $variant->size }}</td><td>Rp{{ number_format((float)$variant->price,0,',','.') }}</td><td>{{ $variant->inventory?->quantity_on_hand ?? 0 }}</td></tr>@empty<tr><td colspan="4" class="empty">Belum ada varian.</td></tr>@endforelse</tbody></table></div></section>
@endsection
