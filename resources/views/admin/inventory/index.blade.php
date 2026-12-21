@extends('admin.layout')
@section('title','Stok & varian')
@section('content')
@php($canManage = auth()->user()->canManage('manage-inventory'))
<div class="admin-title-row"><div><h1>Stok & varian</h1><p class="admin-description">Catat jumlah stok global per SKU dan ukuran. Penyesuaian tersimpan dalam histori.</p></div>@if($canManage)<a class="button" href="{{ route('admin.inventory.movements') }}">Histori perubahan</a>@endif</div>
<div class="admin-cards">
  <article><h2>Varian aktif</h2><p>{{ $activeCount }}</p></article>
  <article><h2>Total stok tersedia</h2><p>{{ $availableCount }}</p></article>
  <article><h2>Stok rendah</h2><p>{{ $lowCount }}</p><small>Kurang dari 5</small></article>
  <article><h2>Stok kosong</h2><p>{{ $emptyCount }}</p></article>
</div>
<section class="admin-list" @if($canManage) data-bulk-scope data-bulk-endpoint="{{ route('admin.inventory.bulk-archive') }}" data-bulk-resource="SKU" @endif>
<form method="get" class="admin-filters"><input aria-label="Cari SKU atau produk" name="q" type="search" value="{{ request('q') }}" placeholder="Cari SKU atau produk"><select name="condition" aria-label="Kondisi stok"><option value="">Semua stok</option>@foreach(['low'=>'Menipis','empty'=>'Habis','available'=>'Tersedia'] as $value=>$label)<option value="{{ $value }}" @selected(request('condition')===$value)>{{ $label }}</option>@endforeach</select><button class="button" type="submit">Cari</button></form>
@if($canManage)@include('admin.partials.bulk-bar', ['endpoint' => route('admin.inventory.bulk-archive'), 'resource' => 'SKU'])@endif
<div class="admin-table-scroll"><table class="admin-table"><thead><tr>
  @if($canManage)<th class="admin-check"><input type="checkbox" data-bulk-all aria-label="Pilih semua SKU di halaman ini"></th>@endif
  <th>Produk / SKU</th><th>Ukuran</th><th>Tersedia</th><th>Kondisi</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
@forelse($variants as $variant)
  @php($stock = $variant->inventory?->quantity_on_hand ?? 0)
  <tr>
    @if($canManage)<td class="admin-check"><input type="checkbox" data-bulk-item value="{{ $variant->id }}" aria-label="Pilih SKU {{ $variant->sku }}"></td>@endif
    <td><div class="admin-product-cell">@if($variant->product?->primary_image)<img class="admin-thumb" src="{{ $variant->product->storefront_thumbnail }}" alt="" width="46" height="46" loading="lazy" decoding="async">@endif<div><strong>{{ $variant->product?->name }}</strong><small>{{ $variant->sku }}</small></div></div></td><td>{{ $variant->size }}</td><td>{{ $stock }}</td>
    <td><span class="admin-badge {{ $stock === 0 ? 'red' : ($stock < 5 ? 'yellow' : 'green') }}">{{ $stock===0 ? 'Habis' : ($stock<5 ? 'Menipis' : 'Tersedia') }}</span></td>
    <td><span class="admin-badge {{ $variant->is_active ? 'green' : '' }}">{{ $variant->is_active ? 'Aktif' : 'Arsip' }}</span></td>
    <td class="admin-actions">
      @if($canManage)
        <a href="{{ route('admin.inventory.adjust.form',$variant) }}">Sesuaikan</a>
        <form method="post" action="{{ route('admin.inventory.bulk-archive') }}" class="inline-delete" data-confirm="Arsipkan SKU ini?" data-confirm-message="SKU dan varian tidak akan bisa dibeli pelanggan, tetapi histori stok dan transaksi tetap aman." data-confirm-label="Ya, Arsipkan">@csrf<input type="hidden" name="ids[]" value="{{ $variant->id }}"><button type="submit">Hapus</button></form>
      @else — @endif
    </td>
  </tr>
@empty<tr><td colspan="{{ $canManage ? 7 : 6 }}" class="empty">Belum ada varian produk.</td></tr>@endforelse
</tbody></table></div>
@include('admin.partials.pagination',['records'=>$variants])
</section><p class="admin-note">Stok global saat ini tidak memiliki pembagian cabang, minimum per SKU atau reservasi checkout.</p>
@endsection
