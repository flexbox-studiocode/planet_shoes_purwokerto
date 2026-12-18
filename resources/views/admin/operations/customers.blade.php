@extends('admin.layout')
@section('title','Pelanggan')
@section('content')
<h1>Pelanggan</h1><p class="admin-description">Data penerima yang dibutuhkan untuk pesanan dan layanan.</p>
<p class="admin-note warning">Akun pelanggan belum tersedia. Daftar menampilkan penerima guest checkout per pesanan, tanpa profil yang digabungkan.</p>
<section class="admin-list"><form method="get" class="admin-filters"><input aria-label="Cari pelanggan" type="search" name="q" value="{{ request('q') }}" placeholder="Cari nama atau nomor pesanan"><button class="button">Cari</button></form>
<div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Pelanggan</th><th>Nomor pesanan</th><th>Total</th><th>Pembayaran</th><th>Aksi</th></tr></thead><tbody>
@forelse($customers as $order)<tr><td>{{ $order->recipient_name }}</td><td>{{ $order->order_number }}</td><td>Rp{{ number_format((float)$order->grand_total,0,',','.') }}</td><td>{{ $order->payment_status->label() }}</td><td><a href="{{ route('admin.customers.show',$order) }}">Lihat detail</a></td></tr>@empty<tr><td colspan="5" class="empty">Belum ada penerima pesanan.</td></tr>@endforelse
</tbody></table></div>@include('admin.partials.pagination',['records'=>$customers])</section>
@endsection
