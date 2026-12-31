@extends('admin.layout')
@section('title','Metode Pembayaran Pusat')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Metode Pembayaran Pusat</h1>
    <p class="admin-description">Kelola QRIS statis resmi dan rekening bank pusat yang digunakan bersama oleh cabang Purwokerto dan Purbalingga. Perubahan tidak mengubah snapshot transaksi lama.</p>
  </div>
  <a class="button" href="{{ route('admin.payments.index') }}">Daftar pembayaran</a>
</div>

<section class="admin-list">
  <div class="admin-table-scroll">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Urutan</th>
          <th>Metode</th>
          <th>Kode</th>
          <th>Detail</th>
          <th>Status</th>
          <th>Terakhir diubah</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
      @forelse($methods as $method)
        <tr>
          <td>{{ $method->sort_order }}</td>
          <td>
            <strong>{{ $method->name }}</strong>
            <small>{{ $method->isQris() ? 'QRIS Statis' : 'Transfer Bank' }}</small>
          </td>
          <td><code>{{ $method->code }}</code></td>
          <td>
            @if($method->isQris())
              <div>Merchant: <strong>{{ $method->merchant_name }}</strong></div>
              <small>NMID: {{ $method->nmid }} · Terminal: {{ $method->terminal_code ?? '—' }}</small>
            @else
              <div>{{ $method->bank_name }} · <strong>{{ $method->account_number }}</strong></div>
              <small>a.n. {{ $method->account_holder }}</small>
            @endif
          </td>
          <td>
            <span class="admin-badge {{ $method->is_active ? 'green' : '' }}">{{ $method->is_active ? 'Aktif' : 'Nonaktif' }}</span>
          </td>
          <td>
            {{ $method->updated_at?->format('d M Y H:i') ?? '—' }}
            @if($method->updater)<small>{{ $method->updater->name }}</small>@endif
          </td>
          <td>
            <a class="button" href="{{ route('admin.payment-methods.edit', $method) }}">Ubah</a>
          </td>
        </tr>
      @empty
        <tr><td colspan="7" class="empty">Belum ada metode pembayaran dikonfigurasi. Jalankan <code>PaymentMethodSeeder</code>.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</section>
<p class="admin-note">Hanya Super Admin yang dapat mengubah konfigurasi rekening bank pusat dan gambar QRIS. Setiap perubahan dicatat pada Audit Log.</p>
@endsection
