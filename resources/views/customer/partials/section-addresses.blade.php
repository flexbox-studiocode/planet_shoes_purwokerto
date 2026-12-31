@php
  $returnToCheckout = request()->query('return') === 'checkout';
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

  @if ($returnToCheckout)
    <div class="account-card account-card-inline" style="margin-bottom:16px;" data-checkout-return-banner>
      <div class="account-card-inline-copy">
        <strong>Menambah alamat untuk checkout</strong>
        <p>Setelah menyimpan alamat baru, kamu dapat langsung kembali ke halaman checkout untuk memilihnya.</p>
      </div>
      <a href="{{ route('checkout.show') }}" class="account-btn account-btn-outline account-btn-sm">← Kembali ke Checkout</a>
    </div>
  @endif

  <div class="account-address-list" data-address-list data-address-list-state="loading">
    <div class="account-card account-empty-card">
      <h2>Memuat alamat…</h2>
      <p>Mengambil daftar alamat tersimpan dari akunmu.</p>
    </div>
  </div>

  <button class="account-btn account-btn-primary phase-four-address-add" type="button" data-address-add aria-controls="account-address-form" aria-expanded="false">+ Tambah Alamat Baru</button>
  <form
    id="account-address-form"
    class="account-card"
    data-address-form
    data-backend-contract="customer-addresses"
    data-return-url="{{ $returnToCheckout ? route('checkout.show') : '' }}"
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

      <div class="account-input-group">
        <label for="addr-notes">Catatan alamat (opsional)</label>
        <input id="addr-notes" name="notes" type="text" maxlength="500" placeholder="Contoh: Rumah pagar hitam, sebelah warung kopi">
      </div>

      <!-- Picker koordinat: GPS + Map Picker interaktif + input manual -->
      <div class="account-location-panel" data-address-location-panel>
        <div class="account-location-head">
          <div>
            <strong>Titik lokasi rumah (GPS &amp; Peta)</strong>
            <p class="account-field-note">Diperlukan untuk layanan Instant Planet Shoes (radius 15 km Purwokerto) dan akurasi kurir.</p>
          </div>
          <span class="account-location-badge" id="addr-location-badge" hidden>Lokasi terkonfirmasi</span>
        </div>

        <input type="hidden" name="location_source" id="addr-location-source" value="">
        <input type="hidden" name="location_accuracy_meters" id="addr-location-accuracy" value="">
        <input type="hidden" name="location_confirmed" id="addr-location-confirmed" value="0">

        <div class="account-location-actions">
          <button type="button" class="account-btn account-btn-outline account-btn-sm" id="addr-gps-btn" aria-label="Gunakan Lokasi Saya">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg>
            Gunakan Lokasi Saya
          </button>
          <button type="button" class="account-btn account-btn-outline account-btn-sm" id="addr-map-btn" aria-label="Pilih lokasi di peta">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-6-5.33-6-10a6 6 0 1 1 12 0c0 4.67-6 10-6 10Z"/><circle cx="12" cy="11" r="2.2"/></svg>
            Pilih di Peta
          </button>
        </div>

        <p class="muted account-field-note" id="addr-gps-status" role="status" aria-live="polite" hidden></p>

        <div class="account-input-row">
          <div class="account-input-group">
            <label for="addr-latitude">Lintang</label>
            <input id="addr-latitude" name="latitude" type="number" step="any" min="-90" max="90" placeholder="Contoh: -7.416791" aria-label="Lintang koordinat">
          </div>
          <div class="account-input-group">
            <label for="addr-longitude">Bujur</label>
            <input id="addr-longitude" name="longitude" type="number" step="any" min="-180" max="180" placeholder="Contoh: 109.243279" aria-label="Bujur koordinat">
          </div>
        </div>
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
        <button type="submit" class="account-btn account-btn-primary account-btn-sm" data-address-submit>Simpan Alamat</button>
      </div>
    </div>
  </form>

  <p class="account-footnote">Alamat tersimpan di akun Planet Shoes-mu dan dapat digunakan saat checkout.</p>

  <dialog
    id="account-address-delete-dialog"
    class="ps-confirm-dialog"
    role="dialog"
    aria-modal="true"
    aria-labelledby="address-delete-dialog-title"
    aria-describedby="address-delete-dialog-desc"
    data-address-delete-dialog
  >
    <div class="ps-confirm-dialog-shell">
      <div class="ps-confirm-dialog-badge" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
      </div>
      <h2 id="address-delete-dialog-title" class="ps-confirm-dialog-title">Hapus alamat ini?</h2>
      <p id="address-delete-dialog-desc" class="ps-confirm-dialog-desc">Alamat yang dihapus tidak dapat digunakan lagi untuk checkout berikutnya.</p>
      <div class="ps-confirm-dialog-target" data-address-delete-target>
        <strong data-address-delete-label></strong>
        <span data-address-delete-summary></span>
      </div>
      <p class="ps-confirm-dialog-error" role="alert" data-address-delete-error hidden></p>
      <div class="ps-confirm-dialog-actions">
        <button type="button" class="account-btn account-btn-outline" data-address-delete-cancel>Tidak</button>
        <button type="button" class="account-btn ps-btn-danger" data-address-delete-confirm>Ya, Hapus</button>
      </div>
    </div>
  </dialog>
</section>
