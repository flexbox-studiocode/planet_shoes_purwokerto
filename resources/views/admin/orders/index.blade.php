@extends('admin.layout')
@section('title', 'Pesanan')
@section('content')
<h1>Pesanan</h1>
<form method="get" class="admin-filters">
  <input name="q" type="search" value="{{ request('q') }}" placeholder="Nomor order / nama / telepon">
  <select name="status"><option value="">Semua status order</option>@foreach(\App\Enums\OrderStatus::cases() as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>@endforeach</select>
  <select name="payment_status"><option value="">Semua pembayaran</option>@foreach(\App\Enums\PaymentStatus::cases() as $status)<option value="{{ $status->value }}" @selected(request('payment_status') === $status->value)>{{ $status->label() }}</option>@endforeach</select>
  <label>Dari <input type="date" name="from" value="{{ request('from') }}"></label>
  <label>Sampai <input type="date" name="to" value="{{ request('to') }}"></label>
  <button class="button" type="submit">Filter</button>
</form>
@if($orders->isEmpty())<p class="empty">Belum ada pesanan.</p>@else
<table class="admin-table"><thead><tr><th>Order</th><th>Tanggal</th><th>Penerima</th><th>Total</th><th>Status</th><th>Pembayaran</th></tr></thead><tbody>
@foreach($orders as $order)
  <tr>
    <td><a href="{{ route('admin.orders.show', $order) }}">{{ $order->order_number }}</a></td>
    <td>{{ $order->placed_at->format('d/m/Y H:i') }}</td>
    <td>{{ $order->recipient_name }}<br><small>{{ $order->recipient_phone }}</small></td>
    <td>Rp {{ number_format((float)$order->grand_total, 0, ',', '.') }}</td>
    <td>{{ $order->order_status->label() }}</td>
    <td>{{ $order->payment_status->label() }}</td>
  </tr>
@endforeach
</tbody></table>
{{ $orders->links() }}
@endif
@endsection