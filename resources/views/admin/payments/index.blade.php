@extends('admin.layout')
@section('title', 'Pembayaran')
@section('content')
<h1>Pembayaran</h1>
<form method="get" class="admin-filters">
  <select name="provider"><option value="">Semua provider</option>@foreach(['manual','doit','mock'] as $p)<option value="{{ $p }}" @selected(request('provider') === $p)>{{ $p }}</option>@endforeach</select>
  <select name="status"><option value="">Semua status</option>@foreach(\App\Enums\PaymentStatus::cases() as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>@endforeach</select>
  <button class="button" type="submit">Filter</button>
</form>
@if($payments->isEmpty())<p class="empty">Belum ada pembayaran.</p>@else
<table class="admin-table"><thead><tr><th>Order</th><th>Provider</th><th>Metode</th><th>Nominal</th><th>Status</th><th>Referensi</th><th>Bukti</th><th>Aksi</th></tr></thead><tbody>
@foreach($payments as $payment)
  <tr>
    <td><a href="{{ route('admin.orders.show', $payment->order) }}">{{ $payment->order?->order_number }}</a></td>
    <td>{{ $payment->provider }}</td><td>{{ $payment->method }}</td>
    <td>Rp {{ number_format((float)$payment->amount, 0, ',', '.') }}</td>
    <td>{{ $payment->status->label() }}</td>
    <td>{{ $payment->provider_reference }}</td>
    <td>@if($payment->proof_path)<a href="{{ route('admin.payments.proof', $payment) }}">Unduh</a>@else — @endif</td>
    <td class="admin-actions">
      @if($payment->provider === 'manual' && $payment->status === \App\Enums\PaymentStatus::Pending)
        <form method="post" action="{{ route('admin.payments.approve', $payment) }}" onsubmit="return confirm('Setujui pembayaran manual ini?')">@csrf<button class="text-button" type="submit">Setujui</button></form>
        <form method="post" action="{{ route('admin.payments.reject', $payment) }}">@csrf<input name="reason" placeholder="Alasan tolak" required><button class="text-button" type="submit">Tolak</button></form>
      @endif
    </td>
  </tr>
@endforeach
</tbody></table>
{{ $payments->links() }}
@endif
@endsection