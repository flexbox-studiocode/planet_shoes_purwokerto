@extends('emails.layout')

@section('content')
<p>Halo <strong>{{ $name }}</strong>,</p>

<p>Pembayaran untuk pesanan <strong>{{ $orderNumber }}</strong> telah <strong>diverifikasi dan lunas</strong>.</p>

<p class="hr"></p>

<table style="width:100%;font-size:14px;">
  <tr><td style="padding:4px 0;font-weight:600;">Metode:</td><td>{{ $method }}</td></tr>
  <tr><td style="padding:4px 0;font-weight:600;">Nominal:</td><td>{{ $amount }}</td></tr>
  <tr><td style="padding:4px 0;font-weight:600;">Waktu:</td><td>{{ $paidAt }}</td></tr>
</table>

<p class="hr"></p>

<p>Pesanan akan segera diproses dan dikirim. Anda akan menerima notifikasi lagi saat pengiriman dibuat.</p>

<p>Salam,<br>Tim Planet Shoes</p>
@endsection
