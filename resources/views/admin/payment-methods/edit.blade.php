@extends('admin.layout')
@section('title','Ubah Metode Pembayaran')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Ubah {{ $method->name }}</h1>
    <p class="admin-description">Kode metode: <code>{{ $method->code }}</code>. Perubahan hanya berlaku untuk pembayaran baru dan tidak mengubah histori transaksi lama.</p>
  </div>
  <a class="button" href="{{ route('admin.payment-methods.index') }}">Kembali</a>
</div>

<section class="admin-form-card">
  <form method="post" action="{{ route('admin.payment-methods.update', $method) }}" enctype="multipart/form-data" class="admin-form">
    @csrf
    @method('PUT')

    <label>Nama metode
      <input type="text" name="name" value="{{ old('name', $method->name) }}" required maxlength="120">
    </label>

    @if($method->isQris())
      <label>Nama merchant
        <input type="text" name="merchant_name" value="{{ old('merchant_name', $method->merchant_name) }}" required maxlength="120">
      </label>
      <label>NMID
        <input type="text" name="nmid" value="{{ old('nmid', $method->nmid) }}" required maxlength="80">
      </label>
      <label>Kode terminal
        <input type="text" name="terminal_code" value="{{ old('terminal_code', $method->terminal_code) }}" maxlength="32">
      </label>
      @if($method->qris_image_path)
        <div>
          <p class="admin-note"><strong>Gambar QRIS aktif:</strong></p>
          <img src="{{ route('admin.payment-methods.qris', $method) }}" alt="QRIS {{ $method->merchant_name }}" style="max-width:260px;height:auto;border:1px solid #e2e8f0;border-radius:8px;padding:8px;background:#fff;">
        </div>
      @endif
      <label>Ganti gambar QRIS (opsional, JPG/PNG asli maks 5 MB — tidak dipotong/dikompresi)
        <input type="file" name="qris_image" accept="image/jpeg,image/png">
      </label>
    @else
      <label>Nama bank
        <input type="text" name="bank_name" value="{{ old('bank_name', $method->bank_name) }}" required maxlength="80">
      </label>
      <label>Nomor rekening
        <input type="text" name="account_number" value="{{ old('account_number', $method->account_number) }}" required maxlength="80">
      </label>
      <label>Nama pemilik rekening
        <input type="text" name="account_holder" value="{{ old('account_holder', $method->account_holder) }}" required maxlength="120">
      </label>
    @endif

    <label>Instruksi pembayaran
      <textarea name="instructions" rows="5" maxlength="3000">{{ old('instructions', $method->instructions) }}</textarea>
    </label>

    <label>Urutan tampil
      <input type="number" name="sort_order" value="{{ old('sort_order', $method->sort_order) }}" min="0" max="999">
    </label>

    <label style="display:flex;align-items:center;gap:.5rem;">
      <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $method->is_active))>
      Aktifkan metode pembayaran ini untuk kedua cabang
    </label>

    <div style="display:flex;gap:.75rem;margin-top:1rem;">
      <button type="submit" class="button primary">Simpan perubahan</button>
      <a href="{{ route('admin.payment-methods.index') }}" class="button">Batal</a>
    </div>
  </form>
</section>
@endsection
