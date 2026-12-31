@php
  $prefix = $formIdPrefix ?? 'member';
  $heading = $formHeading ?? 'Daftar membership';
  $subtitle = $formSubtitle ?? '3 langkah singkat · Data tersimpan otomatis di tiap langkah';
  $memberRegionEndpoints = [
      'provinces' => route('regions.provinces'),
      'regencies' => route('regions.regencies'),
      'districts' => route('regions.districts'),
      'addresses' => route('customer.addresses.index'),
  ];
  $stepOneErrorKeys = ['full_name', 'gender', 'birth_date', 'applicant_phone', 'applicant_email', 'province', 'regency', 'district', 'postal_code', 'address'];
  $stepThreeErrorKeys = ['payment_proof', 'terms', 'membership'];
  $initialWizardStep = (!$errors->hasAny($stepOneErrorKeys) && $errors->hasAny($stepThreeErrorKeys)) ? 3 : 1;
  $qrisAssetUrl = asset('assets/qris-planet-shoes.png');
@endphp
<div
  class="account-card member-form-card member-wizard-shell"
  data-member-wizard
  data-initial-step="{{ $initialWizardStep }}"
  data-customer-key="{{ $customer->id }}"
  data-form-prefix="{{ $prefix }}"
>
  <div class="member-wizard-header">
    <div class="member-wizard-header-copy">
      <h2>{{ $heading }}</h2>
      <p>{{ $subtitle }}</p>
    </div>
    <span class="member-wizard-fee-tag">Rp 15.000 · 3 Tahun</span>
  </div>

  <div class="member-wizard-stepper" role="tablist" aria-label="Tahapan pendaftaran membership">
    <button
      type="button"
      class="member-wizard-step-tab{{ $initialWizardStep === 1 ? ' is-current' : ' is-done' }}"
      role="tab"
      id="{{ $prefix }}-tab-1"
      aria-controls="{{ $prefix }}-step-1"
      aria-selected="{{ $initialWizardStep === 1 ? 'true' : 'false' }}"
      data-wizard-tab="1"
    >
      <span class="member-wizard-step-circle" data-wizard-circle="1">{{ $initialWizardStep > 1 ? '✓' : '1' }}</span>
      <span class="member-wizard-step-text">
        <strong>1. Data &amp; Alamat</strong>
        <small data-wizard-sub="1">Data diri &amp; domisili</small>
      </span>
    </button>

    <button
      type="button"
      class="member-wizard-step-tab{{ $initialWizardStep === 2 ? ' is-current' : ($initialWizardStep > 2 ? ' is-done' : '') }}"
      role="tab"
      id="{{ $prefix }}-tab-2"
      aria-controls="{{ $prefix }}-step-2"
      aria-selected="{{ $initialWizardStep === 2 ? 'true' : 'false' }}"
      data-wizard-tab="2"
    >
      <span class="member-wizard-step-circle" data-wizard-circle="2">{{ $initialWizardStep > 2 ? '✓' : '2' }}</span>
      <span class="member-wizard-step-text">
        <strong>2. Bayar QRIS</strong>
        <small data-wizard-sub="2">Scan / unduh QRIS Rp 15.000</small>
      </span>
    </button>

    <button
      type="button"
      class="member-wizard-step-tab{{ $initialWizardStep === 3 ? ' is-current' : '' }}"
      role="tab"
      id="{{ $prefix }}-tab-3"
      aria-controls="{{ $prefix }}-step-3"
      aria-selected="{{ $initialWizardStep === 3 ? 'true' : 'false' }}"
      data-wizard-tab="3"
    >
      <span class="member-wizard-step-circle" data-wizard-circle="3">3</span>
      <span class="member-wizard-step-text">
        <strong>3. Upload &amp; Kirim</strong>
        <small data-wizard-sub="3">Bukti bayar &amp; konfirmasi</small>
      </span>
    </button>
  </div>

  <form
    method="post"
    action="{{ route('customer.profile.member.register') }}"
    enctype="multipart/form-data"
    class="member-registration-form member-wizard-form"
    data-member-form
    data-region-endpoints='@json($memberRegionEndpoints)'
    data-has-old-input="{{ old('_token') ? '1' : '0' }}"
  >
    @csrf

    {{-- STEP 1: DATA DIRI & ALAMAT DOMISILI --}}
    <div
      id="{{ $prefix }}-step-1"
      class="member-wizard-panel"
      role="tabpanel"
      aria-labelledby="{{ $prefix }}-tab-1"
      data-wizard-panel="1"
      @if ($initialWizardStep !== 1) hidden @endif
    >
      <div class="member-wizard-panel-body">
        <p class="member-req-legend member-wizard-req-legend"><span class="member-req" aria-hidden="true">*</span> Menunjukkan kolom yang wajib diisi</p>

        <div class="member-wizard-step-error" data-wizard-step-error="1" role="alert" hidden></div>

        {{-- Section 1: Data Diri --}}
        <fieldset class="member-form-section member-wizard-section-first">
          <div class="member-section-head-row">
            <legend class="member-form-section-title">1. Data Diri</legend>
            <span class="member-autofill-badge">✓ Nama, HP &amp; Email otomatis dari akun</span>
          </div>

          <div class="account-input-row">
            <div class="account-input-group">
              <label for="{{ $prefix }}-full-name">Nama <span class="member-req" aria-hidden="true">*</span></label>
              <input id="{{ $prefix }}-full-name" name="full_name" type="text" value="{{ old('full_name', $customer->name) }}" placeholder="Nama lengkap sesuai identitas" autocomplete="name" required maxlength="255">
              @if ($errors->has('full_name'))<p class="account-field-status is-error" role="alert">{{ $errors->first('full_name') }}</p>@endif
            </div>

            <div class="account-input-group">
              <label id="{{ $prefix }}-gender-label">Gender <span class="member-req" aria-hidden="true">*</span></label>
              <div class="member-gender-grid" role="radiogroup" aria-labelledby="{{ $prefix }}-gender-label">
                <label class="member-gender-option">
                  <input type="radio" name="gender" value="male" @checked(old('gender') === 'male') required>
                  <span>LAKI LAKI</span>
                </label>
                <label class="member-gender-option">
                  <input type="radio" name="gender" value="female" @checked(old('gender') === 'female') required>
                  <span>PEREMPUAN</span>
                </label>
              </div>
              @if ($errors->has('gender'))<p class="account-field-status is-error" role="alert">{{ $errors->first('gender') }}</p>@endif
            </div>
          </div>

          <div class="account-input-row">
            @php
              $memberBirthDate = old('birth_date', $customer->birth_date?->format('Y-m-d'));
              $memberBirthDateLabel = is_string($memberBirthDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $memberBirthDate)
                ? \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $memberBirthDate)->locale('id')->translatedFormat('j F Y')
                : '';
            @endphp
            <div class="account-input-group">
              <label for="{{ $prefix }}-birth-date-display">Tanggal Lahir <span class="member-req" aria-hidden="true">*</span></label>
              <div class="account-date-wrap ps-date-field" data-date-picker data-empty="{{ $memberBirthDate ? 'false' : 'true' }}">
                <input
                  id="{{ $prefix }}-birth-date"
                  name="birth_date"
                  type="hidden"
                  value="{{ $memberBirthDate ?? '' }}"
                  data-date-picker-value
                  data-min="1900-01-01"
                  data-max="{{ now()->toDateString() }}"
                  data-nullable="false"
                >
                <input
                  id="{{ $prefix }}-birth-date-display"
                  type="text"
                  class="ps-date-display-input"
                  value="{{ $memberBirthDateLabel }}"
                  placeholder="Pilih tanggal lahir"
                  readonly
                  autocomplete="bday"
                  aria-haspopup="dialog"
                  aria-expanded="false"
                  aria-required="true"
                  data-date-picker-display
                >
                <button
                  type="button"
                  class="ps-date-trigger-btn"
                  data-date-picker-open
                  aria-label="Buka kalender tanggal lahir"
                >
                  <img src="{{ asset('assets/a68bbf7750d2b36c.svg') }}" alt="" width="18" height="18" aria-hidden="true">
                </button>
              </div>
              @if ($errors->has('birth_date'))<p class="account-field-status is-error" role="alert">{{ $errors->first('birth_date') }}</p>@endif
            </div>

            <div class="account-input-group">
              <label for="{{ $prefix }}-phone">No HP <span class="member-req" aria-hidden="true">*</span></label>
              <input id="{{ $prefix }}-phone" name="applicant_phone" type="tel" value="{{ old('applicant_phone', $customer->phone) }}" placeholder="0812 3456 7890" inputmode="tel" autocomplete="tel" required minlength="8" maxlength="32">
              @if ($errors->has('applicant_phone'))<p class="account-field-status is-error" role="alert">{{ $errors->first('applicant_phone') }}</p>@endif
            </div>
          </div>

          <div class="account-input-group">
            <label for="{{ $prefix }}-email">Email <span class="member-req" aria-hidden="true">*</span></label>
            <input id="{{ $prefix }}-email" name="applicant_email" type="email" value="{{ old('applicant_email', $customer->email) }}" placeholder="nama@email.com" autocomplete="email" required maxlength="254">
            @if ($errors->has('applicant_email'))<p class="account-field-status is-error" role="alert">{{ $errors->first('applicant_email') }}</p>@endif
          </div>
        </fieldset>

        {{-- Section 2: Alamat Domisili --}}
        <fieldset class="member-form-section">
          <div class="member-section-head-row">
            <legend class="member-form-section-title">2. Alamat Domisili</legend>
            <button type="button" class="member-qol-address-btn" data-member-autofill-address hidden>
              <svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 2a6 6 0 0 0-6 6c0 4.5 6 10 6 10s6-5.5 6-10a6 6 0 0 0-6-6Z"/><circle cx="10" cy="8" r="2"/></svg>
              <span data-member-autofill-label>Isi dari alamat tersimpan</span>
            </button>
          </div>
          <p class="account-field-status" data-member-autofill-status aria-live="polite" hidden></p>

          <div class="account-input-row">
            <div class="account-input-group">
              <label for="{{ $prefix }}-province">Provinsi <span class="member-req" aria-hidden="true">*</span></label>
              <select id="{{ $prefix }}-province" name="province" required data-member-region="province" data-old="{{ old('province') }}" disabled>
                <option value="">Memuat provinsi…</option>
              </select>
              <p class="account-field-status" data-member-region-status="province" aria-live="polite"></p>
              @if ($errors->has('province'))<p class="account-field-status is-error" role="alert">{{ $errors->first('province') }}</p>@endif
            </div>

            <div class="account-input-group">
              <label for="{{ $prefix }}-regency">Kabupaten <span class="member-req" aria-hidden="true">*</span></label>
              <select id="{{ $prefix }}-regency" name="regency" required data-member-region="regency" data-old="{{ old('regency') }}" disabled>
                <option value="">Pilih provinsi terlebih dahulu</option>
              </select>
              <p class="account-field-status" data-member-region-status="regency" aria-live="polite"></p>
              @if ($errors->has('regency'))<p class="account-field-status is-error" role="alert">{{ $errors->first('regency') }}</p>@endif
            </div>
          </div>

          <div class="account-input-row">
            <div class="account-input-group">
              <label for="{{ $prefix }}-district">Kecamatan <span class="member-req" aria-hidden="true">*</span></label>
              <select id="{{ $prefix }}-district" name="district" required data-member-region="district" data-old="{{ old('district') }}" disabled>
                <option value="">Pilih kabupaten terlebih dahulu</option>
              </select>
              <p class="account-field-status" data-member-region-status="district" aria-live="polite"></p>
              @if ($errors->has('district'))<p class="account-field-status is-error" role="alert">{{ $errors->first('district') }}</p>@endif
            </div>

            <div class="account-input-group">
              <label for="{{ $prefix }}-postal">Kode Pos <span class="member-optional-tag">(opsional)</span></label>
              <input id="{{ $prefix }}-postal" name="postal_code" type="text" value="{{ old('postal_code') }}" inputmode="numeric" pattern="[0-9]{5}" maxlength="5" placeholder="Contoh: 53111" autocomplete="postal-code">
              @if ($errors->has('postal_code'))<p class="account-field-status is-error" role="alert">{{ $errors->first('postal_code') }}</p>@endif
            </div>
          </div>

          <div class="account-input-group">
            <label for="{{ $prefix }}-address">Alamat <span class="member-req" aria-hidden="true">*</span></label>
            <textarea id="{{ $prefix }}-address" name="address" rows="3" placeholder="Nama jalan, nomor rumah, RT/RW, dan patokan" required maxlength="500">{{ old('address') }}</textarea>
            @if ($errors->has('address'))<p class="account-field-status is-error" role="alert">{{ $errors->first('address') }}</p>@endif
          </div>
        </fieldset>
      </div>

      <div class="member-wizard-footer">
        <p class="member-wizard-draft-note" data-wizard-draft-status aria-live="polite">
          <span class="member-wizard-draft-dot" aria-hidden="true"></span>
          <span>Draf tersimpan otomatis di browser ini</span>
        </p>
        <button class="account-btn account-btn-primary member-wizard-next-btn" type="button" data-wizard-next="2">Lanjut ke Bayar QRIS →</button>
      </div>
    </div>

    {{-- STEP 2: BAYAR QRIS RP 15.000 --}}
    <div
      id="{{ $prefix }}-step-2"
      class="member-wizard-panel"
      role="tabpanel"
      aria-labelledby="{{ $prefix }}-tab-2"
      data-wizard-panel="2"
      @if ($initialWizardStep !== 2) hidden @endif
    >
      <div class="member-wizard-qris-grid">
        <div class="member-qris-stage">
          <button type="button" class="member-qris-image-trigger" data-qris-zoom-open aria-label="Perbesar gambar QRIS Planet Shoes">
            <img src="{{ $qrisAssetUrl }}" alt="QRIS Resmi Planet Shoes — NMID ID1023269523933" width="556" height="739" loading="lazy">
          </button>
          <div class="member-qris-stage-actions">
            <a href="{{ $qrisAssetUrl }}" download="QRIS-Planet-Shoes-15000.png" class="member-qris-action-btn is-dark">
              <svg viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 3v10m0 0-4-4m4 4 4-4M4 16h12"/></svg>
              <span>Unduh QRIS</span>
            </a>
            <button type="button" class="member-qris-action-btn is-light" data-qris-zoom-open>
              <svg viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="9" r="5.5"/><path d="m13.2 13.2 3.8 3.8M9 6.5v5M6.5 9h5"/></svg>
              <span>Perbesar</span>
            </button>
          </div>
        </div>

        <div class="member-qris-details">
          <div class="member-qris-amount-banner">
            <div>
              <span class="member-qris-amount-label">Nominal Pembayaran Membership</span>
              <strong class="member-qris-amount-value">Rp 15.000</strong>
            </div>
            <button type="button" class="member-qris-copy-btn" data-copy-value="15000" data-copy-default="Salin Nominal">
              <svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="7" y="7" width="10" height="10" rx="2"/><path d="M13 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/></svg>
              <span data-copy-label>Salin Nominal</span>
            </button>
          </div>

          <div class="member-qris-verify-grid">
            <div class="member-qris-verify-card">
              <span>Nama Merchant Resmi</span>
              <strong>PLANET SHOES</strong>
            </div>
            <div class="member-qris-verify-card">
              <span>NMID Terdaftar</span>
              <div class="member-qris-nmid-row">
                <strong>ID1023269523933</strong>
                <button type="button" class="member-qris-mini-copy" data-copy-value="ID1023269523933" data-copy-default="Salin" aria-label="Salin NMID ID1023269523933">
                  <span data-copy-label>Salin</span>
                </button>
              </div>
            </div>
          </div>

          <div class="member-qris-guide" data-qris-guide>
            <div class="member-qris-guide-tabs" role="tablist" aria-label="Panduan pembayaran QRIS">
              <button type="button" class="member-qris-guide-tab is-active" role="tab" aria-selected="true" data-qris-guide-tab="same-device">Bayar dari HP yang sama</button>
              <button type="button" class="member-qris-guide-tab" role="tab" aria-selected="false" data-qris-guide-tab="other-device">Scan dari perangkat lain</button>
            </div>
            <div class="member-qris-guide-body" role="tabpanel" data-qris-guide-panel="same-device">
              <ol>
                <li>Ketuk <strong>Unduh QRIS</strong> agar gambar QRIS tersimpan di galeri HP.</li>
                <li>Buka m-banking atau e-wallet (BCA Mobile, Livin', BRImo, GoPay, OVO, DANA, ShopeePay).</li>
                <li>Pilih menu <strong>QRIS → Impor dari Galeri</strong> lalu pilih gambar QRIS Planet Shoes.</li>
                <li>Pastikan nama merchant <strong>PLANET SHOES</strong>, masukkan <strong>Rp 15.000</strong>, lalu simpan screenshot bukti bayar.</li>
              </ol>
            </div>
            <div class="member-qris-guide-body" role="tabpanel" data-qris-guide-panel="other-device" hidden>
              <ol>
                <li>Buka menu <strong>Scan QRIS</strong> di aplikasi m-banking atau e-wallet pada HP kamu.</li>
                <li>Arahkan kamera ke QRIS di samping (klik <strong>Perbesar</strong> jika ingin tampilan layar penuh).</li>
                <li>Pastikan merchant tampil sebagai <strong>PLANET SHOES</strong> (NMID <code>ID1023269523933</code>), masukkan nominal tepat <strong>Rp 15.000</strong>, lalu simpan bukti pembayaran.</li>
              </ol>
            </div>
          </div>
        </div>
      </div>

      <div class="member-wizard-footer">
        <button class="account-btn account-btn-outline" type="button" data-wizard-prev="1">← Kembali ubah data</button>
        <button class="account-btn account-btn-primary member-wizard-next-btn" type="button" data-wizard-next="3">Saya sudah bayar → Upload bukti</button>
      </div>
    </div>

    {{-- STEP 3: UPLOAD BUKTI & KONFIRMASI --}}
    <div
      id="{{ $prefix }}-step-3"
      class="member-wizard-panel"
      role="tabpanel"
      aria-labelledby="{{ $prefix }}-tab-3"
      data-wizard-panel="3"
      @if ($initialWizardStep !== 3) hidden @endif
    >
      <div class="member-wizard-panel-body">
        <fieldset class="member-form-section member-wizard-section-first">
          <div class="member-section-head-row">
            <legend class="member-form-section-title">3. Bukti Pembayaran Rp 15.000 <span class="member-req" aria-hidden="true">*</span></legend>
            <button type="button" class="member-qris-inline-link" data-wizard-prev="2">Lihat QRIS lagi</button>
          </div>

          <div class="member-proof-dropzone" data-proof-dropzone>
            <input
              id="{{ $prefix }}-payment-proof"
              class="member-proof-input"
              name="payment_proof"
              type="file"
              accept="image/jpeg,image/png,image/webp,image/gif"
              required
              data-proof-input
            >
            <label class="member-proof-placeholder" for="{{ $prefix }}-payment-proof" data-proof-placeholder>
              <span class="member-proof-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
              </span>
              <strong>Upload bukti pembayaran Rp 15.000</strong>
              <span>1 file gambar (JPG, PNG, WebP, GIF) · Maks. 10 MB</span>
              <span class="member-proof-cta">Pilih file gambar</span>
              <span class="member-proof-paste-hint">Bisa drag &amp; drop atau tempel screenshot (Ctrl+V)</span>
            </label>

            <div class="member-proof-preview" data-proof-preview hidden>
              <img src="" alt="Pratinjau bukti pembayaran" data-proof-preview-img>
              <div class="member-proof-meta">
                <strong data-proof-filename></strong>
                <span data-proof-filesize></span>
                <div class="member-proof-actions">
                  <label class="account-btn account-btn-outline member-proof-btn" for="{{ $prefix }}-payment-proof">Ganti file</label>
                  <button type="button" class="account-btn account-btn-outline member-proof-btn" data-proof-clear>Hapus</button>
                </div>
              </div>
            </div>
          </div>
          <p class="account-field-status is-error" data-proof-error role="alert" hidden></p>
          @if ($errors->has('payment_proof'))<p class="account-field-status is-error" role="alert">{{ $errors->first('payment_proof') }}</p>@endif
        </fieldset>

        {{-- Live Review Summary --}}
        <div class="member-wizard-review" data-wizard-review>
          <div class="member-wizard-review-head">
            <h3>Ringkasan data pengajuan</h3>
            <button type="button" class="member-qris-inline-link" data-wizard-goto="1">Ubah data</button>
          </div>
          <dl class="member-summary-list member-wizard-review-list">
            <div><dt>Nama</dt><dd data-review-field="full_name">{{ old('full_name', $customer->name) ?: '—' }}</dd></div>
            <div><dt>Gender</dt><dd data-review-field="gender">—</dd></div>
            <div><dt>Tanggal Lahir</dt><dd data-review-field="birth_date">—</dd></div>
            <div><dt>No HP</dt><dd data-review-field="applicant_phone">{{ old('applicant_phone', $customer->phone) ?: '—' }}</dd></div>
            <div><dt>Email</dt><dd data-review-field="applicant_email">{{ old('applicant_email', $customer->email) ?: '—' }}</dd></div>
            <div><dt>Biaya &amp; Masa Aktif</dt><dd>Rp 15.000 · 3 Tahun (QRIS PLANET SHOES)</dd></div>
            <div class="member-wizard-review-wide"><dt>Alamat Domisili</dt><dd data-review-field="full_address">—</dd></div>
          </dl>
        </div>

        <label class="account-inline-check member-terms-check">
          <input type="checkbox" name="terms" value="1" @checked(old('terms')) required>
          <span>Saya menyatakan data di atas benar dan menyetujui ketentuan pendaftaran membership Planet Shoes Purwokerto (biaya Rp 15.000, berlaku 3 tahun).</span>
        </label>
        @if ($errors->has('terms'))<p class="account-field-status is-error" role="alert">{{ $errors->first('terms') }}</p>@endif
        @if ($errors->has('membership'))<p class="account-field-status is-error" role="alert">{{ $errors->first('membership') }}</p>@endif
      </div>

      <div class="member-wizard-footer">
        <button class="account-btn account-btn-outline" type="button" data-wizard-prev="2">← Kembali ke QRIS</button>
        <button class="account-btn account-btn-primary" type="submit" data-wizard-submit>Kirim permohonan</button>
      </div>
    </div>
  </form>

  {{-- Accessible QRIS Zoom Modal --}}
  <dialog class="member-qris-modal" data-qris-modal aria-labelledby="{{ $prefix }}-qris-modal-title">
    <div class="member-qris-modal-card">
      <div class="member-qris-modal-head">
        <div>
          <h3 id="{{ $prefix }}-qris-modal-title">QRIS Resmi Planet Shoes</h3>
          <p>Merchant: <strong>PLANET SHOES</strong> · NMID: <strong>ID1023269523933</strong></p>
        </div>
        <button type="button" class="member-qris-modal-close" data-qris-zoom-close aria-label="Tutup tampilan perbesar QRIS">&times;</button>
      </div>
      <div class="member-qris-modal-body">
        <img src="{{ $qrisAssetUrl }}" alt="QRIS Resmi Planet Shoes ukuran penuh" width="556" height="739">
        <p class="member-qris-modal-note">Masukkan nominal tepat <strong>Rp 15.000</strong> lalu simpan bukti pembayarannya.</p>
      </div>
      <div class="member-qris-modal-foot">
        <a href="{{ $qrisAssetUrl }}" download="QRIS-Planet-Shoes-15000.png" class="member-qris-action-btn is-dark">Unduh QRIS</a>
        <button type="button" class="member-qris-action-btn is-light" data-qris-zoom-close>Tutup</button>
      </div>
    </div>
  </dialog>
</div>
