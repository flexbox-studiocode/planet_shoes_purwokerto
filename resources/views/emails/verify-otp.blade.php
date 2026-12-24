@extends('emails.layout')

@php $title = 'Verifikasi Email'; @endphp
@php $heading = 'Verifikasi Email Anda'; @endphp


@section('content')
<p style="margin:0 0 16px;">Halo <strong style="color:#111111;">{{ $name }}</strong>,</p>

<p style="margin:0 0 16px;">Terima kasih telah mendaftar di Planet Shoes. Masukkan kode 6 digit berikut untuk memverifikasi email Anda:</p>

<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:20px 0;">
  <tr>
    <td align="center" style="padding:20px 12px;background-color:#111111;border-radius:10px;">
      <span style="font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:34px;line-height:40px;letter-spacing:10px;font-weight:700;color:#ffea00;">{{ $code }}</span>
    </td>
  </tr>
</table>

<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:22px 0;background-color:#fff8c8;border-radius:8px;">
  <tr>
    <td style="padding:14px 16px;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:13px;line-height:20px;color:#474208;">
      <strong>Catatan keamanan:</strong><br>
      • Kode ini berlaku <strong>10 menit</strong> dan hanya dapat digunakan satu kali.<br>
      • Jangan bagikan kode ini kepada siapa pun.<br>
      • Jika Anda tidak meminta pendaftaran ini, abaikan email ini.
    </td>
  </tr>
</table>

<p style="margin:24px 0 0;">Salam,<br><strong style="color:#111111;">Tim Planet Shoes</strong></p>
@endsection
