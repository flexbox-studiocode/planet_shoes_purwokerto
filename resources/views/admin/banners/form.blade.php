@extends('admin.layout')
@section('title', $banner->exists ? 'Ubah Banner' : 'Tambah Banner')
@section('content')
<h1>{{ $banner->exists ? 'Ubah banner' : 'Tambah banner' }}</h1>
<form method="post" enctype="multipart/form-data" action="{{ $banner->exists ? route('admin.banners.update', $banner) : route('admin.banners.store') }}" class="admin-form">
  @csrf
  @if($banner->exists) @method('put') @endif
  <label>Judul <input name="title" value="{{ old('title', $banner->title) }}" required maxlength="255"></label>
  <label>Subjudul <input name="subtitle" value="{{ old('subtitle', $banner->subtitle) }}" maxlength="255"></label>
  <label>Jenis tujuan
    <select name="destination_type" required>
      @foreach(['home'=>'Beranda','catalog'=>'Katalog','category'=>'Kategori','brand'=>'Brand','product'=>'Produk','branch'=>'Cabang','about'=>'Tentang','contact'=>'Kontak','event'=>'Event','external'=>'URL eksternal'] as $value => $label)
        <option value="{{ $value }}" @selected(old('destination_type', $banner->destination_type ?? 'home') === $value)>{{ $label }}</option>
      @endforeach
    </select>
  </label>
  <label>ID tujuan <input type="number" name="destination_id" value="{{ old('destination_id', $banner->destination_id) }}" min="1" placeholder="Untuk kategori, brand, produk, event"></label>
  <label>URL eksternal <input name="destination_url" value="{{ old('destination_url', $banner->link_url) }}" maxlength="2048" placeholder="https://contoh.com"></label>
  <label>Gambar <input type="file" name="image" accept="image/jpeg,image/png,image/webp" @required(!$banner->exists)></label>
  @if($banner->exists)<img src="{{ asset('storage/'.$banner->image_path) }}" alt="" width="240" loading="lazy" decoding="async">@endif
  <div class="admin-grid">
    <label>Mulai <input type="datetime-local" name="starts_at" value="{{ old('starts_at', $banner->starts_at?->format('Y-m-d\TH:i')) }}"></label>
    <label>Berakhir <input type="datetime-local" name="ends_at" value="{{ old('ends_at', $banner->ends_at?->format('Y-m-d\TH:i')) }}"></label>
    <label>Urutan <input type="number" name="sort_order" value="{{ old('sort_order', $banner->sort_order) }}" min="0"></label>
  </div>
  <input type="hidden" name="is_active" value="0">
  <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $banner->is_active ?? true))> Aktif</label>
  <button class="button dark" type="submit">Simpan banner</button>
</form>
@endsection