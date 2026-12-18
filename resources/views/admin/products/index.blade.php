@extends('admin.layout')
@section('title', 'Produk')
@section('content')
@php($canEdit = auth()->user()->canManage('manage-catalog'))
<div class="admin-title-row"><div><h1>Produk</h1><p class="admin-description">Kelola informasi katalog, harga, kategori, dan status tampil.</p></div>@if($canEdit)<a class="button primary" href="{{ route('admin.products.create') }}">Tambah produk</a>@endif</div>
<section class="admin-list">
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
<div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Produk</th><th>Kategori</th><th>Harga retail</th><th>Harga jual</th><th>Stok</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
@forelse($products as $product)
<tr>
  <td><div class="admin-product-cell">@if($product->primary_image)<img class="admin-thumb" src="{{ asset('storage/'.$product->primary_image) }}" alt="">@endif<div><strong>{{ $product->name }}</strong><small>{{ $product->variants->first()?->sku ?? $product->slug }} · {{ $product->brand?->name }}</small></div></div></td>
  <td>{{ $product->category?->name }}</td><td>{{ $product->starting_compare_at_price ? 'Rp'.number_format((float)$product->starting_compare_at_price,0,',','.') : '—' }}</td><td>{{ $product->variants->isEmpty() ? '—' : 'Rp'.number_format((float)$product->starting_price,0,',','.') }}</td><td>{{ $product->total_stock }}</td>
  <td><span class="admin-badge {{ $product->status->value === 'active' ? 'green' : '' }}">{{ ['active'=>'Aktif','draft'=>'Draft','inactive'=>'Nonaktif'][$product->status->value] }}</span></td>
  <td><a href="{{ route($canEdit ? 'admin.products.edit' : 'admin.products.show',$product) }}">{{ $canEdit ? 'Edit' : 'Lihat' }}</a></td>
</tr>
@empty<tr><td colspan="7" class="empty">Belum ada produk.</td></tr>@endforelse
</tbody></table></div>
@include('admin.partials.pagination',['records'=>$products])
</section><p class="admin-note">Stok dihitung dari seluruh varian yang tercatat di inventori global.</p>
@endsection
