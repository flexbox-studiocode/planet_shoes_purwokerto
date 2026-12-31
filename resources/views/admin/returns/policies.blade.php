@extends('admin.layout')
@section('title','Kebijakan Retur & WhatsApp CS')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Kebijakan Retur &amp; WhatsApp CS Pusat</h1>
    <p class="admin-description">Urutan prioritas kebijakan: (1) Hukum &amp; hak konsumen, (2) Kebijakan pusat Planet Shoes, (3) Aturan kategori, (4) Pengaturan cabang, (5) Hasil inspeksi fisik. Pengaturan cabang tidak boleh mengurangi hak konsumen yang dilindungi hukum.</p>
  </div>
  <a class="button" href="{{ route('admin.returns.index') }}">Kembali</a>
</div>

<section class="admin-panel">
  <h2>Nomor WhatsApp Customer Service Pusat</h2>
  <form method="post" action="{{ route('admin.returns.whatsapp.update') }}" class="admin-form" style="max-width:460px;">
    @csrf
    <label>Nomor WhatsApp CS (format 628... atau 08...)
      <input type="text" name="support_whatsapp_number" value="{{ old('support_whatsapp_number', $whatsappNumber) }}" placeholder="6281234567890">
    </label>
    <p class="admin-note">Website tetap menjadi sumber utama data tiket pengaduan. Tautan WhatsApp digunakan untuk konsultasi lanjutan dan tidak otomatis menyinkronkan isi chat.</p>
    <button class="button primary">Simpan nomor WhatsApp</button>
  </form>
</section>

<section class="admin-panel">
  <h2>Tambah Kebijakan Retur</h2>
  <form method="post" action="{{ route('admin.returns.policies.store') }}" class="admin-form">
    @csrf
    <div class="admin-grid">
      <label>Nama kebijakan<input name="name" required maxlength="120" placeholder="Kebijakan Pusat Planet Shoes"></label>
      <label>Cakupan
        <select name="scope" required>
          <option value="central">Pusat</option>
          <option value="category">Kategori produk</option>
          <option value="branch">Cabang khusus</option>
        </select>
      </label>
    </div>
    <div class="admin-grid">
      <label>Kategori (opsional)<select name="category_id"><option value="">—</option>@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
      <label>Cabang (opsional)<select name="branch_id"><option value="">—</option>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
    </div>
    <label>Batas hari retur (opsional — kosongkan bila tidak menetapkan batas universal)<input type="number" name="return_window_days" min="1" max="365"></label>
    <label>Catatan ketentuan kondisi barang/kemasan<textarea name="condition_notes" rows="2"></textarea></label>
    <label>Catatan perlindungan hak konsumen<textarea name="legal_floor_note" rows="2"></textarea></label>
    <div style="display:flex;gap:1rem;flex-wrap:wrap;">
      <label><input type="checkbox" name="allow_return" value="1" checked> Izinkan retur</label>
      <label><input type="checkbox" name="allow_exchange" value="1" checked> Izinkan penukaran</label>
      <label><input type="checkbox" name="require_original_packaging" value="1"> Wajib kemasan asli</label>
      <label><input type="checkbox" name="require_purchase_proof" value="1" checked> Wajib bukti pembelian</label>
      <label><input type="checkbox" name="require_damage_evidence" value="1" checked> Wajib bukti foto</label>
    </div>
    <button class="button primary" style="margin-top:.75rem;">Simpan kebijakan</button>
  </form>
</section>

<section class="admin-list">
  <div class="admin-table-scroll">
    <table class="admin-table">
      <thead><tr><th>Nama</th><th>Cakupan</th><th>Batas hari</th><th>Retur / Tukar</th><th>Status</th></tr></thead>
      <tbody>
      @forelse($policies as $p)
        <tr>
          <td><strong>{{ $p->name }}</strong></td>
          <td>{{ $p->scope }} @if($p->category) · {{ $p->category->name }} @endif @if($p->branch) · {{ $p->branch->name }} @endif</td>
          <td>{{ $p->return_window_days ? $p->return_window_days.' hari' : 'Fleksibel' }}</td>
          <td>{{ $p->allow_return ? 'Retur' : '—' }} / {{ $p->allow_exchange ? 'Tukar' : '—' }}</td>
          <td><span class="admin-badge {{ $p->is_active ? 'green' : '' }}">{{ $p->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
        </tr>
      @empty
        <tr><td colspan="5" class="empty">Belum ada kebijakan retur tersimpan.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</section>
@endsection
