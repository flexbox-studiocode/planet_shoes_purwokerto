@extends('admin.layout')
@section('title', 'Produk')
@section('content')
@php
$canManage = auth()->user()->canManage('manage-catalog');
$trash = request('status') === 'trash';
$canEdit = $canManage && !$trash;
$filterCount = collect(['category_id','brand_id','stock'])->filter(fn($key) => filled(request($key)))->count();
@endphp
<div class="seller-products">
<header class="seller-page-head">
  <h1>Produk</h1>
  @if($canEdit)
    <a class="button primary" href="{{ route('admin.products.create') }}">@if($drafts->containsStrict(null))Lanjutkan draf @else<span aria-hidden="true">+</span> Tambah produk @endif</a>
  @endif
</header>
@if(auth()->user()->isSuperAdmin())
<form method="get" class="seller-product-filters" aria-label="Filter cabang produk">
  @foreach(request()->except(['cabang','branch','page']) as $key=>$value)
    @if(is_string($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
  @endforeach
  <label><span>Cabang</span>
    <select name="cabang" onchange="this.form.submit()">
      <option value="all" @selected(request('cabang') === 'all' || (!request('cabang') && !request('branch') && empty($adminActiveBranchId)))>Semua Cabang</option>
      @foreach($branches as $branch)
        <option value="{{ $branch->slug }}" @selected(request('cabang') === $branch->slug || request('branch') === $branch->slug || (!request('cabang') && !request('branch') && (int)($adminActiveBranchId ?? 0) === (int)$branch->id))>{{ $branch->name }}</option>
      @endforeach
    </select>
  </label>
</form>
@endif
<section class="admin-list seller-product-list" data-bulk-scope data-bulk-endpoint="{{ route('admin.products.bulk-archive') }}" data-bulk-resource="produk">
<nav class="admin-tabs seller-tabs" aria-label="Status produk">
@foreach([''=>'Semua','active'=>'Ditampilkan','draft'=>'Draft','inactive'=>'Arsip'] as $value=>$label)
<a href="{{ route('admin.products.index',array_merge(request()->except(['page','status']),array_filter(['status'=>$value]))) }}" @if(request('status','')===$value) aria-current="page" @endif>{{ $label }} <span>{{ $value === '' ? $counts->sum() : ($counts[$value] ?? 0) }}</span></a>
@endforeach
@if($canManage)
  <a href="{{ route('admin.products.index', array_merge(request()->except('page'), ['status'=>'trash'])) }}" @if($trash) aria-current="page" @endif>Sampah <span>{{ $trashCount }}</span></a>
@endif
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
@endphp
<article class="seller-product-card">
  @if($canEdit)
    <label class="seller-card-check">
      <input type="checkbox" data-bulk-item value="{{ $product->id }}" aria-label="Pilih {{ $product->name }}">
    </label>
  @endif
  <div class="seller-card-media">
    @if($trash)<div class="seller-trash-photo">@else<a href="{{ $productUrl }}" aria-label="Lihat {{ $product->name }}">@endif
      @if($product->primary_image)
        <img src="{{ $product->storefront_thumbnail }}" alt="" width="240" height="240" loading="lazy" decoding="async">
      @else
        <span class="seller-card-no-photo">Tanpa foto</span>
      @endif
    @if($trash)</div>@else</a>@endif
    <span class="seller-card-status" data-status="{{ $product->status->value }}">@if($trash)Sebelumnya · @endif{{ ['active'=>'Ditampilkan','draft'=>'Draft','inactive'=>'Diarsipkan'][$product->status->value] }}</span>
  </div>
  <div class="seller-card-content">
    @if($description)<small>{{ $description }}</small>@endif
    @if($trash)<strong>{{ $product->name }}</strong>@else<a class="seller-product-name" href="{{ $productUrl }}"><strong>{{ $product->name }}</strong></a>@endif
    @if($canEdit && $drafts->contains($product->id))<a class="seller-draft-link" href="{{ $productUrl }}">Lanjutkan draf</a>@endif
    @if($activeVariants->isEmpty())
      <p class="seller-card-stock">{{ $product->variants->isEmpty() ? 'Belum ada variasi' : 'Semua variasi nonaktif' }}</p>
    @else
      <div class="seller-card-price">@include('admin.products.price', ['variant' => $activeVariants->sortBy('price')->first()])</div>
      <div class="seller-card-stock">
        <span class="{{ $stock === 0 ? 'seller-stock-warning' : '' }}">{{ $stock === 0 ? 'Stok habis' : 'Stok '.$stock }}</span>
        <span>{{ $activeVariants->count() }} variasi</span>
      </div>
    @endif
  </div>
  <footer>
    @include('admin.products.actions')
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
<td><div class="admin-product-cell">@if($product->primary_image)<img class="admin-thumb seller-thumb" src="{{ $product->storefront_thumbnail }}" alt="" width="64" height="64" loading="lazy" decoding="async">@else<span class="seller-product-placeholder">Tanpa foto</span>@endif<div>@if($trash)<strong>{{ $product->name }}</strong>@else<a class="seller-product-name" href="{{ route($canEdit ? 'admin.products.edit' : 'admin.products.show',$product) }}"><strong>{{ $product->name }}</strong></a>@endif<small>{{ collect([$product->brand?->name, $product->category?->name])->filter()->implode(' · ') }}</small><small>Kode: {{ $product->variants->first()?->sku ?? 'Belum ada varian' }}</small></div></div></td>
<td><strong>{{ $activeVariants->count() }} variasi aktif</strong><small>{{ $activeVariants->pluck('size')->unique()->filter()->take(5)->implode(', ') }}@if($activeVariants->pluck('size')->unique()->count()>5) …@endif</small></td>
<td>
  @if($activeVariants->isEmpty())
    <strong>—</strong>
  @else
    @include('admin.products.price', ['variant' => $activeVariants->sortBy('price')->first()])
    @if($activeVariants->min('price') !== $activeVariants->max('price'))<small>Harga mulai</small>@endif
  @endif
</td>
<td><strong class="{{ $stock <= 5 ? 'seller-stock-warning' : '' }}">{{ number_format($stock,0,',','.') }}</strong><small>{{ $stock === 0 ? 'Stok habis' : ($stock <= 5 ? 'Stok menipis' : 'Tersedia') }}</small></td>
<td>@if($trash)<small>Sebelumnya</small>@endif<span class="admin-badge" data-status="{{ $product->status->value }}">{{ ['active'=>'Ditampilkan','draft'=>'Draft','inactive'=>'Diarsipkan'][$product->status->value] }}</span></td>
<td>@include('admin.products.actions')</td></tr>
@empty<tr><td colspan="{{ $canEdit ? 7 : 6 }}"><div class="seller-empty"><h2>{{ request()->hasAny(['q','stock','brand_id','category_id','status']) ? 'Tidak ada produk yang sesuai' : 'Mulai isi etalase tokomu' }}</h2><p>{{ request()->hasAny(['q','stock','brand_id','category_id','status']) ? 'Ubah kata kunci atau reset filter untuk melihat produk lainnya.' : 'Tambahkan foto, informasi produk, harga, dan stok untuk mulai berjualan.' }}</p><a class="button" href="{{ route('admin.products.index') }}">Lihat semua produk</a>@if($canEdit)<a class="button primary" href="{{ route('admin.products.create') }}">Tambah produk</a>@endif</div></td></tr>@endforelse
</tbody></table></div>
@endif
@include('admin.partials.pagination',['records'=>$products])
</section>
</div>
@endsection
