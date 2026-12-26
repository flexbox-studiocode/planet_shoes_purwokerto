@extends('admin.layout')
@section('title', 'Dashboard')
@section('content')
<div class="admin-title-row"><div><h1>Dashboard</h1><p class="admin-description">Ringkasan operasional · {{ now()->translatedFormat('l, d F Y') }}</p></div><span class="button">{{ now()->translatedFormat('d M Y') }}</span></div>
<div class="admin-cards">
  @if($revenueToday !== null)<article><h2>Penjualan dibayar hari ini</h2><p>Rp{{ number_format((float)$revenueToday, 0, ',', '.') }}</p><small>Termasuk ongkir</small></article><article><h2>Pesanan masuk hari ini</h2><p>{{ $ordersToday }}</p><small>{{ $ordersPendingPayment }} menunggu pembayaran</small></article>@endif
  @if($lowStock !== null)<article><h2>Varian stok menipis</h2><p>{{ $lowStock }}</p><small>Stok tersedia di bawah 5</small></article>@endif
  @if(auth()->user()->canManage('manage-support'))<article><h2>Pengaduan terbuka</h2><p>—</p><small>Modul belum tersedia</small></article>@endif
</div>
<div class="admin-columns">
  <section class="admin-panel"><h2>Perlu ditindaklanjuti</h2>
    <ul class="admin-action-list">
      @if($ordersProcessing !== null)<li><strong class="admin-action-count">{{ $ordersProcessing }}</strong><div><span>Pesanan siap diproses</span><small>Pembayaran sudah diterima sistem.</small></div><a href="{{ route('admin.orders.index',['status'=>'processing']) }}">Proses</a></li>@endif
      @if($lowStock !== null)<li><strong class="admin-action-count">{{ $lowStock }}</strong><div><span>Varian stok rendah</span><small>Periksa sebelum menerima pesanan baru.</small></div><a href="{{ route('admin.inventory.index') }}">Periksa</a></li>@endif
      @if(auth()->user()->canManage('manage-support'))<li><strong class="admin-action-count">—</strong><div><span>Pengaduan belum terintegrasi</span><small>Modul tiket pengaduan belum tersedia.</small></div><a href="{{ route('admin.complaints.index') }}">Lihat modul</a></li>@endif
    </ul>
  </section>
  <section class="admin-panel">
    <div class="admin-panel-head"><h2>Aktivitas terbaru</h2>@if(auth()->user()->canManage('view-order-logs'))<a href="{{ route('admin.settings.activity') }}">Lihat log</a>@endif</div>
    <ul class="admin-timeline">
    @foreach($orderActivity as $history)<li><strong>{{ $history->created_at->format('H:i') }} · {{ \App\Enums\OrderStatus::tryFrom($history->to_status)?->label() ?? $history->to_status }}</strong><small>{{ $history->order?->order_number }}</small></li>@endforeach
    @foreach($stockActivity as $movement)<li><strong>{{ $movement->created_at->format('H:i') }} · Stok diperbarui</strong><small>{{ $movement->variant?->sku }} · {{ $movement->quantity_delta }}</small></li>@endforeach
    @if($orderActivity->isEmpty() && $stockActivity->isEmpty())<li>Belum ada aktivitas yang dapat ditampilkan.</li>@endif
    </ul>
  </section>
</div>
@if($ordersToday !== null)
<section class="admin-list"><div class="admin-title-row admin-list-heading"><h2>Pesanan hari ini</h2><a href="{{ route('admin.orders.index') }}">Semua pesanan</a></div>
@include('admin.partials.order-table',['orders'=>$recentOrders])
</section>
@endif
@endsection
