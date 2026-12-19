@extends('admin.layout')
@section('title','Pelanggan')
@section('content')
<div class="admin-title-row"><div><h1>Pelanggan</h1><p class="admin-description">Akun customer dan ringkasan order.</p></div>@if(auth()->user()->canManage('manage-members'))<a class="button" href="{{ route('admin.members.index') }}">Member</a>@endif</div>
<section class="admin-list"><form method="get" class="admin-filters"><input aria-label="Cari pelanggan" type="search" name="q" value="{{ request('q') }}" placeholder="Cari nama, email, atau telepon"><button class="button">Cari</button></form>
<div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Pelanggan</th><th>Email</th><th>Telepon</th><th>Order</th><th>Total</th><th>Aksi</th></tr></thead><tbody>
@forelse($customers as $customer)<tr><td>{{ $customer->name }}</td><td>{{ $customer->email }}</td><td>{{ $customer->phone ?: '—' }}</td><td>{{ $customer->orders_count }}</td><td>Rp{{ number_format((float) $customer->orders_sum_grand_total, 0, ',', '.') }}</td><td><a href="{{ route('admin.customers.show', $customer) }}">Lihat detail</a></td></tr>@empty<tr><td colspan="6" class="empty">Belum ada pelanggan.</td></tr>@endforelse
</tbody></table></div>@include('admin.partials.pagination',['records'=>$customers])</section>
@endsection
