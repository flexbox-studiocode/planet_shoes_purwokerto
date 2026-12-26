@extends('admin.layout')
@section('title', 'Pesanan')
@section('content')
<div class="admin-title-row"><div><h1>Pesanan</h1><p class="admin-description">Kelola proses pesanan setelah pembayaran diverifikasi.</p></div><div class="admin-title-actions">@if(auth()->user()->canManage('view-orders'))<a class="button" href="{{ route('admin.shipments.index') }}">Pengiriman</a>@endif<a class="button" href="{{ route('admin.orders.export',request()->except('page')) }}">Ekspor daftar</a></div></div>
<section class="admin-list">
<nav class="admin-tabs" aria-label="Status pesanan">
  @foreach([''=>'Semua','pending_payment'=>'Menunggu bayar','processing'=>'Diproses','ready_to_ship'=>'Siap dikirim','shipped'=>'Dikirim','completed'=>'Selesai','cancelled'=>'Dibatalkan'] as $value=>$label)
  <a href="{{ route('admin.orders.index',array_merge(request()->except(['page','status']),array_filter(['status'=>$value]))) }}" @if(request('status','')===$value) aria-current="page" @endif>{{ $label }} ({{ $value === '' ? $counts->sum() : ($counts[$value] ?? 0) }})</a>
  @endforeach
</nav>
<form method="get" class="admin-filters admin-orders-filters">
  <label class="admin-filter-search"><span class="sr-only">Cari pesanan</span><input aria-label="Cari pesanan" name="q" type="search" value="{{ request('q') }}" placeholder="Nomor pesanan atau pelanggan..."></label>
  <select aria-label="Status pesanan" name="status"><option value="">Semua status</option>@foreach(\App\Enums\OrderStatus::cases() as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>@endforeach</select>
  <select aria-label="Status pembayaran" name="payment_status"><option value="">Semua pembayaran</option>@foreach(\App\Enums\PaymentStatus::cases() as $status)<option value="{{ $status->value }}" @selected(request('payment_status') === $status->value)>{{ $status->label() }}</option>@endforeach</select>
  <label class="admin-date-filter"><span>Dari</span><span class="admin-date-wrap" data-empty="{{ request('from') ? 'false' : 'true' }}"><input type="date" name="from" value="{{ request('from') }}" title="Format tanggal: TTTT-BB-HH"><span class="admin-date-placeholder" aria-hidden="true">Pilih tgl</span><svg class="admin-date-icon" viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4.5" width="14" height="12.5" rx="2"/><path d="M6.5 2.5v3M13.5 2.5v3M3 8.5h14"/></svg></span></label>
  <label class="admin-date-filter"><span>Sampai</span><span class="admin-date-wrap" data-empty="{{ request('to') ? 'false' : 'true' }}"><input type="date" name="to" value="{{ request('to') }}" title="Format tanggal: TTTT-BB-HH"><span class="admin-date-placeholder" aria-hidden="true">Pilih tgl</span><svg class="admin-date-icon" viewBox="0 0 20 20" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4.5" width="14" height="12.5" rx="2"/><path d="M6.5 2.5v3M13.5 2.5v3M3 8.5h14"/></svg></span></label>
  <button class="button" type="submit">Filter</button>
</form>
@include('admin.partials.order-table')
@include('admin.partials.pagination',['records'=>$orders])
</section>
<p class="admin-note">Status pembayaran mengikuti hasil verifikasi sistem atau pemeriksaan bukti transfer melalui prosedur resmi.</p>
@endsection
