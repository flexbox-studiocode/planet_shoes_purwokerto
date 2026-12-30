@extends('admin.layout')
@section('title', $title)
@section('content')
<div class='admin-title-row'><div><h1>{{ $record->exists ? ($title === 'Brand' ? 'Detail brand' : 'Edit '.strtolower($title)) : 'Tambah '.strtolower($title) }}</h1><p class='admin-description'>Kelola informasi dan status publikasi.</p></div></div>
<form method="post" enctype="multipart/form-data" action="{{ $record->exists ? route($routeName.'.update', $record) : route($routeName.'.store') }}" class="admin-form">
  @csrf
  @if($record->exists) @method('put') @endif
  <h2>{{ $title === 'Voucher' ? 'Pengaturan promo' : 'Informasi '.strtolower($title) }}</h2><div class="admin-grid">
  @foreach($fields as $field)
    @php($value = old($field['name'], $record->{$field['name']} ?? null))
    <div class="admin-field">
      @if(($field['type'] ?? 'text') === 'checkbox')
        <input type="hidden" name="{{ $field['name'] }}" value="0">
        <label class="check"><input type="checkbox" name="{{ $field['name'] }}" value="1" @checked($value)> {{ $field['label'] }}</label>
      @else
        <label for="field-{{ $field['name'] }}">{{ $field['label'] }}</label>
        @if(($field['type'] ?? 'text') === 'textarea')
          <textarea id="field-{{ $field['name'] }}" name="{{ $field['name'] }}" rows="4">{{ $value }}</textarea>
        @elseif(($field['type'] ?? 'text') === 'file')
          <div class="admin-logo-upload" data-logo-upload>
            @if($record->exists && method_exists($record, 'logoUrl') && $record->logoUrl())
              <div class="admin-logo-preview" data-logo-preview>
                <span class="admin-logo-box"><img src="{{ $record->logoUrl() }}" alt="Logo {{ $record->name }}" loading="lazy" decoding="async" data-logo-img></span>
                <div class="admin-logo-preview-meta">
                  <strong>{{ $record->name }}</strong>
                  <span class="muted">Logo saat ini. Pilih file baru untuk mengganti.</span>
                </div>
              </div>
            @elseif($record->exists && method_exists($record, 'initials'))
              <div class="admin-logo-preview admin-logo-preview--empty" data-logo-preview>
                <span class="admin-logo-box admin-logo-box--fallback" aria-hidden="true" data-logo-fallback>{{ $record->initials() }}</span>
                <div class="admin-logo-preview-meta">
                  <strong>Belum ada logo</strong>
                  <span class="muted">Brand tampil dengan inisial {{ $record->initials() }} sampai logo diunggah.</span>
                </div>
              </div>
            @endif
            <label class="admin-logo-drop" for="field-{{ $field['name'] }}">
              <span class="admin-logo-drop-label">Pilih file logo</span>
              <input id="field-{{ $field['name'] }}" name="{{ $field['name'] }}" type="file" accept="image/png,image/jpeg,image/webp" data-logo-input>
            </label>
            <p class="muted admin-logo-filename" data-logo-filename hidden></p>
            @if($record->exists && method_exists($record, 'logoUrl') && $record->logoUrl())
              <label class="check admin-logo-remove"><input type="checkbox" name="remove_logo" value="1"> Hapus logo dan kembali ke inisial</label>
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
          <div class="value-wrap" data-voucher-value-wrap>
            <span class="rupiah-prefix" data-voucher-prefix hidden aria-hidden="true">Rp</span>
            <span class="rupiah-suffix" data-voucher-suffix hidden aria-hidden="true">%</span>
            <input id="field-{{ $field['name'] }}" name="{{ $field['name'] }}" type="number" step="any"
              value="{{ $value instanceof \DateTimeInterface ? $value->format('Y-m-d\TH:i') : $value }}" @required($field['required'] ?? false)>
          </div>
          @if(isset($field['hint']))<p class="muted" data-voucher-hint>{{ $field['hint'] }}</p>@endif
        @else
          @if($field['name'] === 'minimum_purchase' && $title === 'Voucher')
            <div class="value-wrap" data-rupiah-wrap>
              <span class="rupiah-prefix" aria-hidden="true">Rp</span>
              <input id="field-{{ $field['name'] }}" name="{{ $field['name'] }}" type="number" step="any" value="{{ $value }}" placeholder="150000">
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
    <section class="admin-panel">
      <h2>Slot urutan</h2>
      <p class="admin-note">Setiap nomor urutan hanya dapat dipakai satu data aktif. Slot kosong bisa dipilih untuk data baru.</p>
      <div class="admin-slot-grid">
        @foreach($sortSlots as $slot)
          <span class="admin-slot {{ $slot['used'] ? 'used' : 'free' }}" title="{{ $slot['used'] ? $slot['label'] : 'Slot kosong' }}">
            {{ $slot['slot'] }}<small>{{ $slot['used'] ? 'Terpakai' : 'Kosong' }}</small>
          </span>
        @endforeach
      </div>
    </section>
  @endif
  @if($title === 'Voucher')<p class="admin-note">Voucher mendukung diskon persentase atau nominal, minimum belanja, periode dan kuota total. Batas per pelanggan dan maksimum nominal persentase belum tersedia pada sistem guest checkout.</p>@elseif($title === 'Brand')<p class="admin-note">Deskripsi bilingual dan sumber referensi brand belum memiliki penyimpanan.</p>@elseif($title === 'Kategori')<p class="admin-note">Nama English belum memiliki kolom tersendiri.</p>@endif<div class="admin-form-actions"><a class="button" href="{{ route($routeName.'.index') }}">Kembali</a><button class="button primary" type="submit">Simpan</button></div>
</form>
@if($record->exists)
  <form method="post" action="{{ route($routeName.'.destroy',$record) }}" data-confirm="Arsipkan {{ strtolower($title) }} ini?" data-confirm-message="Data tidak akan tampil lagi, tetapi histori transaksi tetap disimpan." data-confirm-label="Ya, Arsipkan">@csrf @method('delete')<button class="text-button" type="submit">Hapus {{ strtolower($title) }}</button></form>
@endif
@endsection
