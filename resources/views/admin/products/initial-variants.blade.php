<section class="admin-form seller-section" id="product-photos">
  <div class="seller-section-heading"><span>02</span><div><h2>Foto produk</h2><p>Pilih hingga 9 foto. Foto pertama menjadi foto utama.</p></div></div>
  <label class="seller-upload">＋ Tambah foto produk<input form="product-form" type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple data-product-images><small>JPG, PNG, atau WebP · maksimal 2 MB per foto</small></label>
  <div class="seller-photo-preview" data-product-image-previews></div><p data-image-feedback role="status"></p>
</section>
<section class="admin-form seller-section" id="product-variants">
  <div class="seller-section-heading"><span>03</span><div><h2>Variasi, harga &amp; stok</h2><p>Isi satu baris untuk setiap ukuran atau warna. Tidak ada ukuran? Tulis One Size.</p></div></div>
  <details class="seller-variation-builder"><summary>Punya banyak ukuran atau warna? Buat sekaligus</summary><div class="admin-grid"><label>Warna<input type="text" data-variant-colors placeholder="Hitam, Putih"><small>Pisahkan dengan koma. Boleh dikosongkan.</small></label><label>Ukuran<input type="text" data-variant-sizes placeholder="39, 40, 41, 42"><small>Contoh pakaian: S, M, L. Tanpa ukuran: One Size.</small></label></div><button class="button" type="button" data-build-variants>Buat daftar variasi</button></details><p data-variant-feedback role="status" class="seller-variant-feedback"></p>
  <details class="seller-bulk-disclosure"><summary>Samakan harga atau stok untuk semua variasi</summary><div class="seller-bulk-values"><div><strong>Isi sekaligus</strong><small>Isi harga dan stok untuk semua baris.</small></div><label>Harga jual (Rp)<input type="number" min="0" max="999999999" step="1" data-bulk-price placeholder="350000"></label><label>Stok per variasi<input type="number" min="0" max="1000000" step="1" data-bulk-stock placeholder="10"></label><button class="button" type="button" data-apply-variants>Terapkan</button></div></details>
  <div class="admin-table-scroll" tabindex="0" role="region" aria-label="Daftar variasi produk, dapat digeser ke samping"><table class="admin-table seller-variant-table"><thead><tr><th>Warna</th><th>Ukuran *</th><th>Harga jual (Rp) *</th><th>Stok *</th><th>Kode varian (opsional)</th><th></th></tr></thead><tbody data-initial-variants>
  @php
    $initialRows = old('variants');
    $initialRows = is_array($initialRows) ? array_values(array_filter($initialRows, 'is_array')) : [];
    if (!$initialRows) $initialRows = [['color'=>'','size'=>'','price'=>'','quantity'=>0,'sku'=>'']];
  @endphp
  @foreach($initialRows as $index=>$variant)
    <tr>
    @foreach(['color'=>'Warna','size'=>'Ukuran','price'=>'Harga','quantity'=>'Stok','sku'=>'Kode varian'] as $key=>$label)
      <td data-label="{{ ['color'=>'Warna','size'=>'Ukuran *','price'=>'Harga jual (Rp) *','quantity'=>'Stok (pcs) *','sku'=>'Kode varian (opsional)'][$key] }}"><input form="product-form" name="variants[{{ $index }}][{{ $key }}]" value="{{ $variant[$key] ?? '' }}" aria-label="{{ $label }} variasi {{ $index+1 }}" @if(in_array($key,['price','quantity'])) type="number" min="0" max="{{ $key==='price' ? 999999999 : 1000000 }}" step="1" @else type="text" maxlength="{{ $key==='sku' ? 100 : 32 }}" @endif @if(in_array($key,['size','price','quantity'])) required @endif @if($key==='sku') placeholder="Otomatis" @endif @if($key==='size') placeholder="40 / One Size" @endif></td>
    @endforeach
    <td><button type="button" class="text-button" data-remove-variant aria-label="Hapus baris variasi {{ $index+1 }}">×</button></td></tr>
  @endforeach
  </tbody></table></div>
  <button class="button seller-add-row" type="button" data-add-variant>＋ Tambah baris variasi</button>
  <p class="admin-note">Kode varian (SKU) membedakan setiap ukuran/warna. Kosongkan agar dibuat otomatis. Maksimal 100 variasi.</p>
</section>
