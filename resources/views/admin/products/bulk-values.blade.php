<div class="seller-bulk-values" data-bulk-variants hidden>
  <div class="seller-bulk-heading">
    <strong>Atur sekaligus</strong>
    <span data-bulk-scope-label></span>
  </div>
  <label>Harga normal
    <span class="seller-amount"><span aria-hidden="true">Rp</span>
      <input type="text" inputmode="numeric" placeholder="400.000" data-bulk-normal>
    </span>
  </label>
  <label>Harga jual
    <span class="seller-amount"><span aria-hidden="true">Rp</span>
      <input type="text" inputmode="numeric" placeholder="350.000" data-bulk-price>
    </span>
  </label>
  @if(!$record->exists || auth()->user()->canManage('manage-inventory'))
    <label>Stok per variasi
      <input type="number" min="0" max="1000000" step="1" data-bulk-stock placeholder="10">
    </label>
  @endif
  <button class="button" type="button" data-apply-variants>Terapkan ke semua</button>
  <div class="seller-bulk-result">
    <p role="status" data-bulk-message>Hanya kolom yang diisi akan berubah.</p>
    <button type="button" class="text-button" data-undo-variants hidden>Urungkan</button>
  </div>
</div>
