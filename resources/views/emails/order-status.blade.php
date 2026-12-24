@extends('emails.layout')

@php $title = 'Status Pesanan Diperbarui'; @endphp
@php $heading = 'Status Pesanan Telah Diperbarui'; @endphp


@section('content')
<p style="margin:0 0 16px;">Halo <strong style="color:#111111;">{{ $name }}</strong>,</p>

<p style="margin:0 0 16px;">Status pesanan <strong style="color:#111111;">{{ $orderNumber }}</strong> telah diperbarui.</p>

<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:20px 0;background-color:#f4f4f2;border-radius:10px;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:14px;line-height:22px;color:#333333;">
  <tr>
    <td class="email-meta-key" style="padding:10px 14px 2px;color:#777777;">Status baru</td>
    <td align="right" style="padding:10px 14px 2px;"><span style="display:inline-block;padding:3px 9px;background-color:#ffea00;color:#111111;border-radius:4px;font-size:12px;font-weight:700;">{{ $newStatus }}</span></td>
  </tr>
  <tr>
    <td class="email-meta-key" style="padding:2px 14px 10px;color:#777777;">Catatan</td>
    <td align="right" style="padding:2px 14px 10px;">{{ $note ?? '-' }}</td>
  </tr>
</table>

@include('emails.partials.button', ['url' => $statusUrl, 'label' => 'Lihat Detail Pesanan'])

<p style="margin:0 0 16px;">Anda dapat melihat riwayat lengkap pesanan kapan saja melalui halaman pesanan.</p>

<p style="margin:0 0 12px;">Jika ada pertanyaan, hubungi kami melalui <a href="https://wa.me/628981103354" style="color:#111111;font-weight:600;">WhatsApp 0898 1103 354</a>.</p>

<p style="margin:24px 0 0;">Salam,<br><strong style="color:#111111;">Tim Planet Shoes</strong></p>
@endsection
