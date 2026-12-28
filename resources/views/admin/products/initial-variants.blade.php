<section class="admin-form seller-section" id="product-photos">
  <div class="seller-section-heading"><span>02</span><div><h2>Foto produk</h2><p>Pilih hingga 9 foto. Foto pertama menjadi foto utama.</p></div></div>
  <label class="seller-upload">＋ Tambah foto produk<input form="product-form" type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple data-product-images><small>JPG, PNG, atau WebP · maksimal 2 MB per foto</small></label>
  <div class="seller-photo-preview" data-product-image-previews></div><p data-image-feedback role="status"></p>
</section>
<section class="admin-form seller-section" id="product-variants">
  <div class="seller-variants-header">
    <h2>Variasi, harga &amp; stok</h2>
    <dl class="seller-variant-totals" data-variant-totals>
      <div><dt>Harga jual</dt><dd data-price-range></dd></div>
      <div><dt>Total stok</dt><dd data-stock-total></dd></div>
    </dl>
  </div>
  <details class="seller-variation-builder">
    <summary>Tambah banyak ukuran sekaligus</summary>
    <div class="admin-grid">
      <label>Ukuran<input type="text" data-variant-sizes placeholder="39, 40, 41, 42"></label>
      <label>Warna (opsional)<input type="text" data-variant-colors placeholder="Hitam, Putih"></label>
    </div>
    <p>Pisahkan dengan koma. Misalnya, 4 ukuran dan 2 warna menghasilkan 8 variasi.</p>
    <button class="button" type="button" data-build-variants>Buat daftar variasi</button>
  </details>
  <p data-variant-feedback role="status" class="seller-variant-feedback"></p>
  @include('admin.products.bulk-values')
  <div class="admin-table-scroll" tabindex="0" role="region" aria-label="Daftar variasi produk"><table class="admin-table seller-variant-table"><thead><tr><th>Ukuran *</th><th>Warna</th><th>Harga jual (Rp) *</th><th>Stok *</th><th>SKU (opsional)</th><th></th></tr></thead><tbody data-initial-variants>
  @php
    $initialRows = old('variants');
    $initialRows = is_array($initialRows) ? array_values(array_filter($initialRows, 'is_array')) : [];
    if (!$initialRows) $initialRows = [['color'=>'','size'=>'','price'=>'','quantity'=>0,'sku'=>'']];
  @endphp
  @foreach($initialRows as $index=>$variant)
    <tr>
    @foreach(['size'=>'Ukuran','color'=>'Warna','price'=>'Harga','quantity'=>'Stok','sku'=>'Kode varian'] as $key=>$label)
      <td data-label="{{ ['color'=>'Warna','size'=>'Ukuran *','price'=>'Harga jual (Rp) *','quantity'=>'Stok (pcs) *','sku'=>'Kode varian (opsional)'][$key] }}"><input form="product-form" name="variants[{{ $index }}][{{ $key }}]" value="{{ $variant[$key] ?? '' }}" aria-label="{{ $label }} variasi {{ $index+1 }}" @if(in_array($key,['price','quantity'])) type="number" min="0" max="{{ $key==='price' ? 999999999 : 1000000 }}" step="1" @else type="text" maxlength="{{ $key==='sku' ? 100 : 32 }}" @endif @if(in_array($key,['size','price','quantity'])) required @endif @if($key==='sku') placeholder="Otomatis" @endif @if($key==='size') placeholder="40 / One Size" @endif></td>
    @endforeach
    <td><button type="button" class="text-button" data-remove-variant aria-label="Hapus baris variasi {{ $index+1 }}">×</button></td></tr>
  @endforeach
  </tbody></table></div>
  <button class="button seller-add-row" type="button" data-add-variant>＋ Tambah satu variasi</button>
</section>
