@extends('admin.layout')
@section('title', 'Dashboard')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Dashboard</h1>
    <p class="admin-description">{{ $date->translatedFormat('l') }}, {{ $date->translatedFormat('d M Y') }} · WIB</p>
  </div>
  <nav class="admin-period" aria-label="Periode ringkasan">
    <a href="{{ route('admin.dashboard') }}" @if(!$yesterday) aria-current="page" @endif>Hari ini</a>
    <a href="{{ route('admin.dashboard', ['period' => 'yesterday']) }}" @if($yesterday) aria-current="page" @endif>Kemarin</a>
  </nav>
</div>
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
      @if($ordersProcessing !== null)
        <li><strong class="admin-action-count">{{ $ordersProcessing }}</strong><div><span>Pesanan siap diproses</span></div><a href="{{ route('admin.orders.index',['status'=>'processing']) }}">Proses</a></li>
        <li><strong class="admin-action-count">{{ $ordersReadyToShip }}</strong><div><span>Pesanan siap dikirim</span></div><a href="{{ route('admin.orders.index',['status'=>'ready_to_ship']) }}">Periksa</a></li>
      @endif
      @if($lowStock !== null)<li><strong class="admin-action-count">{{ $lowStock }}</strong><div><span>Varian stok menipis</span><small>Stok tersisa 1–4 unit</small></div><a href="{{ route('admin.inventory.index') }}">Periksa</a></li>@endif
      @if(auth()->user()->canManage('manage-support'))<li><strong class="admin-action-count">—</strong><div><span>Pengaduan belum terintegrasi</span><small>Modul tiket pengaduan belum tersedia.</small></div><a href="{{ route('admin.complaints.index') }}">Lihat modul</a></li>@endif
    </ul>
  </section>
  <section class="admin-panel">
    <div class="admin-panel-head"><h2>Aktivitas terbaru {{ $yesterday ? 'kemarin' : 'hari ini' }}</h2>@if(auth()->user()->canManage('view-order-logs'))<a href="{{ route('admin.settings.activity') }}">Lihat log</a>@endif</div>
    <ul class="admin-timeline">
    @foreach($orderActivity as $history)<li><strong>{{ $history->created_at->format('H:i') }} · {{ \App\Enums\OrderStatus::tryFrom($history->to_status)?->label() ?? $history->to_status }}</strong><small>{{ $history->order?->order_number }}</small></li>@endforeach
    @foreach($stockActivity as $movement)<li><strong>{{ $movement->created_at->format('H:i') }} · Stok diperbarui</strong><small>{{ $movement->variant?->sku }} · {{ $movement->quantity_delta }}</small></li>@endforeach
    @if($orderActivity->isEmpty() && $stockActivity->isEmpty())<li>Tidak ada aktivitas pada tanggal ini.</li>@endif
    </ul>
  </section>
</div>
@if($orderCount !== null)
<section class="admin-list">
  <div class="admin-title-row admin-list-heading">
    <h2>Pesanan {{ $yesterday ? 'kemarin' : 'hari ini' }}</h2>
    <a href="{{ route('admin.orders.index', ['from' => $date->toDateString(), 'to' => $date->toDateString()]) }}">Lihat semua ({{ $orderCount }})</a>
  </div>
@include('admin.partials.order-table',['orders'=>$recentOrders])
</section>
@endif
@endsection
