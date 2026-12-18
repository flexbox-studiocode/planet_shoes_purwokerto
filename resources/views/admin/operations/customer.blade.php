@extends('admin.layout')
@section('title','Detail pelanggan')
@section('content')
<div class="admin-title-row"><div><h1>Detail pelanggan</h1><p class="admin-description">{{ $order->recipient_name }} · Guest checkout</p></div><a class="button" href="{{ route('admin.customers.index') }}">Kembali</a></div>
<div class="admin-columns"><section class="admin-panel"><h2>Profil penerima</h2><table class="admin-table"><tbody><tr><th>Nama</th><td>{{ $order->recipient_name }}</td></tr><tr><th>Kontak</th><td>{{ $order->recipient_phone }}</td></tr><tr><th>Email</th><td>Tidak tercatat</td></tr><tr><th>Status akun</th><td>Guest checkout</td></tr></tbody></table></section>
<section class="admin-panel"><h2>Ringkasan transaksi</h2><p>Total dibayar: {{ $order->isPaid() ? 'Rp'.number_format((float)$order->grand_total,0,',','.') : 'Belum lunas' }}</p><p class="admin-note">Data ini hanya terkait satu pesanan.</p></section></div>
<section class="admin-panel"><h2>Pesanan</h2><p>{{ $order->order_number }} · {{ $order->placed_at->format('d M Y') }} · {{ $order->order_status->label() }}</p><a href="{{ route('admin.orders.show',$order) }}">Lihat detail pesanan</a></section>
@endsection
