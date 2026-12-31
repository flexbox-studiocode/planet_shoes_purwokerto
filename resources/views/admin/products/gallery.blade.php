@php
  $photos = $record->exists ? $record->images->where('is_active', true) : collect();
  $main = $photos->firstWhere('is_primary', true) ?? $photos->first();
@endphp
<section class="admin-form seller-section" id="product-photos" data-gallery>
  <div class="seller-variants-header">
    <h2>Foto produk</h2>
    <strong data-photo-count>{{ $photos->count() }} / 9</strong>
  </div>
  <div class="seller-photo-preview" data-product-image-previews>
    @foreach($photos as $image)
      <figure data-saved-photo="{{ $image->id }}" data-main="{{ $image->is($main) ? 'yes' : 'no' }}"
        data-hash="{{ $image->contentHash() }}" data-color="{{ $image->color }}">
        <img src="{{ app(\App\Services\ProductImageDelivery::class)->originalUrl($image) }}" alt="{{ $image->alt }}">
        <figcaption>{{ $image->is($main) ? 'Foto utama' : 'Foto '.$loop->iteration }}</figcaption>
      </figure>
    @endforeach
    <label class="seller-upload" data-upload-slot>
      <input form="product-form" type="file" name="images[]" aria-label="Tambah foto produk" accept="image/jpeg,image/png,image/webp" multiple data-product-images>
      <span aria-hidden="true">+</span> Tambah foto
    </label>
  </div>
  <div data-gallery-fields></div>
  <p class="seller-gallery-help">Pilih warna tiap foto. Gunakan “Umum” untuk foto semua warna.</p>
  <p data-image-feedback role="status"></p>
  <dialog class="seller-crop" aria-labelledby="crop-title">
    <h2 id="crop-title">Potong foto</h2>
    <p>Geser bingkai untuk memilih bagian yang ingin disimpan.</p>
    <div class="seller-crop-ratios" role="group" aria-label="Bentuk foto">
      <button type="button" data-crop-ratio="">Foto utuh</button>
      <button type="button" data-crop-ratio="1">Persegi</button>
      <button type="button" data-crop-ratio="0.8">Potret</button>
    </div>
    <div data-crop-frame tabindex="0" role="group" aria-label="Geser bingkai atau gunakan tombol panah">
      <img alt="" draggable="false">
      <span data-crop-selection></span>
    </div>
    <label>Zoom <input type="range" data-crop-zoom min="1" max="4" step="0.01" value="1"></label>
    <p role="alert"></p>
    <div class="seller-crop-actions">
      <button type="button" data-crop-reset>Atur ulang</button>
      <button type="button" data-crop-cancel>Batal</button>
      <button type="button" class="button primary" data-crop-save>Terapkan</button>
    </div>
  </dialog>
</section>
