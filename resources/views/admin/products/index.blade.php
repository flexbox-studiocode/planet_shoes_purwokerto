@extends('admin.layout')
@section('title', 'Produk')
@section('content')
@php($canEdit = auth()->user()->canManage('manage-catalog'))
<div class="admin-title-row"><div><h1>Produk</h1><p class="admin-description">Kelola informasi katalog, harga, kategori, dan status tampil.</p></div>@if($canEdit)<a class="button primary" href="{{ route('admin.products.create') }}">Tambah produk</a>@endif</div>
<section class="admin-list" data-bulk-scope data-bulk-endpoint="{{ route('admin.products.bulk-archive') }}" data-bulk-resource="produk">
<nav class="admin-tabs" aria-label="Status produk">
@foreach([''=>'Semua','active'=>'Aktif','draft'=>'Draft','inactive'=>'Nonaktif'] as $value=>$label)
<a href="{{ route('admin.products.index',array_merge(request()->except(['page','status']),array_filter(['status'=>$value]))) }}" @if(request('status','')===$value) aria-current="page" @endif>{{ $label }} ({{ $value === '' ? $counts->sum() : ($counts[$value] ?? 0) }})</a>
@endforeach
</nav>
<form method="get" class="admin-filters">
  <input aria-label="Cari produk" name="q" type="search" value="{{ request('q') }}" placeholder="Cari nama produk atau SKU...">
  <select aria-label="Status produk" name="status"><option value="">Semua status</option>@foreach(['draft'=>'Draft','active'=>'Aktif','inactive'=>'Nonaktif'] as $value=>$label)<option value="{{ $value }}" @selected(request('status')===$value)>{{ $label }}</option>@endforeach</select>
  <button class="button" type="submit">Filter</button>
</form>
@if($canEdit)@include('admin.partials.bulk-bar', ['endpoint' => route('admin.products.bulk-archive'), 'resource' => 'produk'])@endif
<div class="admin-table-scroll"><table class="admin-table"><thead><tr>
  @if($canEdit)<th class="admin-check"><input type="checkbox" data-bulk-all aria-label="Pilih semua produk di halaman ini"></th>@endif
  <th>Produk</th><th>Kategori</th><th>Harga retail</th><th>Harga jual</th><th>Stok</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
@forelse($products as $product)
<tr>
  @if($canEdit)<td class="admin-check"><input type="checkbox" data-bulk-item value="{{ $product->id }}" aria-label="Pilih {{ $product->name }}"></td>@endif
  <td><div class="admin-product-cell">@if($product->primary_image)<img class="admin-thumb" src="{{ $product->storefront_thumbnail }}" alt="" width="46" height="46" loading="lazy" decoding="async">@endif<div><strong>{{ $product->name }}</strong><small>{{ $product->variants->first()?->sku ?? $product->slug }} · {{ $product->brand?->name }}</small></div></div></td>
  <td>{{ $product->category?->name }}</td><td>{{ $product->starting_compare_at_price ? 'Rp'.number_format((float)$product->starting_compare_at_price,0,',','.') : '—' }}</td><td>{{ $product->variants->isEmpty() ? '—' : 'Rp'.number_format((float)$product->starting_price,0,',','.') }}</td><td>{{ $product->total_stock }}</td>
  <td><span class="admin-badge {{ $product->status->value === 'active' ? 'green' : '' }}">{{ ['active'=>'Aktif','draft'=>'Draft','inactive'=>'Nonaktif'][$product->status->value] }}</span></td>
  <td class="admin-actions"><a href="{{ route($canEdit ? 'admin.products.edit' : 'admin.products.show',$product) }}">{{ $canEdit ? 'Edit' : 'Lihat' }}</a>
    @if($canEdit && $product->status->value === 'inactive')
      <form method="post" action="{{ route('admin.products.restore', $product) }}" class="inline-delete" data-confirm="Pulihkan produk ini?" data-confirm-message="Produk akan kembali aktif dan tampil di katalog." data-confirm-label="Ya, Pulihkan">@csrf<button type="submit">Pulihkan</button></form>
      <form method="post" action="{{ route('admin.products.force-destroy', $product) }}" class="inline-delete" data-confirm="Hapus permanen produk ini?" data-confirm-message="Data akan dihapus dari database dan tidak bisa dikembalikan." data-confirm-label="Ya, Hapus Permanen">@csrf<button type="submit" class="text-danger">Hapus permanen</button></form>
    @elseif($canEdit)
      <form method="post" action="{{ route('admin.products.destroy',$product) }}" class="inline-delete" data-confirm="Arsipkan produk ini?" data-confirm-message="Produk tidak akan tampil lagi di katalog, tetapi histori transaksi tetap disimpan." data-confirm-label="Ya, Arsipkan">@csrf @method('delete')<button type="submit">Hapus</button></form>
    @endif
  </td>
</tr>
@empty<tr><td colspan="{{ $canEdit ? 8 : 7 }}" class="empty">Belum ada produk.</td></tr>@endforelse
</tbody></table></div>
@include('admin.partials.pagination',['records'=>$products])
</section><p class="admin-note">Stok dihitung dari seluruh varian yang tercatat di inventori global.</p>
@endsection
