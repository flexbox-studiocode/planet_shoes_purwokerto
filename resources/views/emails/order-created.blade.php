@extends('emails.layout')

@section('content')
<p>Halo <strong>{{ $name }}</strong>,</p>

<p>Pesanan <strong>{{ $orderNumber }}</strong> berhasil dibuat.</p>

<p class="hr"></p>

<table style="width:100%;font-size:14px;">
  <tr><td style="padding:4px 0;font-weight:600;">Tanggal:</td><td>{{ $placedAt }}</td></tr>
  <tr><td style="padding:4px 0;font-weight:600;">Total:</td><td>{{ $grandTotal }}</td></tr>
  <tr><td style="padding:4px 0;font-weight:600;">Status:</td><td><span class="badge">{{ $paymentStatus }}</span></td></tr>
</table>

<p class="hr"></p>

<p><strong>Item pesanan:</strong></p>
<ul>
  @foreach ($items as $item)
    <li>{{ $item['name'] }} × {{ $item['qty'] }} — {{ $item['lineTotal'] }}</li>
  @endforeach
</ul>

<p>Cek status pesanan kapan saja di <a href="{{ $statusUrl }}">halaman pesanan</a>.</p>

<p>Salam,<br>Tim Planet Shoes</p>
@endsection
