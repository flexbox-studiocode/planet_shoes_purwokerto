@extends('emails.layout')

@section('content')
<p>Halo <strong>{{ $name }}</strong>,</p>

<p>Pembayaran untuk pesanan <strong>{{ $orderNumber }}</strong> <strong>gagal atau kedaluwarsa</strong>.</p>

<p class="hr"></p>

<table style="width:100%;font-size:14px;">
  <tr><td style="padding:4px 0;font-weight:600;">Metode:</td><td>{{ $method }}</td></tr>
  <tr><td style="padding:4px 0;font-weight:600;">Alasan:</td><td>{{ $reason }}</td></tr>
</table>

<p class="hr"></p>

<p>Anda bisa mencoba pembayaran lain di <a href="{{ $statusUrl }}">halaman pesanan</a>.</p>

<p>Jika butuh bantuan, <a href="https://wa.me/628981103354">hubungi admin via WhatsApp</a>.</p>

<p>Salam,<br>Tim Planet Shoes</p>
@endsection
