@extends('emails.layout')

@php $title = 'Pesanan Dibatalkan'; @endphp
@php $heading = 'Pesanan Telah Dibatalkan'; @endphp

@section('content')
<p style="margin:0 0 16px;">Halo <strong style="color:#111111;">{{ $name }}</strong>,</p>

<p style="margin:0 0 16px;">Pesanan <strong style="color:#111111;">{{ $orderNumber }}</strong> telah dibatalkan.</p>

<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:20px 0;background-color:#f4f4f2;border-radius:10px;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:14px;line-height:22px;color:#333333;">
  <tr>
    <td class="email-meta-key" style="padding:10px 14px 2px;color:#777777;">Nomor pesanan</td>
    <td align="right" style="padding:10px 14px 2px;"><strong>{{ $orderNumber }}</strong></td>
  </tr>
  <tr>
    <td class="email-meta-key" style="padding:2px 14px 10px;color:#777777;">Alasan</td>
    <td align="right" style="padding:2px 14px 10px;">{{ $reason }}</td>
  </tr>
</table>

<p style="margin:0 0 16px;">Jika Anda merasa pesanan ini seharusnya tidak dibatalkan, atau Anda sudah membayar sebelum pembatalan, segera hubungi kami melalui WhatsApp di bawah dan sertakan nomor pesanan Anda.</p>

@include('emails.partials.button', ['url' => $statusUrl, 'label' => 'Lihat Detail Pesanan'])

<p style="margin:0 0 12px;">Ada pertanyaan lain? Hubungi kami melalui <a href="https://wa.me/628981103354" style="color:#111111;font-weight:600;">WhatsApp 0898 1103 354</a>.</p>

<p style="margin:24px 0 0;">Salam,<br><strong style="color:#111111;">Tim Planet Shoes</strong></p>
@endsection
