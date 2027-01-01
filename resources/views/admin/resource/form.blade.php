@extends('admin.layout')
@section('title', $title)
@section('content')
<a class="admin-back-link" href="{{ route($routeName.'.index') }}">← {{ $title }}</a>
<div class='admin-title-row'><div><h1>{{ $record->exists ? 'Ubah '.strtolower($title) : 'Tambah '.strtolower($title) }}</h1><p class='admin-description'>Isi informasi, lalu simpan perubahan.</p></div></div>
<form method="post" enctype="multipart/form-data" action="{{ $record->exists ? route($routeName.'.update', $record) : route($routeName.'.store') }}" class="admin-form admin-resource-form">
  @csrf
  @if($record->exists) @method('put') @endif
  <h2>{{ $title === 'Voucher' ? 'Pengaturan promo' : 'Informasi '.strtolower($title) }}</h2><div class="admin-grid">
  @foreach($fields as $field)
    @php
      $value = old($field['name'], $record->{$field['name']} ?? null);
    @endphp
    <div class="admin-field {{ in_array($field['type'] ?? '', ['file','textarea']) ? 'admin-field-wide' : '' }}">
      @if(($field['type'] ?? 'text') === 'checkbox')
        <input type="hidden" name="{{ $field['name'] }}" value="0">
        <label class="check"><input type="checkbox" name="{{ $field['name'] }}" value="1" @checked($value)> {{ $field['label'] }}</label>
      @else
        <label for="field-{{ $field['name'] }}">{{ $field['label'] }}@if($field['required'] ?? false) <span aria-label="wajib diisi">*</span>@endif</label>
        @if(($field['type'] ?? 'text') === 'textarea')
          <textarea id="field-{{ $field['name'] }}" name="{{ $field['name'] }}" rows="4">{{ $value }}</textarea>
        @elseif(($field['type'] ?? '') === 'select' && $title !== 'Voucher')
          <select id="field-{{ $field['name'] }}" name="{{ $field['name'] }}" @required($field['required'] ?? false)>
            @foreach($field['options'] as $optionValue => $optionLabel)
              <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
            @endforeach
          </select>
        @elseif(($field['type'] ?? 'text') === 'file')
          @php
            $cmsLogoUrl = ($record->exists && method_exists($record, 'logoUrl')) ? $record->logoUrl() : null;
            $bundledLogoUrl = ($record->exists && method_exists($record, 'bundledLogoUrl')) ? $record->bundledLogoUrl() : null;
            $displayLogoUrl = $cmsLogoUrl ?? $bundledLogoUrl;
            $isCroppedBundled = ! $cmsLogoUrl && $record->exists && method_exists($record, 'isBundledLogoCropped') && $record->isBundledLogoCropped();
            $isInvertedBundled = ! $cmsLogoUrl && $record->exists && method_exists($record, 'isBundledLogoInverted') && $record->isBundledLogoInverted();
            $brandInitials = ($record->exists && method_exists($record, 'initials')) ? $record->initials() : 'BR';
            $brandPreviewName = $record->exists ? ($record->name ?: 'Nama Brand') : 'Nama Brand';
          @endphp
          <div class="admin-logo-upload" data-logo-upload>
            <div class="admin-logo-preview @if(! $displayLogoUrl) admin-logo-preview--empty @endif" data-logo-preview>
              @if($displayLogoUrl)
                <span class="admin-logo-box @if($isCroppedBundled) is-cropped @endif">
                  <img src="{{ $displayLogoUrl }}" alt="Logo {{ $brandPreviewName }}" loading="lazy" decoding="async" data-logo-img class="@if($isCroppedBundled) is-cropped @endif @if($isInvertedBundled) is-inverted @endif">
                </span>
                <div class="admin-logo-preview-meta">
                  <strong>{{ $cmsLogoUrl ? 'Logo CMS aktif' : 'Logo bawaan sistem' }}</strong>
                  <span class="muted">
                    {{ $cmsLogoUrl
                      ? 'Logo kustom ini tampil di dropdown Brand, halaman /brand, dan katalog. Pilih file baru untuk mengganti.'
                      : 'Menggunakan logo bawaan. Unggah file PNG/JPG/WebP untuk mengganti dengan logo kustom dari CMS.' }}
                  </span>
                </div>
              @else
                <span class="admin-logo-box admin-logo-box--fallback" aria-hidden="true" data-logo-fallback>{{ $brandInitials }}</span>
                <div class="admin-logo-preview-meta">
                  <strong>Belum ada logo</strong>
                  <span class="muted">Menu Brand menampilkan tulisan nama brand atau inisial sampai logo diunggah.</span>
                </div>
              @endif
            </div>
            <div class="admin-logo-dropdown-preview" data-logo-dropdown-preview>
              <span class="admin-logo-dropdown-caption">Pratinjau di dropdown "Pilih brand favoritmu":</span>
              <span class="admin-logo-dropdown-card">
                <span class="admin-logo-dropdown-mark @if($displayLogoUrl) is-logo @endif @if($isCroppedBundled) is-cropped @endif" data-logo-dropdown-mark>
                  @if($displayLogoUrl)
                    <img src="{{ $displayLogoUrl }}" alt="" data-logo-dropdown-img class="@if($isCroppedBundled) is-cropped @endif @if($isInvertedBundled) is-inverted @endif">
                  @else
                    {{ $brandInitials }}
                  @endif
                </span>
                <span class="admin-logo-dropdown-name" data-logo-dropdown-name>{{ $brandPreviewName }}</span>
                <span class="admin-logo-dropdown-arrow" aria-hidden="true">›</span>
              </span>
            </div>
            <label class="admin-logo-drop" for="field-{{ $field['name'] }}">
              <span class="admin-logo-drop-label">{{ $cmsLogoUrl ? 'Ganti file logo' : 'Pilih file logo' }}</span>
              <input id="field-{{ $field['name'] }}" name="{{ $field['name'] }}" type="file" accept="image/png,image/jpeg,image/webp" data-logo-input>
            </label>
            @if(isset($field['hint']))<p class="muted">{{ $field['hint'] }}</p>@endif
            <p class="muted admin-logo-filename" data-logo-filename hidden></p>
            @if($cmsLogoUrl)
              <label class="check admin-logo-remove"><input type="checkbox" name="remove_logo" value="1"> Hapus logo kustom CMS (kembali ke tampilan bawaan)</label>
            @endif
          </div>
        @elseif($field['name'] === 'type' && $title === 'Voucher')
          {{-- Voucher type select drives the rupiah/percent input affordance --}}
          <select id="field-{{ $field['name'] }}" name="{{ $field['name'] }}" data-voucher-type>
            @foreach($field['options'] as $optionValue => $optionLabel)
              <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
            @endforeach
          </select>
        @elseif($field['name'] === 'value' && $title === 'Voucher')
          {{-- Discount value input wrapped so prefix Rp / suffix % toggles with type --}}
          @php
            $voucherMode = old('type', $record->type ?? 'fixed') === 'percent' ? 'percent' : 'rupiah';
            $voucherDisplay = $voucherMode === 'percent'
              ? ($value === null || $value === '' ? '' : rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.'))
              : \App\Support\Money::rupiahInputValue($value);
          @endphp
          <div class="value-wrap rupiah-field {{ $voucherMode === 'percent' ? 'rupiah-field-suffix' : 'rupiah-field-prefix' }}" data-voucher-value-wrap>
            <span class="rupiah-prefix" data-voucher-prefix @if($voucherMode === 'percent') hidden @endif aria-hidden="true">Rp</span>
            <span class="rupiah-suffix" data-voucher-suffix @if($voucherMode !== 'percent') hidden @endif aria-hidden="true">%</span>
            <input id="field-{{ $field['name'] }}" name="{{ $field['name'] }}" type="text" inputmode="{{ $voucherMode === 'percent' ? 'decimal' : 'numeric' }}" data-rupiah="1" data-rupiah-mode="{{ $voucherMode }}"
              value="{{ $voucherDisplay }}" @required($field['required'] ?? false) autocomplete="off">
          </div>
          @if(isset($field['hint']))<p class="muted" data-voucher-hint>{{ $field['hint'] }}</p>@endif
        @else
          @if($field['name'] === 'minimum_purchase' && $title === 'Voucher')
            <div class="value-wrap rupiah-field rupiah-field-prefix" data-rupiah-wrap>
              <span class="rupiah-prefix" aria-hidden="true">Rp</span>
              <input id="field-{{ $field['name'] }}" name="{{ $field['name'] }}" type="text" inputmode="numeric" data-rupiah="1"
                value="{{ \App\Support\Money::rupiahInputValue($value) }}" placeholder="150.000" autocomplete="off">
            </div>
          @elseif(($field['type'] ?? '') === 'date' && $title === 'Voucher')
            @php
              $__dateRaw = is_object($value) && $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (string) ($value ?? '');
              $__dateParsed = null;
              if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $__dateRaw, $m)) {
                  $__dateParsed = $m[1].'-'.$m[2].'-'.$m[3];
              } elseif (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', trim($__dateRaw), $m)) {
                  $__dateParsed = $m[3].'-'.str_pad($m[2], 2, '0', STR_PAD_LEFT).'-'.str_pad($m[1], 2, '0', STR_PAD_LEFT);
              }
              $__dateDisplay = $__dateParsed ? date('d/m/Y', strtotime($__dateParsed)) : '';
            @endphp
            <div class="admin-date-picker" data-admin-date-picker data-empty="{{ $__dateParsed ? 'false' : 'true' }}">
              <input type="hidden" name="{{ $field['name'] }}" value="{{ $__dateParsed }}" data-admin-date-value data-nullable="true">
              <input id="field-{{ $field['name'] }}" type="text" value="{{ $__dateDisplay }}" placeholder="dd/mm/yyyy" inputmode="numeric" maxlength="10" autocomplete="off" data-admin-date-display aria-label="{{ $field['label'] }}">
              <button type="button" class="admin-date-trigger" data-admin-date-open aria-label="Buka kalender {{ $field['label'] }}">
                <svg viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><rect x="3" y="4.5" width="14" height="12" rx="2"/><path d="M3 8.5h14M7 2.5v4M13 2.5v4"/></svg>
              </button>
              <button type="button" class="admin-date-clear" data-admin-date-clear aria-label="Kosongkan {{ $field['label'] }}" @if(! $__dateParsed) hidden @endif>×</button>
            </div>
          @else
            <input id="field-{{ $field['name'] }}" name="{{ $field['name'] }}" type="{{ $field['type'] ?? 'text' }}" @if(($field['type'] ?? '') === 'number') step="any" @endif value="{{ $value instanceof \DateTimeInterface ? $value->format('Y-m-d\TH:i') : $value }}" @required($field['required'] ?? false)>
          @endif
          @if(isset($field['hint']))<p class="muted">{{ $field['hint'] }}</p>@endif
        @endif
      @endif
      @error($field['name'])<p class="form-error" role="alert">{{ $message }}</p>@enderror
    </div>
  @endforeach
  </div>@if(!empty($sortSlots))
    <details class="admin-form-advanced">
      <summary>Lihat urutan yang tersedia</summary>
      <p class="admin-note">Setiap nomor urutan hanya dapat dipakai satu data aktif. Slot kosong bisa dipilih untuk data baru.</p>
      <div class="admin-slot-grid">
        @foreach($sortSlots as $slot)
          <span class="admin-slot {{ $slot['used'] ? 'used' : 'free' }}" title="{{ $slot['used'] ? $slot['label'] : 'Slot kosong' }}">
            {{ $slot['slot'] }}<small>{{ $slot['used'] ? 'Terpakai' : 'Kosong' }}</small>
          </span>
        @endforeach
      </div>
    </details>
  @endif
  @if($title === 'Voucher')<p class="admin-note">Voucher mendukung diskon persentase atau nominal, minimum belanja, periode dan kuota total. Batas per pelanggan dan maksimum nominal persentase belum tersedia pada sistem guest checkout.</p>@elseif($title === 'Brand')<p class="admin-note">Nama dan logo brand yang disimpan di sini langsung sinkron ke dropdown &ldquo;Pilih brand favoritmu&rdquo;, halaman /brand, dan filter katalog. Jika mengubah nama brand yang memakai logo bawaan, unggah juga file logonya agar tetap tampil.</p>@elseif($title === 'Kategori')<p class="admin-note">Nama English belum memiliki kolom tersendiri.</p>@endif<div class="admin-form-actions"><a class="button" href="{{ route($routeName.'.index') }}">Kembali</a><button class="button primary" type="submit">Simpan</button></div>
</form>
@if($record->exists)
  <form method="post" action="{{ route($routeName.'.destroy',$record) }}" data-confirm="Arsipkan {{ strtolower($title) }} ini?" data-confirm-message="Data tidak akan tampil lagi, tetapi histori transaksi tetap disimpan." data-confirm-label="Ya, Arsipkan">@csrf @method('delete')<button class="text-button" type="submit">Hapus {{ strtolower($title) }}</button></form>
@endif
@endsection
