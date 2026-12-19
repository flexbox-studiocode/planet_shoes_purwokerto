<section class="account-panel" data-account-panel="alamat" aria-labelledby="heading-alamat" @if ($initialSection !== 'alamat') hidden @endif>
  <header class="account-panel-header">
    <h1 id="heading-alamat">Alamat tersimpan</h1>
    <p>Kelola alamat agar pengiriman pesananmu lebih mudah.</p>
  </header>

  <div class="account-address-list" data-address-list></div>

  <form class="account-card" data-address-form data-backend-contract="customer-addresses" novalidate>
    <div class="account-card-header">
      <h2 data-address-form-title>Tambah alamat baru</h2>
      <p data-address-form-subtitle>Simpan alamat lain untuk pengiriman berikutnya.</p>
    </div>

    <input type="hidden" name="address_id" value="">

    <div class="account-card-fields account-card-fields-compact">
      <div class="account-input-row">
        <div class="account-input-group">
          <label for="addr-label">Label alamat</label>
          <input id="addr-label" name="label" type="text" placeholder="Contoh: Kantor" required>
        </div>

        <div class="account-input-group">
          <label for="addr-recipient">Nama penerima</label>
          <input id="addr-recipient" name="recipient_name" type="text" value="{{ $customer->name }}" required>
        </div>
      </div>

      <div class="account-input-row">
        <div class="account-input-group">
          <label for="addr-phone">Nomor WhatsApp</label>
          <input id="addr-phone" name="recipient_phone" type="tel" value="{{ $customer->phone }}" placeholder="0812 0000 0000" required>
        </div>

        <div class="account-input-group">
          <label for="addr-province">Provinsi</label>
          <select id="addr-province" name="province" required>
            <option value="">Pilih provinsi</option>
          </select>
        </div>
      </div>

      <div class="account-input-row">
        <div class="account-input-group">
          <label for="addr-city">Kota / kabupaten</label>
          <select id="addr-city" name="city" required>
            <option value="">Pilih kota / kabupaten</option>
          </select>
        </div>

        <div class="account-input-group">
          <label for="addr-district">Kecamatan</label>
          <select id="addr-district" name="district" required>
            <option value="">Pilih kecamatan</option>
          </select>
        </div>
      </div>

      <div class="account-input-row">
        <div class="account-input-group">
          <label for="addr-subdistrict">Kelurahan</label>
          <select id="addr-subdistrict" name="subdistrict" required>
            <option value="">Pilih kelurahan</option>
          </select>
        </div>

        <div class="account-input-group">
          <label for="addr-postal">Kode pos</label>
          <input id="addr-postal" name="postal_code" type="text" inputmode="numeric" maxlength="5" pattern="[0-9]{5}" placeholder="Masukkan kode pos" required>
        </div>
      </div>

      <div class="account-input-group">
        <label for="addr-street">Alamat lengkap</label>
        <textarea id="addr-street" name="address" rows="3" placeholder="Nama jalan, nomor rumah, RT/RW, dan patokan" required></textarea>
      </div>

      <label class="account-inline-check">
        <input type="checkbox" name="is_primary" value="1">
        <span>Jadikan sebagai alamat utama</span>
      </label>
    </div>

    <p class="account-helper-text">Alamat tambahan tidak mengganti alamat utama kecuali kamu memilihnya nanti.</p>

    <div class="account-action-bar account-action-bar-end">
      <div class="account-action-buttons">
        <button type="button" class="account-btn account-btn-outline account-btn-sm" data-address-cancel>Batal</button>
        <button type="submit" class="account-btn account-btn-primary account-btn-sm" data-address-submit>Simpan alamat</button>
      </div>
    </div>
  </form>

  <p class="account-footnote">Data alamat tersimpan di perangkat ini hingga integrasi backend alamat aktif.</p>
</section>
