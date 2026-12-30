@extends('admin.layout')
@section('title', 'Instant Planet Shoes (Purwokerto)')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Instant Planet Shoes</h1>
    <p class="admin-description">Pengaturan operasional &amp; pengelolaan pengantaran internal khusus cabang {{ $branch->name }} ({{ $branch->code() }}).</p>
  </div>
  <a class="button" href="{{ route('admin.shipments.history', ['type' => 'instant']) }}">Histori Instant</a>
</div>

<section class="admin-panel">
  <h2>Pengaturan Operasional Instant (Purwokerto)</h2>
  <p class="admin-note">
    Origin terverifikasi: <code>{{ $branch->latitude }}, {{ $branch->longitude }}</code> · {{ $branch->address }} · Versi konfigurasi #{{ $branch->instant_config_version ?? 1 }}
  </p>
  @if(auth()->user()?->canManage('manage-instant-delivery'))
  <form method="post" action="{{ route('admin.instant.settings.update') }}" class="admin-form">
    @csrf
    <label class="check">
      <input type="checkbox" name="instant_delivery_enabled" value="1" @checked(old('instant_delivery_enabled', $branch->instant_delivery_enabled))>
      Aktifkan layanan Instant Planet Shoes (gratis ongkir khusus Purwokerto)
    </label>
    <div class="admin-grid">
      <label>Radius maksimal (km)
        <input type="number" name="instant_delivery_radius_km" min="1" max="50" required value="{{ old('instant_delivery_radius_km', $branch->instant_delivery_radius_km ?? 15) }}">
      </label>
      <label>Estimasi operasional (tampil di checkout)
        <input type="text" name="instant_eta_text" maxlength="120" value="{{ old('instant_eta_text', $branch->instant_eta_text) }}" placeholder="Contoh: Estimasi 1–3 jam pada jam operasional toko">
      </label>
    </div>
    <div class="admin-grid">
      <label>Jam buka (WIB, JJ:MM)
        <input type="time" name="instant_open_time" value="{{ old('instant_open_time', $branch->instant_open_time) }}">
      </label>
      <label>Jam tutup (WIB, JJ:MM)
        <input type="time" name="instant_close_time" value="{{ old('instant_close_time', $branch->instant_close_time) }}">
      </label>
      <label>Batas pemesanan / cutoff (WIB, JJ:MM)
        <input type="time" name="instant_cutoff_time" value="{{ old('instant_cutoff_time', $branch->instant_cutoff_time) }}">
      </label>
    </div>
    <div class="admin-form-actions">
      <button type="submit" class="button primary">Simpan pengaturan Instant</button>
    </div>
  </form>
  @endif
</section>

<section class="admin-panel">
  <h2>Daftar Pesanan Instant</h2>
  <form method="get" class="admin-toolbar">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari nomor pesanan, penerima, atau petugas…">
    <select name="instant_status">
      <option value="">Semua status Instant</option>
      @foreach($statusLabels as $code => $label)
        <option value="{{ $code }}" @selected(request('instant_status') === $code)>{{ $label }}</option>
      @endforeach
    </select>
    <button type="submit" class="button">Filter</button>
  </form>

  <div class="admin-table-scroll">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Pesanan</th>
          <th>Penerima &amp; Jarak</th>
          <th>Petugas Internal</th>
          <th>Status Instant</th>
          <th>Pembayaran</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        @forelse($orders as $order)
          @php
            $ship = $order->shipment;
            $st = $ship?->shipping_status ?: \App\Models\Shipment::INSTANT_PENDING;
            $dist = $order->shipping_rate_snapshot['distance_km'] ?? null;
          @endphp
          <tr>
            <td><strong>{{ $order->order_number }}</strong><small>{{ $order->placed_at?->format('d M Y H:i') }}</small></td>
            <td>
              <strong>{{ $order->recipient_name }}</strong>
              <small>{{ $order->district }}, {{ $order->city }}@if($dist !== null) · {{ number_format((float)$dist, 1, ',', '.') }} km @endif</small>
            </td>
            <td>{{ $ship?->assigned_courier_name ?? 'Belum ditugaskan' }}@if($ship?->assigned_courier_phone)<small>{{ $ship->assigned_courier_phone }}</small>@endif</td>
            <td><span class="admin-tag">{{ $statusLabels[$st] ?? $st }}</span></td>
            <td><span class="{{ \App\Support\StatusPresentation::adminPaymentBadge($order->payment_status) }}">{{ $order->payment_status->label() }}</span></td>
            <td><a class="button" href="{{ route('admin.instant.show', $order) }}">Kelola</a></td>
          </tr>
        @empty
          <tr><td colspan="6" class="muted">Belum ada pesanan Instant Planet Shoes.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  {{ $orders->links() }}
</section>
@endsection
