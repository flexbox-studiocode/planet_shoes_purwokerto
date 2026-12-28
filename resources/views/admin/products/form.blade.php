@extends('admin.layout')
@section('title', $record->exists ? 'Edit produk' : 'Tambah produk')
@section('content')
<div class="seller-editor" data-product-editor><header class="seller-page-head"><div><a class="seller-back" href="{{ route('admin.products.index') }}">← Produk</a><h1>{{ $record->exists ? 'Ubah produk' : 'Tambah produk' }}</h1><p class="admin-description">Kolom bertanda * wajib diisi.</p></div><span class="seller-editor-status">{{ $record->exists ? $record->name : 'Belum disimpan' }}</span></header>
<form id="product-form" method="post" enctype="multipart/form-data" action="{{ $record->exists ? route('admin.products.update',$record) : route('admin.products.store') }}">@csrf @if($record->exists) @method('put') @endif</form>
<nav class="seller-section-nav" aria-label="Bagian formulir produk">
  <a href="#product-information">Informasi</a>
  <a href="#product-photos">Foto</a>
  <a href="#product-variants">Harga &amp; stok</a>
  <a href="#product-publication">Publikasi</a>
</nav>
<div class="admin-columns">
<div>
<section class="admin-form seller-section" id="product-information"><div class="seller-section-heading"><span>01</span><div><h2>Informasi produk</h2></div></div>
  <label>Nama produk *<input form="product-form" data-product-name name="name" value="{{ old('name',$record->name) }}" maxlength="255" required placeholder="Contoh: Sepatu Running Ortuseight Hyperdrive 3.0"><small data-product-name-count></small></label>
  <div class="admin-grid">
  <label>Brand<select form="product-form" name="brand_id"><option value="">Tanpa brand</option>@foreach($brands as $brand)<option value="{{ $brand->id }}" @selected((int)old('brand_id',$record->brand_id)===$brand->id)>{{ $brand->name }}@if(!$brand->is_active) (nonaktif)@endif</option>@endforeach</select></label>
  <label>Kategori *<select form="product-form" name="category_id" required><option value="">Pilih kategori</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((int)old('category_id',$record->category_id)===$category->id)>{{ $category->parent_id ? '— ' . $category->name : $category->name }}@if(!$category->is_active) (nonaktif)@endif</option>@endforeach</select></label>
  </div>
  <label>Deskripsi produk<textarea form="product-form" name="description" rows="7" maxlength="20000" placeholder="Jelaskan bahan, keunggulan, panduan ukuran, dan isi paket.">{{ old('description',$record->description) }}</textarea></label>

  <details class="seller-advanced"><summary>Pengaturan tambahan</summary><p class="admin-note">Tautan produk, hasil pencarian Google, dan urutan di katalog.</p><label>Alamat produk (otomatis jika kosong)<input form="product-form" name="slug" value="{{ old('slug',$record->slug) }}" maxlength="255"></label>  <div class="admin-grid"><label>Judul pencarian<input form="product-form" name="meta_title" value="{{ old('meta_title',$record->meta_title) }}"></label><label>Deskripsi pencarian<input form="product-form" name="meta_description" value="{{ old('meta_description',$record->meta_description) }}"></label></div>
  <label for="sort_order" class="admin-field"><span class="admin-label">Urutan</span>
    <input id="sort_order" form="product-form" name="sort_order" type="number" min="0" max="9999" value="{{ old('sort_order', $record->sort_order ?? 0) }}" step="1">
  </label>
</details>
</section>
@if($record->exists)
<section class="admin-panel seller-section" id="product-photos"><div class="seller-section-heading"><span>02</span><div><h2>Foto produk</h2><p>Foto utama tampil di katalog.</p></div></div>
<div class="admin-images">@forelse($record->images->where('is_active', true) as $image)<figure><img src="{{ app(\App\Services\ProductImageDelivery::class)->originalUrl($image) }}" alt="{{ $image->alt }}" width="94" height="94" loading="lazy" decoding="async"><figcaption><form method="post" action="{{ route('admin.products.images.destroy',[$record,$image]) }}" data-confirm="Arsipkan gambar ini?" data-confirm-message="File gambar tetap tersimpan untuk audit." data-confirm-label="Ya, Arsipkan">@csrf @method('delete')<button class="text-button">Arsipkan foto</button></form></figcaption></figure>@empty<p class="muted">Belum ada foto produk.</p>@endforelse</div>
<form method="post" action="{{ route('admin.products.images.store',$record) }}" enctype="multipart/form-data" class="admin-form">@csrf
  <label>Tambah foto JPG / PNG / WebP<input name="image" type="file" accept="image/jpeg,image/png,image/webp" required></label>
  <details class="seller-advanced"><summary>Keterangan foto</summary><label>Teks alternatif foto<input name="alt" maxlength="255"></label></details><label class="check"><input type="checkbox" name="is_primary" value="1"> Foto utama</label><button class="button">Unggah foto</button><small class="seller-action-note">Foto langsung tersimpan.</small>
</form><p class="muted">Maksimal 2 MB per foto.</p></section>
@endif
@if(!$record->exists)@include('admin.products.initial-variants')@endif
@if($record->exists)
<section class="admin-panel seller-section" id="product-variants">
  <div class="seller-variants-header">
    <h2>Variasi, harga &amp; stok</h2>
    <dl class="seller-variant-totals" data-variant-totals>
      <div><dt>Harga jual</dt><dd data-price-range></dd></div>
      <div><dt>Total stok</dt><dd data-stock-total></dd></div>
    </dl>
  </div>
  @if($record->variants->where('is_active', true)->count() > 1)
    @include('admin.products.bulk-values')
  @endif
  <div class="admin-table-scroll" tabindex="0" role="region" aria-label="Tabel variasi produk"><table class="admin-table seller-edit-variants"><thead><tr><th>Ukuran</th><th>Warna / SKU</th><th>Harga jual (Rp)</th><th>Stok (pcs)</th><th></th></tr></thead><tbody>
  @forelse($record->variants as $variant)
  <tr class="seller-existing-variant" @if($variant->is_active) data-active-variant @endif>
    <td data-label="Ukuran"><strong class="seller-size">{{ $variant->size }}</strong></td>
    <td data-label="Warna / SKU">
      {{ $variant->color ?: 'Tanpa warna' }}
      <small>{{ $variant->sku }} @unless($variant->is_active) · Nonaktif @endunless</small>
    </td>
    <td data-label="Harga jual (Rp)">
      <input class="seller-inline-number" form="product-form" type="number" min="0" max="999999999" step="1"
        value="{{ old('variant_updates.'.$variant->id.'.price',$variant->price) }}"
        data-variant-update="price" data-variant-id="{{ $variant->id }}" data-original="{{ $variant->price }}"
        aria-label="Harga jual varian {{ $variant->sku }}" required>
    </td>
    <td data-label="Stok (pcs)">
      @php
        $currentStock = $variant->inventory?->quantity_on_hand ?? 0;
        $originalStock = old('variant_updates.'.$variant->id.'.original_quantity', $currentStock);
      @endphp
      @if(auth()->user()->canManage('manage-inventory'))
        <input class="seller-inline-number" form="product-form" type="number" min="0" max="1000000" step="1"
          value="{{ old('variant_updates.'.$variant->id.'.quantity', $currentStock) }}"
          data-variant-update="quantity" data-variant-id="{{ $variant->id }}" data-original="{{ $currentStock }}"
          aria-label="Stok varian {{ $variant->sku }}" required>
        <input form="product-form" type="hidden" data-original-stock value="{{ $originalStock }}">
        @if((int) $originalStock !== $currentStock)
          <small>Stok terbaru {{ $currentStock }}. Muat ulang sebelum mengubah stok.</small>
        @endif
      @else
        <span data-stock-value="{{ $currentStock }}">{{ $currentStock }}</span>
      @endif
    </td>
    <td data-label="Pengaturan variasi">
  <details class="seller-variant-detail"><summary>Detail</summary><form method="post" action="{{ route('admin.products.variants.update',[$record,$variant]) }}" class="admin-variant-form">@csrf @method('put')
      <label>Kode varian (SKU)<input name="sku" value="{{ $variant->sku }}" required maxlength="100"></label><label>Ukuran<input name="size" value="{{ $variant->size }}" required maxlength="32"></label><label>Warna<input name="color" value="{{ $variant->color }}"></label>
      @include('admin.partials.rupiah-field', ['name' => 'price', 'label' => 'Harga jual', 'value' => $variant->price, 'required' => true, 'id' => 'variant-price-'.$variant->id])
      @include('admin.partials.rupiah-field', ['name' => 'compare_at_price', 'label' => 'Harga retail', 'value' => $variant->compare_at_price, 'id' => 'variant-retail-'.$variant->id])
      <input type="hidden" name="is_active" value="0"><label class="check"><input type="checkbox" name="is_active" value="1" @checked($variant->is_active)> Aktif</label><button class="button primary">Simpan variasi</button>
  </form>
  @if($variant->is_active)<form method="post" action="{{ route('admin.products.variants.destroy',[$record,$variant]) }}" data-confirm="Nonaktifkan varian ini?" data-confirm-message="Varian tidak bisa dibeli pelanggan, tetapi histori stok tetap disimpan." data-confirm-label="Ya, Nonaktifkan">@csrf @method('delete')<button class="text-button">Nonaktifkan</button></form>@endif
  </details></td></tr>
  @empty<tr><td colspan="5" class="empty">Belum ada varian.</td></tr>@endforelse
  </tbody></table></div>
  <details class="admin-add-variant"><summary>Tambah variasi</summary>
  <form method="post" action="{{ route('admin.products.variants.store',$record) }}" class="admin-form">@csrf
    <div class="admin-grid"><label>Kode varian (SKU)<input name="sku" required maxlength="100"></label><label>Ukuran<input name="size" required maxlength="32"></label><label>Warna<input name="color"></label>
      @include('admin.partials.rupiah-field', ['name' => 'price', 'label' => 'Harga jual', 'required' => true])
      @include('admin.partials.rupiah-field', ['name' => 'compare_at_price', 'label' => 'Harga retail'])
      <label>Stok awal<input type="number" name="quantity" min="0" value="0" required></label></div>
    <input type="hidden" name="is_active" value="1"><button class="button primary">Simpan variasi</button><p class="admin-note">Variasi langsung tersimpan.</p>
  </form></details>
</section>
@endif
</div>
<div class="seller-editor-sidebar" tabindex="0" role="region" aria-label="Pratinjau dan publikasi produk">
<section class="admin-form seller-publication seller-section" id="product-publication"><div class="seller-section-heading"><span>04</span><div><h2>Publikasi</h2></div></div>
  <label>Status<select data-product-status form="product-form" name="status">@foreach(['draft'=>'Draft','active'=>'Tampilkan di toko','inactive'=>'Diarsipkan'] as $value=>$label)<option value="{{ $value }}" @selected(old('status',$record->status?->value)===$value)>{{ $label }}</option>@endforeach</select></label><p class="seller-publication-hint" data-publication-hint>Draft tersimpan di admin dan belum terlihat oleh pembeli.</p>
  <input form="product-form" type="hidden" name="is_featured" value="0"><label class="check"><input form="product-form" type="checkbox" name="is_featured" value="1" @checked(old('is_featured',$record->is_featured))> Tampilkan di produk unggulan</label>
@if($record->exists && $record->status?->value !== 'inactive')<details class="seller-advanced seller-archive"><summary>Arsipkan produk</summary><p class="admin-note">Sembunyikan produk dari toko tanpa menghapus riwayat.</p><form method="post" action="{{ route('admin.products.destroy',$record) }}" data-confirm="Arsipkan produk ini?" data-confirm-message="Produk tidak akan tampil lagi di katalog, tetapi histori transaksi tetap disimpan." data-confirm-label="Ya, Arsipkan">@csrf @method('delete')<button class="text-button" type="submit">Arsipkan produk</button></form>
</details>@endif
</section><details class="seller-preview-disclosure"><summary>Pratinjau produk</summary><section class="seller-product-preview" aria-label="Pratinjau produk"><div class="seller-preview-media"><img data-preview-image data-saved-image="{{ $record->exists && $record->primary_image ? $record->storefront_thumbnail : '' }}" @if($record->exists && $record->primary_image) src="{{ $record->storefront_thumbnail }}" @else hidden @endif alt="Pratinjau foto produk"><div data-preview-image-empty @if($record->exists && $record->primary_image) hidden @endif><p>Belum ada foto</p></div></div><div class="seller-preview-copy"><strong data-preview-name>{{ old('name',$record->name) ?: 'Nama produk' }}</strong><p data-preview-price>Harga belum diisi</p><small data-preview-options>Isi variasi untuk melihat pilihan produk.</small></div></section></details>

</div>
</div>
<div class="admin-form-actions seller-editor-actions">
  <p data-save-summary role="status"></p>
  <a class="button" href="{{ route('admin.products.index') }}">Batal</a>
  <button class="button primary" data-save-product type="submit" form="product-form">Simpan produk</button>
</div>
</div>
@endsection
