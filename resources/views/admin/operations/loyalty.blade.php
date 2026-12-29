@extends('admin.layout')
@section('title','Poin loyalitas')
@section('content')
<div class="admin-title-row"><div><h1>Poin loyalitas</h1><p class="admin-description">Atur berapa poin yang didapat pelanggan dan nilainya saat ditukar.</p></div><a class="button" href="{{ route('admin.members.index') }}">Kembali</a></div>

<section class="admin-panel">
  <h2>Pengaturan poin</h2>
  <form method="post" action="{{ route('admin.members.loyalty.save') }}" class="admin-benefit-switch">
    @csrf
    <label class="admin-checkbox"><input type="checkbox" name="is_enabled" value="1" @checked(old('is_enabled', $settings->is_enabled))> Program poin aktif</label>
    <div class="admin-grid">
      <label>Poin per Rp10.000 belanja
        <input name="earn_points_per_10000" type="number" min="0" max="100000" value="{{ old('earn_points_per_10000', $settings->earn_points_per_10000) }}" required>
        <small class="admin-note">Contoh: 100 → belanja Rp100.000 mendapat 1.000 poin.</small>
      </label>
      <label>Nilai tukar (Rp per 100 poin)
        <input name="redeem_rupiah_per_100_points" type="number" min="0" max="100000" value="{{ old('redeem_rupiah_per_100_points', $settings->redeem_rupiah_per_100_points) }}" required>
        <small class="admin-note">Contoh: 1000 → 100 poin = Rp1.000 diskon.</small>
      </label>
      <label>Minimal poin ditukar
        <input name="min_redeem_points" type="number" min="1" max="1000000" value="{{ old('min_redeem_points', $settings->min_redeem_points) }}" required>
      </label>
      <label>Batas diskon poin (% dari subtotal)
        <input name="max_redeem_percent" type="number" min="0" max="100" value="{{ old('max_redeem_percent', $settings->max_redeem_percent) }}" required>
      </label>
    </div>
    <div class="admin-form-actions">
      <button class="button primary" type="submit">Simpan pengaturan</button>
    </div>
  </form>
</section>

<section class="admin-panel">
  <h2>Penyesuaian poin manual</h2>
  <form method="post" action="{{ route('admin.members.loyalty.adjust') }}" class="admin-benefit-switch">
    @csrf
    <div class="admin-grid">
      <label>ID Pelanggan
        <input name="customer_id" type="number" min="1" value="{{ old('customer_id') }}" required>
      </label>
      <label>Jumlah poin (boleh negatif)
        <input name="points" type="number" min="-1000000" max="1000000" step="1" value="{{ old('points') }}" required>
      </label>
      <label>Catatan
        <input name="note" maxlength="500" value="{{ old('note') }}">
      </label>
    </div>
    <div class="admin-form-actions">
      <button class="button primary" type="submit">Simpan penyesuaian</button>
    </div>
  </form>
</section>

<section class="admin-panel">
  <h2>Riwayat pergerakan poin terbaru</h2>
  @if($recent->isEmpty())
    <p class="admin-note">Belum ada pergerakan poin.</p>
  @else
  <div class="admin-table-scroll">
    <table class="admin-table">
      <thead><tr><th>Waktu</th><th>Pelanggan</th><th>Tipe</th><th>Poin</th><th>Saldo</th><th>Pesanan</th><th>Catatan</th></tr></thead>
      <tbody>
        @foreach($recent as $entry)
        <tr>
          <td class="admin-col-nowrap">{{ $entry->created_at->format('d M Y H:i') }}</td>
          <td>{{ $entry->customer?->name ?? '—' }} <small>#{{ $entry->customer_id }}</small></td>
          <td>{{ $entry->typeLabel() }}</td>
          <td class="admin-col-nowrap">{{ $entry->points > 0 ? '+' : '' }}{{ number_format($entry->points, 0, ',', '.') }}</td>
          <td class="admin-col-nowrap">{{ number_format($entry->balance_after, 0, ',', '.') }}</td>
          <td>{{ $entry->order?->order_number ?? '—' }}</td>
          <td>{{ $entry->note }}</td>
        </tr>
        @endforeach
      </tbody>
    </table>
  </div>
  @endif
</section>
@endsection
