@extends('emails.layout')

@section('content')
<p>Halo <strong>{{ $name }}</strong>,</p>

<p>Pesanan <strong>{{ $orderNumber }}</strong> sudah <strong>dikirim</strong>.</p>

<p class="hr"></p>

<table style="width:100%;font-size:14px;">
  <tr><td style="padding:4px 0;font-weight:600;">Kurir:</td><td>{{ $courier }}</td></tr>
  <tr><td style="padding:4px 0;font-weight:600;">Nomor resi:</td><td>{{ $trackingNumber }}</td></tr>
  <tr><td style="padding:4px 0;font-weight:600;">Waktu pengiriman:</td><td>{{ $shippedAt }}</td></tr>
</table>

<p class="hr"></p>

@if ($trackingUrl)
  <p>Lacak paket di <a href="{{ $trackingUrl }}">{{ $trackingUrl }}</a></p>
@endif

<p>Salam,<br>Tim Planet Shoes</p>
@endsection
