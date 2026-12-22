@extends('admin.layout')
@section('title', $record->exists ? 'Edit produk' : 'Tambah produk')
@section('content')
<h1>{{ $record->exists ? 'Edit produk' : 'Tambah produk' }}</h1>
<p class="admin-description">{{ $record->exists ? $record->name.' · '.$record->slug : 'Lengkapi informasi katalog.' }}</p>
<form id="product-form" method="post" action="{{ $record->exists ? route('admin.products.update',$record) : route('admin.products.store') }}">@csrf @if($record->exists) @method('put') @endif</form>
<div class="admin-columns">
<div>
<section class="admin-form">
  <h2>Informasi produk</h2>
  <label>Nama produk · Indonesia<input form="product-form" name="name" value="{{ old('name',$record->name) }}" maxlength="255" required></label>
  <label>Slug<input form="product-form" name="slug" value="{{ old('slug',$record->slug) }}" maxlength="255"></label>
  <div class="admin-grid">
  <label>Brand<select form="product-form" name="brand_id"><option value="">Tanpa brand</option>@foreach($brands as $brand)<option value="{{ $brand->id }}" @selected((int)old('brand_id',$record->brand_id)===$brand->id)>{{ $brand->name }}@if(!$brand->is_active) (nonaktif)@endif</option>@endforeach</select></label>
  <label>Kategori<select form="product-form" name="category_id" required><option value="">Pilih kategori</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((int)old('category_id',$record->category_id)===$category->id)>{{ $category->parent_id ? '— ' . $category->name : $category->name }}@if(!$category->is_active) (nonaktif)@endif</option>@endforeach</select></label>
  </div>
  <label>Deskripsi · Indonesia<textarea form="product-form" name="description" rows="6">{{ old('description',$record->description) }}</textarea></label>
  <p class="muted">Kolom terjemahan produk belum tersedia pada skema.</p>
  <details><summary>Metadata SEO</summary><div class="admin-grid"><label>Meta title<input form="product-form" name="meta_title" value="{{ old('meta_title',$record->meta_title) }}"></label><label>Meta description<input form="product-form" name="meta_description" value="{{ old('meta_description',$record->meta_description) }}"></label></div></details>
  <label for="sort_order" class="admin-field"><span class="admin-label">Urutan</span>
    <input id="sort_order" form="product-form" name="sort_order" type="number" min="0" max="9999" value="{{ old('sort_order', $record->sort_order ?? 0) }}" step="any">
  </label>
</section>
@if($record->exists)
<section class="admin-panel">
  <h2>Harga</h2>
  @if($record->variants->isNotEmpty())
  <dl class="admin-totals"><div><dt>Harga retail mulai</dt><dd>{{ $record->starting_compare_at_price ? 'Rp'.number_format((float)$record->starting_compare_at_price,0,',','.') : '—' }}</dd></div><div><dt>Harga jual mulai</dt><dd>Rp{{ number_format((float)$record->starting_price,0,',','.') }}</dd></div></dl>
  @else<p class="muted">Tambahkan varian untuk menentukan harga jual.</p>@endif
  <p class="admin-note">Harga, stok, dan warna dikelola per SKU di bawah.</p>
</section>
<section class="admin-panel"><h2>Stok per ukuran &amp; varian</h2>
  <div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>SKU</th><th>Ukuran</th><th>Stok</th><th>Aksi</th></tr></thead><tbody>
  @forelse($record->variants as $variant)
  <tr><td><strong>{{ $variant->sku }}</strong><small>{{ $variant->color ?? '—' }} · {{ $variant->is_active ? 'Aktif' : 'Nonaktif' }}</small></td><td>{{ $variant->size }}</td><td>{{ $variant->inventory?->quantity_on_hand ?? 0 }}<br><a href="{{ route('admin.inventory.adjust.form',$variant) }}">Sesuaikan</a></td><td>
  <details><summary>Ubah varian</summary><form method="post" action="{{ route('admin.products.variants.update',[$record,$variant]) }}" class="admin-variant-form">@csrf @method('put')
      <label>SKU<input name="sku" value="{{ $variant->sku }}" required maxlength="100"></label><label>Ukuran<input name="size" value="{{ $variant->size }}" required maxlength="32"></label><label>Warna<input name="color" value="{{ $variant->color }}"></label>
      @include('admin.partials.rupiah-field', ['name' => 'price', 'label' => 'Harga jual', 'value' => $variant->price, 'required' => true, 'id' => 'variant-price-'.$variant->id])
      @include('admin.partials.rupiah-field', ['name' => 'compare_at_price', 'label' => 'Harga retail', 'value' => $variant->compare_at_price, 'id' => 'variant-retail-'.$variant->id])
      <input type="hidden" name="is_active" value="0"><label class="check"><input type="checkbox" name="is_active" value="1" @checked($variant->is_active)> Aktif</label><button class="button primary">Simpan varian</button>
  </form></details>
  @if($variant->is_active)<form method="post" action="{{ route('admin.products.variants.destroy',[$record,$variant]) }}" data-confirm="Nonaktifkan varian ini?" data-confirm-message="Varian tidak bisa dibeli pelanggan, tetapi histori stok tetap disimpan." data-confirm-label="Ya, Nonaktifkan">@csrf @method('delete')<button class="text-button">Nonaktifkan</button></form>@endif
  </td></tr>
  @empty<tr><td colspan="4" class="empty">Belum ada varian.</td></tr>@endforelse
  </tbody></table></div>
  <details class="admin-add-variant"><summary>Tambah varian</summary>
  <form method="post" action="{{ route('admin.products.variants.store',$record) }}" class="admin-form">@csrf
    <div class="admin-grid"><label>SKU<input name="sku" required maxlength="100"></label><label>Ukuran<input name="size" required maxlength="32"></label><label>Warna<input name="color"></label>
      @include('admin.partials.rupiah-field', ['name' => 'price', 'label' => 'Harga jual', 'required' => true])
      @include('admin.partials.rupiah-field', ['name' => 'compare_at_price', 'label' => 'Harga retail'])
      <label>Stok awal<input type="number" name="quantity" min="0" value="0" required></label></div>
    <input type="hidden" name="is_active" value="1"><button class="button primary">Tambah varian</button>
  </form></details>
</section>
@endif
</div>
<div>
<section class="admin-form"><h2>Publikasi</h2>
  <label>Status<select form="product-form" name="status">@foreach(['draft'=>'Draft','active'=>'Aktif','inactive'=>'Nonaktif'] as $value=>$label)<option value="{{ $value }}" @selected(old('status',$record->status?->value)===$value)>{{ $label }}</option>@endforeach</select></label>
  <input form="product-form" type="hidden" name="is_featured" value="0"><label class="check"><input form="product-form" type="checkbox" name="is_featured" value="1" @checked(old('is_featured',$record->is_featured))> Tampilkan di produk unggulan</label>
  @if($record->exists && $record->status?->value !== 'inactive')<form method="post" action="{{ route('admin.products.destroy',$record) }}" data-confirm="Arsipkan produk ini?" data-confirm-message="Produk tidak akan tampil lagi di katalog, tetapi histori transaksi tetap disimpan." data-confirm-label="Ya, Arsipkan">@csrf @method('delete')<button class="text-button" type="submit">Arsipkan produk</button></form>@endif
</section>
@if($record->exists)
<section class="admin-panel"><h2>Foto produk</h2>
<div class="admin-images">@forelse($record->images->where('is_active', true) as $image)<figure><img src="{{ app(\App\Services\ProductImageDelivery::class)->originalUrl($image) }}" alt="{{ $image->alt }}" width="94" height="94" loading="lazy" decoding="async"><figcaption><form method="post" action="{{ route('admin.products.images.destroy',[$record,$image]) }}" data-confirm="Arsipkan gambar ini?" data-confirm-message="File gambar tetap tersimpan untuk audit." data-confirm-label="Ya, Arsipkan">@csrf @method('delete')<button class="text-button">Arsipkan foto</button></form></figcaption></figure>@empty<p class="muted">Belum ada foto produk.</p>@endforelse</div>
<form method="post" action="{{ route('admin.products.images.store',$record) }}" enctype="multipart/form-data" class="admin-form">@csrf
  <label>Tambah foto JPG / PNG / WebP<input name="image" type="file" accept="image/jpeg,image/png,image/webp" required></label>
  <label>Alt foto<input name="alt" maxlength="255"></label><label class="check"><input type="checkbox" name="is_primary" value="1"> Foto utama</label><button class="button">Unggah</button>
</form><p class="muted">Maksimal 2 MB per foto.</p></section>
@endif
</div>
</div>
<div class="admin-form-actions"><a class="button" href="{{ route('admin.products.index') }}">Batal</a><button class="button primary" type="submit" form="product-form">Simpan perubahan</button></div>
@endsection
