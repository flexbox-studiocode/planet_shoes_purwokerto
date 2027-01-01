@extends('admin.layout')
@section('title', 'Dashboard')
@section('content')
@php
  $singleDay = $from->isSameDay($to);
  $isToday = $singleDay && $from->isSameDay($today);
  $isYesterday = $singleDay && $from->isSameDay($today->copy()->subDay());
  $periodLabel = $isToday ? 'hari ini' : ($isYesterday ? 'kemarin' : '');
@endphp
<div class="admin-title-row admin-dashboard-heading">
  <div>
    <h1>Dashboard</h1>
    <p class="admin-description">
      @if($singleDay)
        {{ $from->translatedFormat('l') }}, {{ $from->translatedFormat('d M Y') }}
      @else
        {{ $from->translatedFormat('d M Y') }} – {{ $to->translatedFormat('d M Y') }}
      @endif
      · WIB
    </p>
  </div>
  <nav class="admin-period" aria-label="Periode ringkasan">
    <a href="{{ route('admin.dashboard') }}" @if($isToday) aria-current="page" @endif>Hari ini</a>
    <a href="{{ route('admin.dashboard', ['period' => 'yesterday']) }}" @if($isYesterday) aria-current="page" @endif>Kemarin</a>
  </nav>
</div>
<details class="admin-date-disclosure" @if(!$isToday && !$isYesterday) open @endif>
<summary>Pilih rentang tanggal</summary>
<form class="admin-range" action="{{ route('admin.dashboard') }}" method="get" aria-label="Rentang tanggal ringkasan">
  <label>Tanggal awal
    <input type="date" name="from" required max="{{ $today->toDateString() }}" value="{{ old('from', $from->toDateString()) }}">
  </label>
  <label>Tanggal akhir
    <input type="date" name="to" required max="{{ $today->toDateString() }}" value="{{ old('to', $to->toDateString()) }}">
  </label>
  <button class="button primary" type="submit">Tampilkan ringkasan</button>
</form>
</details>
@if($orderCount !== null)
  <div class="admin-cards admin-daily-summary">
    <article>
      <h2>Pesanan masuk</h2>
      <p>{{ $orderCount }}</p>
      <small>{{ $ordersPendingPayment ? $ordersPendingPayment.' masih menunggu pembayaran' : 'Tidak ada yang menunggu pembayaran' }}</small>
    </article>
    <article>
      <h2>Penjualan dari pesanan lunas</h2>
      <p>Rp{{ number_format((float)$revenue, 0, ',', '.') }}</p>
      <small>Termasuk ongkir, tanpa pesanan batal</small>
    </article>
  </div>
@endif
<div class="admin-columns">
  <section class="admin-panel"><h2>Perlu ditangani sekarang</h2>
    <ul class="admin-action-list">
      @if($paymentsUnderReview !== null)
        <li><strong class="admin-action-count">{{ $paymentsUnderReview }}</strong><div><span>Pembayaran menunggu verifikasi</span><small>{{ $paymentsRejected ?? 0 }} ditolak · {{ $paymentsExpired ?? 0 }} kedaluwarsa</small></div><a href="{{ route('admin.payments.index',['status'=>'under_review']) }}">Verifikasi</a></li>
      @endif
      @if($ordersProcessing !== null)
        <li><strong class="admin-action-count">{{ $ordersProcessing }}</strong><div><span>Pesanan siap diproses</span></div><a href="{{ route('admin.orders.index',['status'=>'processing']) }}">Proses</a></li>
        <li><strong class="admin-action-count">{{ $ordersReadyToShip }}</strong><div><span>Pesanan siap dikirim</span></div><a href="{{ route('admin.orders.index',['status'=>'ready_to_ship']) }}">Periksa</a></li>
      @endif
      @if($shipmentsFailed !== null && $shipmentsFailed > 0)
        <li><strong class="admin-action-count">{{ $shipmentsFailed }}</strong><div><span>Pengiriman Biteship gagal</span><small>Perlu retry manual idempoten</small></div><a href="{{ route('admin.shipments.history',['type'=>'failed']) }}">Retry</a></li>
      @endif
      @if($lowStock !== null)<li><strong class="admin-action-count">{{ $lowStock }}</strong><div><span>Varian stok menipis</span><small>Stok tersisa 1–4 unit · {{ $reservedUnits ?? 0 }} unit direservasi</small></div><a href="{{ route('admin.inventory.index') }}">Periksa</a></li>@endif
      @if($openComplaints !== null)<li><strong class="admin-action-count">{{ $openComplaints }}</strong><div><span>Tiket pengaduan terbuka</span></div><a href="{{ route('admin.complaints.index') }}">Tindak lanjuti</a></li>@endif
      @if($openReturns !== null)<li><strong class="admin-action-count">{{ $openReturns }}</strong><div><span>Pengajuan retur / penukaran aktif</span></div><a href="{{ route('admin.returns.index') }}">Kelola</a></li>@endif
    </ul>
  </section>
  <section class="admin-panel">
    <div class="admin-panel-head"><h2>Aktivitas terbaru {{ $periodLabel }}</h2>@if(auth()->user()->canManage('view-order-logs'))<a href="{{ route('admin.settings.activity') }}">Lihat log</a>@endif</div>
    <ul class="admin-timeline">
    @foreach($orderActivity as $history)<li><strong>{{ $history->created_at->translatedFormat($singleDay ? 'H:i' : 'd M Y, H:i') }} · {{ \App\Enums\OrderStatus::tryFrom($history->to_status)?->label() ?? $history->to_status }}</strong><small>{{ $history->order?->order_number }}</small></li>@endforeach
    @foreach($stockActivity as $movement)<li><strong>{{ $movement->created_at->translatedFormat($singleDay ? 'H:i' : 'd M Y, H:i') }} · Stok diperbarui</strong><small>{{ $movement->variant?->sku }} · {{ $movement->quantity_delta }}</small></li>@endforeach
    @if($orderActivity->isEmpty() && $stockActivity->isEmpty())<li>Tidak ada aktivitas pada periode ini.</li>@endif
    </ul>
  </section>
</div>
@if($orderCount !== null)
<section class="admin-list">
  <div class="admin-title-row admin-list-heading">
    <h2>Pesanan {{ $periodLabel ?: 'terbaru' }}</h2>
    <a href="{{ route('admin.orders.index', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Lihat semua ({{ $orderCount }})</a>
  </div>
@include('admin.partials.order-table',['orders'=>$recentOrders])
</section>
@endif
@endsection
