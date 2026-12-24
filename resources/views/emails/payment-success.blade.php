@extends('emails.layout')

@php $title = 'Pembayaran Berhasil'; @endphp
@php $heading = 'Pembayaran Berhasil'; @endphp


@section('content')
<p style="margin:0 0 16px;">Halo <strong style="color:#111111;">{{ $name }}</strong>,</p>

<p style="margin:0 0 16px;">Pembayaran untuk pesanan <strong style="color:#111111;">{{ $orderNumber }}</strong> telah <strong style="color:#111111;">diverifikasi dan lunas</strong>. Terima kasih atas kepercayaan Anda.</p>

<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:20px 0;background-color:#f4f4f2;border-radius:10px;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:14px;line-height:22px;color:#333333;">
  <tr>
    <td class="email-meta-key" style="padding:10px 14px 2px;color:#777777;">Metode</td>
    <td align="right" style="padding:10px 14px 2px;font-weight:600;color:#111111;">{{ $method }}</td>
  </tr>
  <tr>
    <td class="email-meta-key" style="padding:2px 14px;color:#777777;">Nominal</td>
    <td align="right" style="padding:2px 14px;font-weight:700;color:#111111;">{{ $amount }}</td>
  </tr>
  <tr>
    <td class="email-meta-key" style="padding:2px 14px 10px;color:#777777;">Waktu</td>
    <td align="right" style="padding:2px 14px 10px;">{{ $paidAt }}</td>
  </tr>
</table>

@if(!empty($statusUrl))
  @include('emails.partials.button', ['url' => $statusUrl, 'label' => 'Lihat Pesanan'])
@endif

<p style="margin:0 0 16px;">Pesanan Anda akan segera kami proses dan kirim. Anda akan menerima notifikasi lagi saat paket dikirim.</p>

<p style="margin:0 0 12px;">Jika ada pertanyaan, hubungi kami melalui <a href="https://wa.me/628981103354" style="color:#111111;font-weight:600;">WhatsApp 0898 1103 354</a>.</p>

<p style="margin:24px 0 0;">Salam,<br><strong style="color:#111111;">Tim Planet Shoes</strong></p>
@endsection
