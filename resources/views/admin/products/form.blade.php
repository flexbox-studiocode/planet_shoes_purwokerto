@extends('admin.layout')

@section('content')
<div class="admin-title-row">
  <h1>{{ $record->exists ? 'Ubah' : 'Tambah' }} {{ $title }}</h1>
  <a class="button" href="{{ route('admin.products.index') }}">Kembali ke produk</a>
</div>

@if(session('success'))<p class="admin-flash" role="status">{{ session('success') }}</p>@endif

<form method="post" action="{{ $record->exists ? route('admin.products.update', $record) : route('admin.products.store') }}" class="admin-form">
  @csrf
  @if($record->exists) @method('put') @endif
  <div class="admin-grid">
    <div class="admin-field">
      <label for="name">Nama produk</label>
      <input id="name" name="name" value="{{ old('name', $record->name) }}" required maxlength="255">
      @error('name')<p class="form-error" role="alert">{{ $message }}</p>@enderror
    </div>
    <div class="admin-field">
      <label for="slug">Slug</label>
      <input id="slug" name="slug" value="{{ old('slug', $record->slug) }}" maxlength="255">
      @error('slug')<p class="form-error" role="alert">{{ $message }}</p>@enderror
    </div>
    <div class="admin-field">
      <label for="category_id">Kategori</label>
      <select id="category_id" name="category_id" required>
        <option value="">— Pilih kategori —</option>
        @foreach($categories as $category)
          <option value="{{ $category->id }}" @selected((int) old('category_id', $record->category_id) === $category->id)>{{ $category->name }}</option>
        @endforeach
      </select>
      @error('category_id')<p class="form-error" role="alert">{{ $message }}</p>@enderror
    </div>
    <div class="admin-field">
      <label for="brand_id">Brand</label>
      <select id="brand_id" name="brand_id">
        <option value="">— Tanpa brand —</option>
        @foreach($brands as $brand)
          <option value="{{ $brand->id }}" @selected((int) old('brand_id', $record->brand_id) === $brand->id)>{{ $brand->name }}</option>
        @endforeach
      </select>
      @error('brand_id')<p class="form-error" role="alert">{{ $message }}</p>@enderror
    </div>
    <div class="admin-field">
      <label for="status">Status</label>
      <select id="status" name="status">
        @foreach(['draft' => 'Draft', 'active' => 'Aktif', 'inactive' => 'Nonaktif'] as $value => $label)
          <option value="{{ $value }}" @selected(old('status', $record->status?->value) === $value)>{{ $label }}</option>
        @endforeach
      </select>
      @error('status')<p class="form-error" role="alert">{{ $message }}</p>@enderror
    </div>
    <div class="admin-field">
      <input type="hidden" name="is_featured" value="0">
      <label class="check"><input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $record->is_featured))> Tampilkan sebagai unggulan</label>
    </div>
  </div>
  <div class="admin-field">
    <label for="description">Deskripsi</label>
    <textarea id="description" name="description" rows="6">{{ old('description', $record->description) }}</textarea>
    @error('description')<p class="form-error" role="alert">{{ $message }}</p>@enderror
  </div>
  <div class="admin-grid">
    <div class="admin-field"><label for="meta_title">Meta title</label><input id="meta_title" name="meta_title" value="{{ old('meta_title', $record->meta_title) }}"></div>
    <div class="admin-field"><label for="meta_description">Meta description</label><input id="meta_description" name="meta_description" value="{{ old('meta_description', $record->meta_description) }}"></div>
  </div>
  <button class="button dark" type="submit">Simpan produk</button>
</form>

@if($record->exists)
<section class="admin-section">
  <h2>Varian</h2>
  @if($record->variants->isEmpty())
    <p class="empty">Belum ada varian. Tambahkan minimal satu varian agar produk bisa dijual.</p>
  @else
  <div class="admin-table-scroll">
  <table class="admin-table">
    <thead><tr><th>SKU</th><th>Ukuran</th><th>Warna</th><th>Harga</th><th>Stok</th><th>Aksi</th></tr></thead>
    <tbody>
    @foreach($record->variants as $variant)
      <tr>
        <td><strong>{{ $variant->sku }}</strong><br><small>{{ $variant->is_active ? 'Aktif' : 'Nonaktif' }}</small></td>
        <td>{{ $variant->size }}</td>
        <td>{{ $variant->color ?: '—' }}</td>
        <td>Rp {{ number_format((float) $variant->price, 0, ',', '.') }}</td>
        <td>{{ $variant->inventory?->quantity_on_hand ?? 0 }}</td>
        <td>
          <details>
            <summary>Ubah</summary>
            <form method="post" action="{{ route('admin.products.variants.update', [$record, $variant]) }}" class="admin-variant-form">
              @csrf @method('put')
              <label>SKU <input name="sku" value="{{ $variant->sku }}" required maxlength="100"></label>
              <label>Ukuran <input name="size" value="{{ $variant->size }}" required maxlength="32"></label>
              <label>Warna <input name="color" value="{{ $variant->color }}" maxlength="32"></label>
              <label>Harga <input name="price" type="number" step="0.01" min="0" value="{{ $variant->price }}" required></label>
              <label>Harga pembanding <input name="compare_at_price" type="number" step="0.01" min="0" value="{{ $variant->compare_at_price }}"></label>
              <input type="hidden" name="is_active" value="0">
              <label class="check"><input type="checkbox" name="is_active" value="1" @checked($variant->is_active)> Aktif</label>
              <button class="button" type="submit">Simpan varian</button>
            </form>
          </details>
          <form method="post" action="{{ route('admin.products.variants.destroy', [$record, $variant]) }}" onsubmit="return confirm('Nonaktifkan varian ini?')">
            @csrf @method('delete')
            <button class="text-button" type="submit">Nonaktifkan</button>
          </form>
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>
  </div>
  @endif

  <h3>Tambah varian</h3>
  <form method="post" action="{{ route('admin.products.variants.store', $record) }}" class="admin-form inline">
    @csrf
    <label>SKU <input name="sku" required maxlength="100"></label>
    <label>Ukuran <input name="size" required maxlength="32"></label>
    <label>Warna <input name="color" maxlength="32"></label>
    <label>Harga <input name="price" type="number" step="0.01" min="0" required></label>
    <label>Harga pembanding <input name="compare_at_price" type="number" step="0.01" min="0"></label>
    <label>Stok awal <input name="quantity" type="number" min="0" value="0" required></label>
    <input type="hidden" name="is_active" value="1">
    <button class="button" type="submit">Tambah varian</button>
  </form>
</section>

<section class="admin-section">
  <h2>Gambar</h2>
  @if($record->images->isEmpty())
    <p class="empty">Belum ada gambar.</p>
  @else
  <div class="admin-images">
    @foreach($record->images as $image)
      <figure>
        <img src="{{ asset('storage/'.$image->path) }}" alt="{{ $image->alt }}" width="120">
        <figcaption>
          <form method="post" action="{{ route('admin.products.images.destroy', [$record, $image]) }}" onsubmit="return confirm('Hapus gambar ini?')">
            @csrf @method('delete')
            <button class="text-button" type="submit">Hapus</button>
          </form>
        </figcaption>
      </figure>
    @endforeach
  </div>
  @endif
  <form method="post" action="{{ route('admin.products.images.store', $record) }}" enctype="multipart/form-data" class="admin-form inline">
    @csrf
    <label>Gambar <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label>
    <label>Alt <input name="alt" maxlength="255"></label>
    <label class="check"><input type="checkbox" name="is_primary" value="1"> Gambar utama</label>
    <button class="button" type="submit">Unggah</button>
  </form>
  <p class="muted">Format JPG/PNG/WebP, maksimal 2 MB. Disimpan pada disk <code>public</code>.</p>
</section>
@endif
@endsection
