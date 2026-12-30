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
  <p class="seller-gallery-help">Pilih warna pada tiap foto agar pembeli melihat foto yang sesuai. Untuk foto semua warna, pilih “Umum”.</p>
  <p data-image-feedback role="status"></p>
</section>
