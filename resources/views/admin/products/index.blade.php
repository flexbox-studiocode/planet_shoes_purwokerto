@extends('admin.layout')
@section('title', 'Produk Saya')
@section('content')
@php
$canEdit = auth()->user()->canManage('manage-catalog');
$filterCount = collect(['category_id','brand_id','stock'])->filter(fn($key) => filled(request($key)))->count();
@endphp
<div class="seller-products">
<header class="seller-page-head"><div><p class="seller-eyebrow">KATALOG TOKO</p><h1>Produk saya <span class="seller-total">{{ $counts->sum() }}</span></h1><p class="admin-description">Cari produk, lalu pilih Ubah untuk mengatur informasi, harga, dan stok.</p></div>@if($canEdit)<a class="button primary" href="{{ route('admin.products.create') }}"><span aria-hidden="true">＋</span> Tambah produk</a>@endif</header>
@if($soldOutCount > 0)<aside class="seller-stock-notice"><span><strong>{{ $soldOutCount }} produk tanpa stok.</strong><span class="seller-stock-help"> Periksa stok sebelum menampilkan produk di toko.</span></span><a href="{{ route('admin.products.index',['stock'=>'sold_out']) }}">Cek stok <span aria-hidden="true">↗</span></a></aside>@endif
<section class="admin-list seller-product-list" data-bulk-scope data-bulk-endpoint="{{ route('admin.products.bulk-archive') }}" data-bulk-resource="produk">
<nav class="admin-tabs seller-tabs" aria-label="Status produk">
@foreach([''=>'Semua produk','active'=>'Ditampilkan','draft'=>'Draft','inactive'=>'Diarsipkan'] as $value=>$label)
<a href="{{ route('admin.products.index',array_merge(request()->except(['page','status']),array_filter(['status'=>$value]))) }}" @if(request('status','')===$value) aria-current="page" @endif>{{ $label }} <span>{{ $value === '' ? $counts->sum() : ($counts[$value] ?? 0) }}</span></a>
@endforeach
</nav>
<form method="get" class="seller-product-filters" role="search" aria-label="Cari dan filter produk">
<input type="hidden" name="view" value="{{ request('view','grid') }}">
<input type="hidden" name="status" value="{{ request('status') }}">
<div class="seller-search-row"><label class="seller-product-search"><span>Cari produk</span><input name="q" type="search" value="{{ request('q') }}" placeholder="Ketik nama produk atau kode varian (SKU)" maxlength="255"></label><button class="button primary" type="submit">Cari</button></div>
<details class="seller-filter-panel" @if($filterCount || request('sort','newest') !== 'newest' || (int)request('per_page',20) !== 20) open @endif><summary>Filter &amp; urutan @if($filterCount)<span class="seller-filter-count">{{ $filterCount }} aktif</span>@endif</summary><div class="seller-filter-fields">
<label><span>Kategori</span><select name="category_id"><option value="">Semua kategori</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((string)request('category_id')===(string)$category->id)>{{ $category->name }}</option>@endforeach</select></label>
<label><span>Brand</span><select name="brand_id"><option value="">Semua brand</option>@foreach($brands as $brand)<option value="{{ $brand->id }}" @selected((string)request('brand_id')===(string)$brand->id)>{{ $brand->name }}</option>@endforeach</select></label>
<label><span>Ketersediaan</span><select name="stock"><option value="">Semua stok</option><option value="available" @selected(request('stock')==='available')>Stok tersedia</option><option value="low" @selected(request('stock')==='low')>Stok menipis (1–5)</option><option value="sold_out" @selected(request('stock')==='sold_out')>Stok habis</option></select></label>
<label><span>Urutkan</span><select name="sort"><option value="newest" @selected(request('sort','newest')==='newest')>Terbaru</option><option value="name" @selected(request('sort')==='name')>Nama A–Z</option></select></label><label><span>Per halaman</span><select name="per_page">@foreach([20,50,100] as $size)<option value="{{ $size }}" @selected((int)request('per_page',20)===$size)>{{ $size }} produk</option>@endforeach</select></label>
<div class="seller-filter-actions"><button class="button" type="submit">Terapkan filter</button><a href="{{ route('admin.products.index',request()->only(['view','status'])) }}">Hapus filter</a></div></div></details>
@if(filled(request('q')))<p class="seller-search-context">Hasil pencarian: <strong>“{{ request('q') }}”</strong> <a href="{{ route('admin.products.index',request()->except(['q','page'])) }}">Hapus pencarian</a></p>@endif
</form>
@if($canEdit)@include('admin.partials.bulk-bar', ['endpoint' => route('admin.products.bulk-archive'), 'resource' => 'produk'])@endif
<div class="seller-view-bar"><div><strong>{{ $products->total() }} produk{{ request()->hasAny(['q','stock','brand_id','category_id']) ? ' ditemukan' : '' }}</strong><span>{{ ['active'=>'Produk yang terlihat oleh pembeli','draft'=>'Disimpan, belum tampil di toko','inactive'=>'Disimpan di arsip, tidak tampil di toko'][request('status')] ?? 'Kelola semua produk toko di sini' }}</span></div><nav aria-label="Tampilan daftar produk"><a class="button" href="{{ route('admin.products.index',array_merge(request()->except('view'),['view'=>'grid'])) }}" @if(request('view','grid')!=='table') aria-current="page" @endif>Kartu</a><a class="button" href="{{ route('admin.products.index',array_merge(request()->except('view'),['view'=>'table'])) }}" @if(request('view')==='table') aria-current="page" @endif>Tabel</a></nav></div>
@if(request('view','grid')!=='table')
@if($canEdit)<label class="seller-card-select-all"><input type="checkbox" data-bulk-all> Pilih semua produk di halaman ini</label>@endif
<div class="seller-product-grid">
@forelse($products as $product)
@php
 $stock = (int)$product->variants->where('is_active',true)->sum(fn($v) => $v->inventory?->quantity_on_hand ?? 0);
@endphp
<article class="seller-product-card"><div class="seller-card-media">@if($canEdit)<input type="checkbox" data-bulk-item value="{{ $product->id }}" aria-label="Pilih {{ $product->name }}">@endif<a href="{{ route($canEdit ? 'admin.products.edit' : 'admin.products.show',$product) }}" aria-label="Lihat {{ $product->name }}">@if($product->primary_image)<img src="{{ $product->storefront_thumbnail }}" alt="" width="240" height="240" loading="lazy" decoding="async">@else<span class="seller-card-no-photo" aria-hidden="true">▧</span>@endif</a><span class="seller-card-status">{{ ['active'=>'Ditampilkan','draft'=>'Draft','inactive'=>'Diarsipkan'][$product->status->value] }}</span></div><div class="seller-card-content"><small>{{ $product->brand?->name ?? 'Tanpa brand' }} · {{ $product->category?->name ?? 'Tanpa kategori' }}</small><a class="seller-product-name" href="{{ route($canEdit ? 'admin.products.edit' : 'admin.products.show',$product) }}"><strong>{{ $product->name }}</strong></a><p class="seller-card-price">{{ $product->variants->isEmpty() ? 'Harga belum diisi' : 'Rp'.number_format((float)$product->starting_price,0,',','.') }}</p><div class="seller-card-stock"><span>Stok <strong class="{{ $stock <= 5 ? 'seller-stock-warning' : '' }}">{{ $stock }}</strong></span><span>{{ $product->variants->count() }} variasi</span></div></div><footer><a aria-label="{{ $canEdit ? 'Ubah produk '.$product->name : 'Lihat produk '.$product->name }}" href="{{ route($canEdit ? 'admin.products.edit' : 'admin.products.show',$product) }}">{{ $canEdit ? 'Ubah' : 'Lihat' }}</a>@if($canEdit && $product->status->value!=='inactive')<form method="post" action="{{ route('admin.products.destroy',$product) }}" data-confirm="Arsipkan produk ini?" data-confirm-message="Produk tidak tampil di katalog. Riwayat transaksi tetap tersimpan." data-confirm-label="Ya, Arsipkan">@csrf @method('delete')<button type="submit">Arsipkan</button></form>@elseif($canEdit)<form method="post" action="{{ route('admin.products.restore',$product) }}" data-confirm="Pulihkan produk ini?" data-confirm-message="Produk akan kembali aktif dan tampil di katalog." data-confirm-label="Ya, Pulihkan">@csrf<button type="submit">Pulihkan</button></form>@endif</footer></article>
@empty<div class="seller-empty"><h2>Tidak ada produk untuk ditampilkan</h2><p>Coba ubah filter atau tambahkan produk baru.</p><a class="button" href="{{ route('admin.products.index') }}">Reset filter</a>@if($canEdit)<a class="button primary" href="{{ route('admin.products.create') }}">Tambah produk</a>@endif</div>@endforelse
</div>
@else
<div class="admin-table-scroll" tabindex="0" role="region" aria-label="Tabel produk, dapat digeser ke samping"><table class="admin-table seller-products-table"><thead><tr>
@if($canEdit)<th class="admin-check"><input type="checkbox" data-bulk-all aria-label="Pilih semua produk di halaman ini"></th>@endif
<th>Nama produk</th><th>Variasi</th><th>Harga jual</th><th>Stok tersedia</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
@forelse($products as $product)
@php
  $stock = (int)$product->variants->where('is_active',true)->sum(fn($v) => $v->inventory?->quantity_on_hand ?? 0);
@endphp
<tr>
@if($canEdit)<td class="admin-check"><input type="checkbox" data-bulk-item value="{{ $product->id }}" aria-label="Pilih {{ $product->name }}"></td>@endif
<td><div class="admin-product-cell">@if($product->primary_image)<img class="admin-thumb seller-thumb" src="{{ $product->storefront_thumbnail }}" alt="" width="64" height="64" loading="lazy" decoding="async">@else<span class="seller-product-placeholder" aria-hidden="true">▧</span>@endif<div><a class="seller-product-name" href="{{ route($canEdit ? 'admin.products.edit' : 'admin.products.show',$product) }}"><strong>{{ $product->name }}</strong></a><small>{{ $product->brand?->name ?? 'Tanpa brand' }} · {{ $product->category?->name ?? 'Tanpa kategori' }}</small><small>Kode: {{ $product->variants->first()?->sku ?? 'Belum ada varian' }}</small></div></div></td>
<td><strong>{{ $product->variants->count() }} variasi</strong><small>{{ $product->variants->pluck('size')->unique()->filter()->take(5)->implode(', ') ?: 'Tambahkan ukuran' }}@if($product->variants->pluck('size')->unique()->count()>5) …@endif</small></td>
<td><strong>{{ $product->variants->isEmpty() ? 'Belum diatur' : 'Rp'.number_format((float)$product->starting_price,0,',','.') }}</strong>@if($product->variants->count()>1)<small>Harga mulai</small>@endif @if($product->starting_compare_at_price)<small><s>Rp{{ number_format((float)$product->starting_compare_at_price,0,',','.') }}</s></small>@endif</td>
<td><strong class="{{ $stock <= 5 ? 'seller-stock-warning' : '' }}">{{ number_format($stock,0,',','.') }}</strong><small>{{ $stock === 0 ? 'Stok habis' : ($stock <= 5 ? 'Stok menipis' : 'Tersedia') }}</small></td>
<td><span class="admin-badge {{ $product->status->value === 'active' ? 'green' : '' }}">{{ ['active'=>'Ditampilkan','draft'=>'Draft','inactive'=>'Diarsipkan'][$product->status->value] }}</span></td>
<td class="admin-actions"><a class="seller-edit-link" href="{{ route($canEdit ? 'admin.products.edit' : 'admin.products.show',$product) }}">{{ $canEdit ? 'Ubah produk' : 'Lihat produk' }}</a>
@if($canEdit && $product->status->value === 'inactive')
<form method="post" action="{{ route('admin.products.restore', $product) }}" class="inline-delete" data-confirm="Pulihkan produk ini?" data-confirm-message="Produk akan kembali aktif dan tampil di katalog." data-confirm-label="Ya, Pulihkan">@csrf<button type="submit">Pulihkan</button></form>
<details class="seller-danger-menu"><summary>Lainnya</summary><form method="post" action="{{ route('admin.products.force-destroy', $product) }}" data-confirm="Hapus permanen produk ini?" data-confirm-message="Data akan dihapus dari database dan tidak bisa dikembalikan." data-confirm-label="Ya, Hapus Permanen">@csrf<button type="submit" class="text-danger">Hapus permanen</button></form></details>
@elseif($canEdit)
<form method="post" action="{{ route('admin.products.destroy',$product) }}" class="inline-delete" data-confirm="Arsipkan produk ini?" data-confirm-message="Produk tidak tampil di katalog. Riwayat transaksi tetap tersimpan." data-confirm-label="Ya, Arsipkan">@csrf @method('delete')<button type="submit">Arsipkan</button></form>
@endif</td></tr>
@empty<tr><td colspan="{{ $canEdit ? 7 : 6 }}"><div class="seller-empty"><span aria-hidden="true">▧</span><h2>{{ request()->hasAny(['q','stock','brand_id','category_id','status']) ? 'Tidak ada produk yang sesuai' : 'Mulai isi etalase tokomu' }}</h2><p>{{ request()->hasAny(['q','stock','brand_id','category_id','status']) ? 'Ubah kata kunci atau reset filter untuk melihat produk lainnya.' : 'Tambahkan foto, informasi produk, harga, dan stok untuk mulai berjualan.' }}</p><a class="button" href="{{ route('admin.products.index') }}">Reset filter</a>@if($canEdit)<a class="button primary" href="{{ route('admin.products.create') }}">Tambah produk</a>@endif</div></td></tr>@endforelse
</tbody></table></div>
@endif
@include('admin.partials.pagination',['records'=>$products])
</section><p class="admin-note">Stok tersedia adalah jumlah stok dari seluruh variasi yang aktif. Pengubahan stok tetap tercatat pada riwayat inventori.</p>
</div>
@endsection
