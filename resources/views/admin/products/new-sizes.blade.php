<div class="seller-pending-sizes" data-pending-sizes>
  <h3>Ukuran baru <small>Belum disimpan</small></h3>
  <div class="admin-table-scroll"><table class="admin-table seller-variant-table"><thead><tr><th>Ukuran</th><th class="seller-hidden-color">Warna</th><th>Harga normal</th><th>Harga jual</th><th>Stok</th><th>SKU</th><th></th></tr></thead><tbody data-initial-variants>
  @foreach(is_array(old('variants')) ? old('variants') : [] as $index => $variant)
    @if(is_array($variant))<tr data-initial-row>
    @foreach(['size','color','compare_at_price','price','quantity','sku'] as $key)
      <td><input form="product-form" name="variants[{{ $index }}][{{ $key }}]" value="{{ $variant[$key] ?? '' }}"></td>
    @endforeach
    </tr>@endif
  @endforeach
  </tbody></table></div>
</div>
<details class="seller-size-builder" open>
  <summary>Tambah warna &amp; ukuran</summary>
  <p>Pilih satu warna, lalu masukkan semua ukuran untuk warna tersebut.</p>
  <div class="seller-size-builder-fields">
    <label>Warna<input data-size-builder-color name="builder_color" form="product-form" aria-label="Warna untuk ukuran baru" maxlength="32"></label>
    <label>Ukuran<input data-size-builder-sizes name="builder_sizes" form="product-form" aria-label="Ukuran yang ditambahkan" placeholder="Contoh: 40, 41, 42" maxlength="1200" autocomplete="off"><small>Pisahkan dengan koma. Bisa juga S, M, L atau One Size.</small></label>
    <div class="seller-size-presets" aria-label="Pilih ukuran sepatu">@foreach(range(36,46) as $size)<button type="button" data-size-preset="{{ $size }}" aria-pressed="false">{{ $size }}</button>@endforeach</div>
    <label>Harga jual per ukuran<span class="seller-amount"><span aria-hidden="true">Rp</span><input data-size-builder-price name="builder_price" form="product-form" inputmode="numeric" aria-label="Harga jual ukuran baru" placeholder="350.000"></span></label>
    <label>Stok awal per ukuran<input data-size-builder-stock name="builder_stock" form="product-form" type="number" min="0" max="1000000" step="1" value="0" aria-label="Stok awal setiap ukuran"></label>
  </div>
  <p data-size-builder-preview aria-live="polite">Contoh: Hitam dengan ukuran 40, 41, 42 menjadi 3 pilihan pada produk ini.</p>
  <button type="button" class="button" data-add-size-group>Tambahkan ukuran ke daftar</button>
  <p class="seller-variant-feedback" data-variant-feedback role="status"></p>
  <small>Periksa daftar di atas, lalu klik tombol simpan produk di bawah. Harga dan stok tiap ukuran masih bisa diubah.</small>
</details>
