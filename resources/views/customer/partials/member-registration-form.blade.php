@php
  $prefix = $formIdPrefix ?? 'member';
  $heading = $formHeading ?? 'Daftar membership';
  $subtitle = $formSubtitle ?? 'Lengkapi data di bawah untuk mengajukan membership Planet Shoes Purwokerto. Admin akan memverifikasi data dan bukti pembayaranmu.';
  $memberRegionEndpoints = [
      'provinces' => route('regions.provinces'),
      'regencies' => route('regions.regencies'),
      'districts' => route('regions.districts'),
  ];
@endphp
<div class="account-card account-card-spacious member-form-card">
  <div class="account-card-header">
    <div class="member-form-head-row">
      <h2>{{ $heading }}</h2>
      <span class="member-form-fee-pill">Rp 15.000 · 3 Tahun</span>
    </div>
    <p>{{ $subtitle }}</p>
    <p class="member-req-legend"><span class="member-req" aria-hidden="true">*</span> Menunjukkan kolom yang wajib diisi</p>
  </div>

  <form
    method="post"
    action="{{ route('customer.profile.member.register') }}"
    enctype="multipart/form-data"
    class="account-card-fields member-registration-form"
    data-member-form
    data-region-endpoints='@json($memberRegionEndpoints)'
  >
    @csrf

    {{-- Section 1: Data Diri --}}
    <fieldset class="member-form-section">
      <legend class="member-form-section-title">1. Data Diri</legend>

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
        <div class="account-input-group">
          <label for="{{ $prefix }}-birth-date">Tanggal Lahir <span class="member-req" aria-hidden="true">*</span></label>
          <input id="{{ $prefix }}-birth-date" name="birth_date" type="date" value="{{ old('birth_date') }}" max="{{ now()->toDateString() }}" min="1900-01-01" autocomplete="bday" required>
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
      <legend class="member-form-section-title">2. Alamat Domisili</legend>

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

    {{-- Section 3: Bukti Pembayaran --}}
    <fieldset class="member-form-section">
      <legend class="member-form-section-title">3. Bukti Pembayaran Rp 15.000 <span class="member-req" aria-hidden="true">*</span></legend>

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

    <label class="account-inline-check member-terms-check">
      <input type="checkbox" name="terms" value="1" @checked(old('terms')) required>
      <span>Saya menyatakan data di atas benar dan menyetujui ketentuan pendaftaran membership Planet Shoes Purwokerto (biaya Rp 15.000, berlaku 3 tahun).</span>
    </label>
    @if ($errors->has('terms'))<p class="account-field-status is-error" role="alert">{{ $errors->first('terms') }}</p>@endif
    @if ($errors->has('membership'))<p class="account-field-status is-error" role="alert">{{ $errors->first('membership') }}</p>@endif

    <div class="account-action-bar account-action-bar-end">
      <button class="account-btn account-btn-primary" type="submit">Kirim permohonan</button>
    </div>
  </form>
</div>
