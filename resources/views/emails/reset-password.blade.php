@extends('emails.layout')

@php $title = 'Reset Kata Sandi'; @endphp
@php $heading = 'Atur Ulang Kata Sandi'; @endphp


@section('content')
<p style="margin:0 0 16px;">Halo <strong style="color:#111111;">{{ $name }}</strong>,</p>

<p style="margin:0 0 16px;">Kami menerima permintaan untuk mengatur ulang kata sandi akun Planet Shoes Anda. Gunakan tombol di bawah ini untuk membuat kata sandi baru:</p>

@include('emails.partials.button', ['url' => $url, 'label' => 'Atur Kata Sandi Baru'])

<p style="margin:0 0 16px;">Jika tombol tidak dapat diklik, salin tautan berikut ke browser Anda:</p>

<p style="margin:0 0 16px;padding:12px 14px;background-color:#f4f4f2;border-radius:8px;font-size:13px;line-height:20px;color:#333333;word-break:break-all;">
  <a href="{{ $url }}" style="color:#111111;word-break:break-all;">{{ $url }}</a>
</p>

<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:22px 0;background-color:#fff8c8;border-radius:8px;">
  <tr>
    <td style="padding:14px 16px;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:13px;line-height:20px;color:#474208;">
      <strong>Catatan keamanan:</strong><br>
      • Tautan ini berlaku <strong>60 menit</strong> dan hanya dapat digunakan satu kali.<br>
      • Jangan bagikan tautan ini kepada siapa pun, termasuk yang mengaku sebagai tim Planet Shoes.<br>
      • Jika Anda tidak meminta reset ini, abaikan email ini — kata sandi Anda tetap aman dan tidak berubah.
    </td>
  </tr>
</table>

<p style="margin:0 0 12px;">Butuh bantuan? Hubungi kami melalui <a href="https://wa.me/628981103354" style="color:#111111;font-weight:600;">WhatsApp 0898 1103 354</a>.</p>

<p style="margin:24px 0 0;">Salam,<br><strong style="color:#111111;">Tim Planet Shoes</strong></p>
@endsection
