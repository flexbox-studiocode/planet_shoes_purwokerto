@extends('admin.layout')
@section('title','Retur & Penukaran')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Retur &amp; Penukaran</h1>
    <p class="admin-description">Kelola pengajuan retur dan penukaran produk sesuai cabang. Barang retur tidak masuk stok tersedia sebelum inspeksi fisik disetujui.</p>
  </div>
  @if(auth()->user()->canManage('manage-settings'))
    <a class="button" href="{{ route('admin.returns.policies') }}">Kebijakan retur &amp; WA CS</a>
  @endif
</div>

<section class="admin-list">
  <form method="get" class="admin-filters">
    <select name="type">
      <option value="">Semua jenis</option>
      <option value="return" @selected(request('type')==='return')>Retur</option>
      <option value="exchange" @selected(request('type')==='exchange')>Penukaran</option>
    </select>
    <select name="status">
      <option value="">Semua status</option>
      @foreach(\App\Models\ReturnRequest::STATUS_LABELS as $key => $label)
        <option value="{{ $key }}" @selected(request('status')===$key)>{{ $label }}</option>
      @endforeach
    </select>
    <button class="button">Filter</button>
  </form>

  <div class="admin-table-scroll">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Nomor</th>
          <th>Pesanan &amp; Cabang</th>
          <th>Pelanggan</th>
          <th>Jenis</th>
          <th>Status</th>
          <th>Selisih harga</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
      @forelse($requests as $req)
        <tr>
          <td><strong>{{ $req->request_number }}</strong><small style="display:block;">{{ $req->created_at?->format('d M Y H:i') }}</small></td>
          <td>{{ $req->order?->order_number }}<small style="display:block;">{{ $req->branch?->name }}</small></td>
          <td>{{ $req->customer?->name }}</td>
          <td>{{ $req->isExchange() ? 'Penukaran' : 'Retur' }}</td>
          <td><span class="admin-badge">{{ $req->statusLabel() }}</span></td>
          <td>Rp{{ number_format((float)$req->price_difference, 0, ',', '.') }}</td>
          <td><a class="button" href="{{ route('admin.returns.show', $req) }}">Kelola</a></td>
        </tr>
      @empty
        <tr><td colspan="7" class="empty">Belum ada pengajuan retur atau penukaran.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  @include('admin.partials.pagination', ['records' => $requests])
</section>
<p class="admin-note">Tidak ada refund tunai otomatis di storefront. Jika pengembalian dana disepakati atau diwajibkan hukum, catat prosesnya secara manual oleh admin di halaman detail pengajuan.</p>
@endsection
