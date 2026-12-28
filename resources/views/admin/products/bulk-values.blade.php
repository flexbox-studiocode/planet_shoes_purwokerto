<div class="seller-bulk-values" data-bulk-variants>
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
  <button class="button primary" type="button" data-apply-variants>Terapkan ke semua</button>
  <div class="seller-bulk-result">
    <p role="status" data-bulk-message>Isi harga, stok, atau keduanya. Kolom kosong tidak diubah.</p>
    <button type="button" class="text-button" data-undo-variants hidden>Urungkan</button>
  </div>
</div>
