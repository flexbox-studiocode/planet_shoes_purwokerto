@extends('admin.layout')
@section('title', 'Histori Pengiriman')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Histori Pengiriman</h1>
    <p class="admin-description">Riwayat pengiriman reguler &amp; Instant sesuai cabang akun.</p>
  </div>
  <div class="admin-actions">
    <a class="button" href="{{ route('admin.shipments.index') }}">Pengiriman Reguler</a>
    @if(auth()->user()?->canManage('view-instant-delivery'))
      <a class="button" href="{{ route('admin.instant.index') }}">Instant Planet Shoes</a>
    @endif
  </div>
</div>

<section class="admin-panel">
  <form method="get" class="admin-toolbar">
    <select name="type">
      <option value="">Semua jenis pengiriman</option>
      <option value="regular" @selected(request('type') === 'regular')>Reguler / Ekspedisi</option>
      <option value="failed" @selected(request('type') === 'failed')>Gagal dibuat (perlu retry)</option>
      @if(auth()->user()?->canManage('view-instant-delivery'))
        <option value="instant" @selected(request('type') === 'instant')>Instant Planet Shoes</option>
      @endif
    </select>
    <button type="submit" class="button">Filter</button>
  </form>

  <div class="admin-table-scroll">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Pesanan</th>
          <th>Jenis &amp; Layanan</th>
          <th>Resi / Petugas</th>
          <th>Status</th>
          <th>Diperbarui</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        @forelse($shipments as $shipment)
          <tr>
            <td><strong>{{ $shipment->order?->order_number ?? '—' }}</strong><small>{{ $shipment->branch?->name }}</small></td>
            <td>{{ $shipment->isInstant() ? 'Instant Planet Shoes' : ($shipment->courier_name ?: $shipment->provider) }}<small>{{ $shipment->service }}</small></td>
            <td>{{ $shipment->isInstant() ? ($shipment->assigned_courier_name ?? 'Kurir internal') : ($shipment->tracking_number ?: $shipment->waybill_id ?: '—') }}</td>
            <td><span class="admin-tag">{{ $shipment->isInstant() ? $shipment->instantStatusLabel() : ($shipment->shipping_status ?? $shipment->creation_status ?? '—') }}</span>
              @if($shipment->actual_shipping_cost !== null)<small style="display:block;">Aktual: Rp{{ number_format((float)$shipment->actual_shipping_cost, 0, ',', '.') }}</small>@endif
              @if($shipment->apiLogs->isNotEmpty())<small style="display:block;">{{ $shipment->apiLogs->count() }} log API</small>@endif
            </td>
            <td>{{ $shipment->updated_at?->format('d M Y H:i') }}</td>
            <td style="display:flex;gap:.4rem;flex-wrap:wrap;">
              @if($shipment->order)
                <a class="button" href="{{ $shipment->isInstant() && auth()->user()?->canManage('view-instant-delivery') ? route('admin.instant.show', $shipment->order) : route('admin.orders.show', $shipment->order) }}">Detail</a>
                @if(! $shipment->isInstant() && $shipment->canRetryCreation() && auth()->user()?->canManage('manage-orders'))
                  <form method="post" action="{{ route('admin.orders.shipment.retry', $shipment->order) }}">@csrf<button class="button primary" type="submit">Retry</button></form>
                @endif
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="6" class="muted">Belum ada histori pengiriman.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  {{ $shipments->links() }}
</section>
@endsection
