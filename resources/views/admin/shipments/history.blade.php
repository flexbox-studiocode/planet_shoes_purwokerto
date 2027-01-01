@extends('admin.layout')
@section('title', 'Histori Pengiriman')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Histori Pengiriman</h1>
    <p class="admin-description">Riwayat pengiriman eksternal (Biteship/ekspedisi) dan Instant Planet Shoes sesuai cabang akun.</p>
  </div>
  <div class="admin-actions">
    <a class="button" href="{{ route('admin.shipments.index') }}">Pengiriman Reguler</a>
    @if(auth()->user()?->canManage('view-instant-delivery'))
      <a class="button" href="{{ route('admin.instant.index') }}">Instant Planet Shoes</a>
    @endif
  </div>
</div>

<div class="admin-cards shipment-stats" aria-label="Ringkasan status pengiriman">
  @php
    $statCards = [
      'total' => ['label' => 'Total Pengiriman', 'tone' => 'grey', 'status' => null],
      'waiting' => ['label' => 'Menunggu', 'tone' => 'orange', 'status' => 'waiting'],
      'processing' => ['label' => 'Diproses', 'tone' => 'blue', 'status' => 'processing'],
      'shipping' => ['label' => 'Dalam Pengiriman', 'tone' => 'purple', 'status' => 'shipping'],
      'success' => ['label' => 'Terkirim', 'tone' => 'green', 'status' => 'success'],
      'failed' => ['label' => 'Gagal', 'tone' => 'red', 'status' => 'failed'],
    ];
  @endphp
  @foreach($statCards as $key => $card)
    @php
      $cardQuery = request()->except(['status', 'page']);
      if ($card['status'] !== null) {
          $cardQuery['status'] = $card['status'];
      }
    @endphp
    <article class="shipment-stat-card {{ request('status') === $card['status'] && ($card['status'] !== null || ! request()->filled('status')) ? 'is-active' : '' }}">
      <h2><span class="shipment-stat-dot tone-{{ $card['tone'] }}" aria-hidden="true"></span>{{ $card['label'] }}</h2>
      <p>{{ number_format((int) ($stats[$key] ?? 0), 0, ',', '.') }}</p>
      <small><a href="{{ route('admin.shipments.history', $cardQuery) }}">Lihat {{ strtolower($card['label']) }}</a></small>
    </article>
  @endforeach
</div>

<section class="admin-list shipment-history-panel">
  <form method="get" class="admin-filters shipment-history-filters" aria-label="Filter histori pengiriman">
    <label>Cari pesanan, pelanggan, resi, atau petugas
      <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Nomor pesanan, nama, resi, petugas...">
    </label>
    <label>Jenis pengiriman
      <select name="type">
        <option value="">Semua jenis</option>
        <option value="regular" @selected(($filters['type'] ?? '') === 'regular')>Reguler / Biteship</option>
        <option value="instant" @selected(($filters['type'] ?? '') === 'instant')>Instant Planet Shoes</option>
        <option value="failed" @selected(($filters['type'] ?? '') === 'failed')>Gagal dibuat (perlu retry)</option>
      </select>
    </label>
    <label>Kurir
      <select name="courier">
        <option value="">Semua kurir</option>
        @foreach($courierOptions as $courier)
          <option value="{{ $courier }}" @selected(($filters['courier'] ?? '') === $courier)>{{ $courier }}</option>
        @endforeach
      </select>
    </label>
    <label>Status
      <select name="status">
        <option value="">Semua status</option>
        @foreach(\App\Models\Shipment::STATUS_GROUPS as $groupKey => $groupLabel)
          <option value="{{ $groupKey }}" @selected(($filters['status'] ?? '') === $groupKey)>{{ $groupLabel }}</option>
        @endforeach
      </select>
    </label>
    <label>Dari tanggal
      <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}">
    </label>
    <label>Sampai tanggal
      <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}">
    </label>
    <button type="submit" class="button primary">Terapkan</button>
    <a class="button" href="{{ route('admin.shipments.history') }}">Reset</a>
  </form>

  <div class="admin-table-scroll">
    <table class="admin-table shipment-history-table">
      <thead>
        <tr>
          <th>Pesanan</th>
          <th>Pelanggan</th>
          <th>Cabang</th>
          <th>Jenis</th>
          <th>Kurir</th>
          <th>Layanan</th>
          <th>Resi / Petugas</th>
          <th>Ongkir</th>
          <th>Status</th>
          <th>Diperbarui</th>
          <th>Detail</th>
        </tr>
      </thead>
      <tbody>
        @forelse($shipments as $shipment)
          @php
            $order = $shipment->order;
            $isInstant = $shipment->isInstant();
            $isContactPerson = $isInstant
              ? ($shipment->assigned_courier_name ?: 'Kurir internal')
              : ($shipment->tracking_number ?: $shipment->waybill_id ?: '—');
            $shippingCost = $shipment->shipping_fee ?? $order?->shipping_cost;
            $statusLabel = $shipment->statusLabel();
            $rawStatus = $shipment->rawStatus();
            $detailUrl = route('admin.shipments.history.show', $shipment);
          @endphp
          <tr>
            <td data-label="Pesanan">
              <div class="shipment-cell">
                <strong>{{ $order?->order_number ?? '—' }}</strong>
                <small>{{ $order?->placed_at?->format('d M Y, H:i') ?? '—' }}</small>
                <small>Status pesanan: {{ $order?->order_status?->label() ?? '—' }}</small>
              </div>
            </td>
            <td data-label="Pelanggan">
              <div class="shipment-cell">
                <strong>{{ $order?->recipient_name ?? $order?->customer?->name ?? '—' }}</strong>
                <small>{{ $order?->recipient_phone ?? '—' }}</small>
              </div>
            </td>
            <td data-label="Cabang">
              <div class="shipment-cell">
                <strong>{{ $shipment->branch?->name ?? '—' }}</strong>
              </div>
            </td>
            <td data-label="Jenis">
              <div class="shipment-cell">
                <span class="admin-badge {{ $isInstant ? 'yellow' : 'blue' }}">{{ $isInstant ? 'Instant Planet Shoes' : 'Biteship / Ekspedisi' }}</span>
                <small>{{ $isInstant ? 'Kurir internal · tanpa resi' : ($shipment->provider ?: '—') }}</small>
              </div>
            </td>
            <td data-label="Kurir">
              <div class="shipment-cell">
                <strong>{{ $shipment->courier_name ?: ($isInstant ? 'Planet Shoes' : ($shipment->provider ?: '—')) }}</strong>
                @if($shipment->courier_code)<small>{{ $shipment->courier_code }}</small>@endif
              </div>
            </td>
            <td data-label="Layanan">
              <div class="shipment-cell">
                <span>{{ $shipment->service ?: $shipment->courier_service_name ?: '—' }}</span>
                @if($shipment->courier_service_code)<small>{{ $shipment->courier_service_code }}</small>@endif
              </div>
            </td>
            <td data-label="{{ $isInstant ? 'Petugas' : 'Resi' }}">
              <div class="shipment-cell">
                <strong>{{ $isContactPerson }}</strong>
                @if($isInstant)
                  @if($shipment->assigned_courier_phone)<small>{{ $shipment->assigned_courier_phone }}</small>@endif
                @elseif($shipment->waybill_id && $shipment->tracking_number && $shipment->waybill_id !== $shipment->tracking_number)
                  <small>Waybill: {{ $shipment->waybill_id }}</small>
                @endif
              </div>
            </td>
            <td data-label="Ongkir">
              <div class="shipment-cell">
                <strong>Rp{{ number_format((float) ($shippingCost ?? 0), 0, ',', '.') }}</strong>
                @if($shipment->actual_shipping_cost !== null)
                  <small>Aktual: Rp{{ number_format((float) $shipment->actual_shipping_cost, 0, ',', '.') }}</small>
                @endif
              </div>
            </td>
            <td data-label="Status">
              <div class="shipment-cell">
                <span class="{{ \App\Support\StatusPresentation::adminShipmentBadge($shipment->statusGroup()) }}">{{ $statusLabel }}</span>
                <small>{{ $isInstant ? 'Instant' : 'Biteship' }} · {{ $rawStatus }}</small>
                @if($shipment->creation_status === \App\Models\Shipment::CREATION_FAILED && $shipment->creation_error)
                  <small class="shipment-error-text">{{ \Illuminate\Support\Str::limit($shipment->creation_error, 90) }}</small>
                @endif
              </div>
            </td>
            <td data-label="Diperbarui">
              <div class="shipment-cell">
                <span>{{ $shipment->updated_at?->format('d M Y H:i') ?? '—' }}</span>
                @if($shipment->tracking_synced_at)<small>Sync: {{ $shipment->tracking_synced_at->format('d M Y H:i') }}</small>@endif
              </div>
            </td>
            <td data-label="Detail">
              <div class="shipment-cell shipment-cell-actions">
                <a class="button" href="{{ $detailUrl }}">Detail</a>
                @if(! $isInstant && $shipment->canRetryCreation() && auth()->user()?->canManage('manage-orders'))
                  <form method="post" action="{{ route('admin.orders.shipment.retry', $order) }}">
                    @csrf
                    <button class="button primary" type="submit">Retry</button>
                  </form>
                @endif
              </div>
            </td>
          </tr>
        @empty
          <tr class="shipment-empty-row">
            <td colspan="11" class="empty">Belum ada histori pengiriman yang sesuai filter.</td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>
  @include('admin.partials.pagination', ['records' => $shipments])
</section>
<p class="admin-note">Status eksternal (Biteship/ekspedisi) dan status internal Instant Planet Shoes ditampilkan terpisah dengan kode status asli tetap dipertahankan. Data dibatasi sesuai cabang akun admin.</p>
@endsection
