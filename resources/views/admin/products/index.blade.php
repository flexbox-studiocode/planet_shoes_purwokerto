@extends('admin.layout')
@section('title', 'Produk')
@section('content')
@php
$canEdit = auth()->user()->canManage('manage-catalog');
$filterCount = collect(['category_id','brand_id','stock'])->filter(fn($key) => filled(request($key)))->count();
@endphp
<div class="seller-products">
<header class="seller-page-head">
  <h1>Produk</h1>
  @if($canEdit)
    <a class="button primary" href="{{ route('admin.products.create') }}"><span aria-hidden="true">+</span> Tambah produk</a>
  @endif
</header>
<section class="admin-list seller-product-list" data-bulk-scope data-bulk-endpoint="{{ route('admin.products.bulk-archive') }}" data-bulk-resource="produk">
<nav class="admin-tabs seller-tabs" aria-label="Status produk">
@foreach([''=>'Semua','active'=>'Ditampilkan','draft'=>'Draft','inactive'=>'Arsip'] as $value=>$label)
<a href="{{ route('admin.products.index',array_merge(request()->except(['page','status']),array_filter(['status'=>$value]))) }}" @if(request('status','')===$value) aria-current="page" @endif>{{ $label }} <span>{{ $value === '' ? $counts->sum() : ($counts[$value] ?? 0) }}</span></a>
@endforeach
</nav>
<form method="get" class="seller-product-filters" role="search" aria-label="Cari dan filter produk">
<input type="hidden" name="view" value="{{ request('view','grid') }}">
<input type="hidden" name="status" value="{{ request('status') }}">
<div class="seller-search-row">
  <input name="q" type="search" value="{{ request('q') }}" aria-label="Cari produk" placeholder="Nama atau SKU" maxlength="255">
  <button class="button" type="submit">Cari</button>
</div>
<details class="seller-filter-panel" @if(request()->filled('category_id') || request()->filled('brand_id') || ($filterCount && request('stock') !== 'sold_out') || request('sort','newest') !== 'newest' || (int)request('per_page',20) !== 20) open @endif><summary>Filter @if($filterCount)<span class="seller-filter-count">{{ $filterCount }}</span>@endif</summary><div class="seller-filter-fields">
<label><span>Kategori</span><select name="category_id"><option value="">Semua</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((string)request('category_id')===(string)$category->id)>{{ $category->name }}</option>@endforeach</select></label>
<label><span>Brand</span><select name="brand_id"><option value="">Semua</option>@foreach($brands as $brand)<option value="{{ $brand->id }}" @selected((string)request('brand_id')===(string)$brand->id)>{{ $brand->name }}</option>@endforeach</select></label>
<label><span>Stok</span><select name="stock"><option value="">Semua</option><option value="available" @selected(request('stock')==='available')>Tersedia</option><option value="low" @selected(request('stock')==='low')>Menipis (1–5)</option><option value="sold_out" @selected(request('stock')==='sold_out')>Habis</option></select></label>
<label><span>Urutkan</span><select name="sort"><option value="newest" @selected(request('sort','newest')==='newest')>Terbaru</option><option value="name" @selected(request('sort')==='name')>Nama A–Z</option></select></label><label><span>Per halaman</span><select name="per_page">@foreach([20,50,100] as $size)<option value="{{ $size }}" @selected((int)request('per_page',20)===$size)>{{ $size }} produk</option>@endforeach</select></label>
<div class="seller-filter-actions"><button class="button" type="submit">Terapkan filter</button><a href="{{ route('admin.products.index',request()->only(['view','status','q'])) }}">Hapus filter</a></div></div></details>
<nav aria-label="Tampilan daftar produk"><a class="button" href="{{ route('admin.products.index',array_merge(request()->except('view'),['view'=>'grid'])) }}" @if(request('view','grid')!=='table') aria-current="page" @endif>Kartu</a><a class="button" href="{{ route('admin.products.index',array_merge(request()->except('view'),['view'=>'table'])) }}" @if(request('view')==='table') aria-current="page" @endif>Tabel</a></nav>
@if(filled(request('q')))<p class="seller-search-context"><strong>{{ $products->total() }} hasil</strong> untuk “{{ request('q') }}” <a href="{{ route('admin.products.index',request()->except(['q','page'])) }}">Hapus pencarian</a></p>
@elseif($filterCount)
  <p class="seller-search-context">{{ $products->total() }} produk ditemukan @if(request('stock')==='sold_out') · Stok habis <a href="{{ route('admin.products.index', request()->except(['stock','page'])) }}">Hapus filter</a>@endif</p>
@endif
</form>
@if($canEdit)@include('admin.partials.bulk-bar', ['endpoint' => route('admin.products.bulk-archive'), 'resource' => 'produk'])@endif
@if(request('view','grid')!=='table')
<div class="seller-list-tools">
@if($canEdit && $products->isNotEmpty())<label class="seller-card-select-all"><input type="checkbox" data-bulk-all aria-label="Pilih semua produk di halaman ini"> Pilih semua</label>@endif
@if($soldOutCount > 0)
  <a class="seller-stock-link" href="{{ route('admin.products.index', array_merge(request()->except('page'), ['stock'=>'sold_out'])) }}"
    @if(request('stock')==='sold_out') aria-current="page" @endif>Stok habis ({{ $soldOutCount }})</a>
@endif
</div>
<div class="seller-product-grid">
@forelse($products as $product)
@php
  $activeVariants = $product->variants->where('is_active', true);
  $stock = (int)$activeVariants->sum(fn($v) => $v->inventory?->quantity_on_hand ?? 0);
  $productUrl = route($canEdit ? 'admin.products.edit' : 'admin.products.show', $product);
  $description = collect([$product->brand?->name, $product->category?->name])->filter()->implode(' · ');
  $archived = $product->status->value === 'inactive';
@endphp
<article class="seller-product-card">
  <div class="seller-card-media">
    @if($canEdit)
      <input type="checkbox" data-bulk-item value="{{ $product->id }}" aria-label="Pilih {{ $product->name }}">
    @endif
    <a href="{{ $productUrl }}" aria-label="Lihat {{ $product->name }}">
      @if($product->primary_image)
        <img src="{{ $product->storefront_thumbnail }}" alt="" width="240" height="240" loading="lazy" decoding="async">
      @else
        <span class="seller-card-no-photo">Tanpa foto</span>
      @endif
    </a>
    <span class="seller-card-status">{{ ['active'=>'Ditampilkan','draft'=>'Draft','inactive'=>'Diarsipkan'][$product->status->value] }}</span>
  </div>
  <div class="seller-card-content">
    @if($description)<small>{{ $description }}</small>@endif
    <a class="seller-product-name" href="{{ $productUrl }}"><strong>{{ $product->name }}</strong></a>
    @if($activeVariants->isEmpty())
      <p class="seller-card-stock">{{ $product->variants->isEmpty() ? 'Belum ada variasi' : 'Semua variasi nonaktif' }}</p>
    @else
      <p class="seller-card-price">Rp{{ number_format((float)$activeVariants->min('price'),0,',','.') }}</p>
      <div class="seller-card-stock">
        <span class="{{ $stock === 0 ? 'seller-stock-warning' : '' }}">{{ $stock === 0 ? 'Stok habis' : 'Stok '.$stock }}</span>
        <span>{{ $activeVariants->count() }} variasi</span>
      </div>
    @endif
  </div>
  <footer>
    <a aria-label="{{ $canEdit ? 'Ubah produk '.$product->name : 'Lihat produk '.$product->name }}" href="{{ $productUrl }}">
      {{ $canEdit ? 'Ubah' : 'Lihat' }}
    </a>
    @if($canEdit)
      <form method="post" action="{{ route($archived ? 'admin.products.restore' : 'admin.products.destroy', $product) }}"
        data-confirm="{{ $archived ? 'Pulihkan produk ini?' : 'Arsipkan produk ini?' }}"
        data-confirm-message="{{ $archived ? 'Produk akan kembali aktif dan tampil di katalog.' : 'Produk tidak tampil di katalog. Riwayat transaksi tetap tersimpan.' }}"
        data-confirm-label="{{ $archived ? 'Ya, Pulihkan' : 'Ya, Arsipkan' }}">
        @csrf
        @unless($archived) @method('delete') @endunless
        <button type="submit">{{ $archived ? 'Pulihkan' : 'Arsipkan' }}</button>
      </form>
    @endif
  </footer>
</article>
@empty<div class="seller-empty"><h2>Tidak ada produk untuk ditampilkan</h2><p>Coba ubah filter atau tambahkan produk baru.</p><a class="button" href="{{ route('admin.products.index') }}">Lihat semua produk</a>@if($canEdit)<a class="button primary" href="{{ route('admin.products.create') }}">Tambah produk</a>@endif</div>@endforelse
</div>
@else
<div class="admin-table-scroll" tabindex="0" role="region" aria-label="Tabel produk, dapat digeser ke samping"><table class="admin-table seller-products-table"><thead><tr>
@if($canEdit)<th class="admin-check"><input type="checkbox" data-bulk-all aria-label="Pilih semua produk di halaman ini"></th>@endif
<th>Nama produk</th><th>Variasi</th><th>Harga jual</th><th>Stok tersedia</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
@forelse($products as $product)
@php
  $activeVariants = $product->variants->where('is_active', true);
  $stock = (int)$activeVariants->sum(fn($v) => $v->inventory?->quantity_on_hand ?? 0);
@endphp
<tr>
@if($canEdit)<td class="admin-check"><input type="checkbox" data-bulk-item value="{{ $product->id }}" aria-label="Pilih {{ $product->name }}"></td>@endif
<td><div class="admin-product-cell">@if($product->primary_image)<img class="admin-thumb seller-thumb" src="{{ $product->storefront_thumbnail }}" alt="" width="64" height="64" loading="lazy" decoding="async">@else<span class="seller-product-placeholder">Tanpa foto</span>@endif<div><a class="seller-product-name" href="{{ route($canEdit ? 'admin.products.edit' : 'admin.products.show',$product) }}"><strong>{{ $product->name }}</strong></a><small>{{ collect([$product->brand?->name, $product->category?->name])->filter()->implode(' · ') }}</small><small>Kode: {{ $product->variants->first()?->sku ?? 'Belum ada varian' }}</small></div></div></td>
<td><strong>{{ $activeVariants->count() }} variasi aktif</strong><small>{{ $activeVariants->pluck('size')->unique()->filter()->take(5)->implode(', ') }}@if($activeVariants->pluck('size')->unique()->count()>5) …@endif</small></td>
<td>
  @if($activeVariants->isEmpty())
    <strong>—</strong>
  @else
    @php $lowest = $activeVariants->sortBy('price')->first(); @endphp
    <strong>Rp{{ number_format((float)$lowest->price,0,',','.') }}</strong>
    @if($activeVariants->min('price') !== $activeVariants->max('price'))<small>Harga mulai</small>@endif
    @if($lowest->compare_at_price > $lowest->price)<small><s>Rp{{ number_format((float)$lowest->compare_at_price,0,',','.') }}</s></small>@endif
  @endif
</td>
<td><strong class="{{ $stock <= 5 ? 'seller-stock-warning' : '' }}">{{ number_format($stock,0,',','.') }}</strong><small>{{ $stock === 0 ? 'Stok habis' : ($stock <= 5 ? 'Stok menipis' : 'Tersedia') }}</small></td>
<td><span class="admin-badge {{ $product->status->value === 'active' ? 'green' : '' }}">{{ ['active'=>'Ditampilkan','draft'=>'Draft','inactive'=>'Diarsipkan'][$product->status->value] }}</span></td>
<td class="admin-actions"><a class="seller-edit-link" href="{{ route($canEdit ? 'admin.products.edit' : 'admin.products.show',$product) }}">{{ $canEdit ? 'Ubah produk' : 'Lihat produk' }}</a>
@if($canEdit && $product->status->value === 'inactive')
<form method="post" action="{{ route('admin.products.restore', $product) }}" class="inline-delete" data-confirm="Pulihkan produk ini?" data-confirm-message="Produk akan kembali aktif dan tampil di katalog." data-confirm-label="Ya, Pulihkan">@csrf<button type="submit">Pulihkan</button></form>
<details class="seller-danger-menu"><summary>Lainnya</summary><form method="post" action="{{ route('admin.products.force-destroy', $product) }}" data-confirm="Hapus permanen produk ini?" data-confirm-message="Data akan dihapus dari database dan tidak bisa dikembalikan." data-confirm-label="Ya, Hapus Permanen">@csrf<button type="submit" class="text-danger">Hapus permanen</button></form></details>
@elseif($canEdit)
<form method="post" action="{{ route('admin.products.destroy',$product) }}" class="inline-delete" data-confirm="Arsipkan produk ini?" data-confirm-message="Produk tidak tampil di katalog. Riwayat transaksi tetap tersimpan." data-confirm-label="Ya, Arsipkan">@csrf @method('delete')<button type="submit">Arsipkan</button></form>
@endif</td></tr>
@empty<tr><td colspan="{{ $canEdit ? 7 : 6 }}"><div class="seller-empty"><h2>{{ request()->hasAny(['q','stock','brand_id','category_id','status']) ? 'Tidak ada produk yang sesuai' : 'Mulai isi etalase tokomu' }}</h2><p>{{ request()->hasAny(['q','stock','brand_id','category_id','status']) ? 'Ubah kata kunci atau reset filter untuk melihat produk lainnya.' : 'Tambahkan foto, informasi produk, harga, dan stok untuk mulai berjualan.' }}</p><a class="button" href="{{ route('admin.products.index') }}">Lihat semua produk</a>@if($canEdit)<a class="button primary" href="{{ route('admin.products.create') }}">Tambah produk</a>@endif</div></td></tr>@endforelse
</tbody></table></div>
@endif
@include('admin.partials.pagination',['records'=>$products])
</section>
</div>
@endsection
