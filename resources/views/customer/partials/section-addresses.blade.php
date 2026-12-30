@php
  $addressEndpoints = [
      'index' => route('customer.addresses.index'),
      'store' => route('customer.addresses.store'),
      'update' => url('/akun/alamat/__ID__'),
      'destroy' => url('/akun/alamat/__ID__'),
      'primary' => url('/akun/alamat/__ID__/utama'),
      'regions' => [
        'provinces' => route('regions.provinces'),
        'regencies' => route('regions.regencies'),
        'districts' => route('regions.districts'),
        'villages' => route('regions.villages'),
      ],
  ];
@endphp
<section class="account-panel" data-account-panel="alamat" aria-labelledby="heading-alamat" @if ($initialSection !== 'alamat') hidden @endif>
  <header class="account-panel-header">
    <h1 id="heading-alamat">Alamat tersimpan</h1>
    <p>Kelola alamat agar pengiriman pesananmu lebih mudah.</p>
  </header>

  <div class="account-address-list" data-address-list data-address-list-state="loading">
    <div class="account-card account-empty-card">
      <h2>Memuat alamat…</h2>
      <p>Mengambil daftar alamat tersimpan dari akunmu.</p>
    </div>
  </div>

  <button class="account-btn account-btn-outline phase-four-address-add" type="button" data-address-add aria-controls="account-address-form" aria-expanded="false">Tambah alamat</button>
  <form
    id="account-address-form"
    class="account-card"
    data-address-form
    data-backend-contract="customer-addresses"
    data-endpoints='@json($addressEndpoints)'
    novalidate
  >
    <div class="account-card-header">
      <h2 data-address-form-title>Tambah alamat baru</h2>
      <p data-address-form-subtitle>Simpan alamat lain untuk pengiriman berikutnya.</p>
    </div>

    <input type="hidden" name="address_id" value="">

    <div class="account-card-fields account-card-fields-compact">
      <div class="account-input-row">
        <div class="account-input-group">
          <label for="addr-label">Label alamat</label>
          <input id="addr-label" name="label" type="text" placeholder="Contoh: Kantor" required maxlength="100">
        </div>

        <div class="account-input-group">
          <label for="addr-recipient">Nama penerima</label>
          <input id="addr-recipient" name="recipient_name" type="text" value="{{ $customer->name }}" required maxlength="255">
        </div>
      </div>

      <div class="account-input-row">
        <div class="account-input-group">
          <label for="addr-phone">Nomor WhatsApp</label>
          <input id="addr-phone" name="recipient_phone" type="tel" value="{{ $customer->phone }}" placeholder="0812 0000 0000" required maxlength="32" inputmode="tel" autocomplete="tel">
        </div>

        <div class="account-input-group">
          <label for="addr-province">Provinsi</label>
          <select id="addr-province" name="province_id" required data-region-select="province" disabled>
            <option value="">Memuat provinsi…</option>
          </select>
          <p class="account-field-status" data-region-status="province" aria-live="polite"></p>
        </div>
      </div>

      <div class="account-input-row">
        <div class="account-input-group">
          <label for="addr-city">Kota / kabupaten</label>
          <select id="addr-city" name="regency_id" required data-region-select="regency" disabled>
            <option value="">Pilih provinsi terlebih dahulu</option>
          </select>
          <p class="account-field-status" data-region-status="regency" aria-live="polite"></p>
        </div>

        <div class="account-input-group">
          <label for="addr-district">Kecamatan</label>
          <select id="addr-district" name="district_id" required data-region-select="district" disabled>
            <option value="">Pilih kabupaten/kota terlebih dahulu</option>
          </select>
          <p class="account-field-status" data-region-status="district" aria-live="polite"></p>
        </div>
      </div>

      <div class="account-input-row">
        <div class="account-input-group">
          <label for="addr-subdistrict">Kelurahan</label>
          <select id="addr-subdistrict" name="village_id" required data-region-select="village" disabled>
            <option value="">Pilih kecamatan terlebih dahulu</option>
          </select>
          <p class="account-field-status" data-region-status="village" aria-live="polite"></p>
        </div>

        <div class="account-input-group">
          <label for="addr-postal">Kode pos</label>
          <input id="addr-postal" name="postal_code" type="text" inputmode="numeric" maxlength="5" pattern="[0-9]{5}" placeholder="Masukkan kode pos" required autocomplete="postal-code">
          <p class="account-field-status" data-postal-status aria-live="polite"></p>
        </div>
      </div>

      <div class="account-input-group">
        <label for="addr-street">Alamat lengkap</label>
        <textarea id="addr-street" name="address" rows="3" placeholder="Nama jalan, nomor rumah, RT/RW, dan patokan" required maxlength="500"></textarea>
      </div>

      <!-- Picker koordinat: GPS + input manual. Jika ada koordinat, opsi region tetap bisa diedit. -->
      <div class="account-input-row">
        <div class="account-input-group">
          <label for="addr-latitude">Lintang</label>
          <input id="addr-latitude" name="latitude" type="number" step="any" min="-90" max="90" placeholder="Contoh: -6.9175" aria-label="Lintang koordinat">
        </div>
        <div class="account-input-group">
          <label for="addr-longitude">Bujur</label>
          <input id="addr-longitude" name="longitude" type="number" step="any" min="-180" max="180" placeholder="Contoh: 107.6191" aria-label="Bujur koordinat">
        </div>
      </div>

      <div class="account-input-group" style="grid-column: span 2;">
        <button type="button" class="account-btn account-btn-outline account-btn-sm" id="addr-gps-btn" aria-label="Ambil koordinat GPS">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M20 5L12 15M12 15L4 9"/></svg>
          GPS
        </button>
        <span class="muted account-field-note" id="addr-gps-status" role="status" aria-live="polite" hidden>Mendapatkan koordinat…</span>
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

  <p class="account-footnote">Alamat tersimpan di akun Planet Shoes-mu dan dapat digunakan saat checkout.</p>
</section>
