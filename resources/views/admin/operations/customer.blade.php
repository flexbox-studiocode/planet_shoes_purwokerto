@extends('admin.layout')
@section('title','Detail pelanggan')
@section('content')
<div class="admin-title-row"><div><h1>Detail pelanggan</h1><p class="admin-description">{{ $customer->name }} · {{ $customer->email }}</p></div><a class="button" href="{{ route('admin.customers.index') }}">Kembali</a></div>
<div class="admin-columns"><section class="admin-panel"><h2>Profil customer</h2><table class="admin-table"><tbody><tr><th>Nama</th><td>{{ $customer->name }}</td></tr><tr><th>Email</th><td>{{ $customer->email }}</td></tr><tr><th>Kontak</th><td>{{ $customer->phone ?: 'Tidak tercatat' }}</td></tr><tr><th>Status akun</th><td>{{ $customer->is_active ? 'Aktif' : 'Nonaktif' }}</td></tr></tbody></table></section>
<section class="admin-panel"><h2>Ringkasan transaksi</h2><p>{{ $customer->orders->count() }} order</p><p>Total: Rp{{ number_format((float) $customer->orders->sum('grand_total'), 0, ',', '.') }}</p></section></div>
<section class="admin-panel"><h2>Pesanan</h2><div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Nomor</th><th>Tanggal</th><th>Total</th><th>Status</th></tr></thead><tbody>@forelse($customer->orders as $order)<tr><td><a href="{{ route('admin.orders.show', $order) }}">{{ $order->order_number }}</a></td><td>{{ $order->placed_at->format('d M Y') }}</td><td>Rp{{ number_format((float) $order->grand_total, 0, ',', '.') }}</td><td>{{ $order->order_status->label() }}</td></tr>@empty<tr><td colspan="4" class="empty">Belum ada order.</td></tr>@endforelse</tbody></table></div></section>
@endsection
