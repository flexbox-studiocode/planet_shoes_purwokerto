@extends('admin.layout')
@section('title', 'Pengiriman')
@section('content')
<div class="admin-title-row"><div><h1>Pengiriman</h1><p class="admin-description">Pesanan lunas yang menunggu atau sudah memiliki nomor resi.</p></div><a class="button" href="{{ route('admin.orders.index') }}">Semua pesanan</a></div>
<section class="admin-list">
<nav class="admin-tabs" aria-label="Status pengiriman">
  <a href="{{ route('admin.shipments.index', array_filter(['q' => request('q'), 'status' => request('status')])) }}" @if(!request('shipment')) aria-current="page" @endif>Semua</a>
  <a href="{{ route('admin.shipments.index', array_filter(['shipment' => 'pending', 'q' => request('q'), 'status' => request('status')])) }}" @if(request('shipment') === 'pending') aria-current="page" @endif>Belum ada resi ({{ $counts['pending'] }})</a>
  <a href="{{ route('admin.shipments.index', array_filter(['shipment' => 'shipped', 'q' => request('q'), 'status' => request('status')])) }}" @if(request('shipment') === 'shipped') aria-current="page" @endif>Sudah ada resi ({{ $counts['shipped'] }})</a>
</nav>
<form method="get" class="admin-filters">
  <label>Cari pesanan<input aria-label="Cari pesanan" name="q" type="search" value="{{ request('q') }}" placeholder="Nomor pesanan, penerima, atau resi..."></label>
  <select aria-label="Status pesanan" name="status"><option value="">Semua status</option>@foreach(\App\Enums\OrderStatus::cases() as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>@endforeach</select>
  <input type="hidden" name="shipment" value="{{ request('shipment') }}">
  <button class="button" type="submit">Filter</button>
</form>
<div class="admin-table-scroll">
<table class="admin-table"><thead><tr><th>Nomor pesanan</th><th>Penerima</th><th>Status pesanan</th><th>Kurir / layanan</th><th>Nomor resi</th><th>Tanggal kirim</th><th><span class="sr-only">Aksi</span></th></tr></thead><tbody>
@forelse($orders as $order)
  <tr>
    <td>{{ $order->order_number }}</td>
    <td>{{ $order->recipient_name }}</td>
    <td><span class="admin-badge {{ $order->order_status->value === 'shipped' ? 'green' : 'yellow' }}">{{ $order->order_status->label() }}</span></td>
    <td>{{ $order->shipment?->provider ?? $order->shipping_provider ?? '—' }}<small>{{ $order->shipment?->service ?? $order->shipping_service }}</small></td>
    <td>{{ $order->shipment?->tracking_number ?? '—' }}</td>
    <td>{{ $order->shipment?->shipped_at?->format('d M Y H:i') ?? '—' }}</td>
    <td><a href="{{ route('admin.orders.show', $order) }}">{{ $order->shipment ? 'Lihat / ubah resi' : 'Input resi' }}</a></td>
  </tr>
@empty
  <tr><td colspan="7" class="empty">Belum ada pesanan lunas untuk dikirim.</td></tr>
@endforelse
</tbody></table>
</div>
@include('admin.partials.pagination', ['records' => $orders])
</section>
<p class="admin-note">Nomor resi diinput admin pada halaman detail pesanan. Tidak ada pelacakan otomatis kurir.</p>
@endsection