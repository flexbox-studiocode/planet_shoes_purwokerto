@extends('emails.layout')

@php $title = 'Akun Dihapus'; @endphp
@php $heading = 'Akun Planet Shoes Anda Telah Dihapus'; @endphp


@section('content')
<p style="margin:0 0 16px;">Halo <strong style="color:#111111;">{{ $name }}</strong>,</p>

<p style="margin:0 0 16px;">Kami ingin menginformasikan bahwa akun Planet Shoes Anda telah dihapus pada <strong style="color:#111111;">{{ $deletedAt }}</strong>.</p>

<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:20px 0;background-color:#f4f4f2;border-radius:10px;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:14px;line-height:22px;color:#333333;">
  <tr>
    <td class="email-meta-key" style="padding:10px 14px 2px;color:#777777;">Email akun</td>
    <td align="right" style="padding:10px 14px 2px;font-weight:600;color:#111111;">{{ $email }}</td>
  </tr>
  <tr>
    <td class="email-meta-key" style="padding:2px 14px 10px;color:#777777;">Waktu penghapusan</td>
    <td align="right" style="padding:2px 14px 10px;">{{ $deletedAt }}</td>
  </tr>
</table>

<p style="margin:0 0 16px;">Akses ke akun sudah dihentikan dan tidak dapat digunakan lagi untuk login.</p>

<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:22px 0;background-color:#fff8c8;border-radius:8px;">
  <tr>
    <td style="padding:14px 16px;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:13px;line-height:20px;color:#474208;">
      <strong>Jika Anda tidak merasa melakukan tindakan ini</strong>, segera hubungi kami:
      <br>• WhatsApp: <a href="https://wa.me/628981103354" style="color:#111111;font-weight:600;">0898 1103 354</a>
      <br>• Instagram: <a href="https://www.instagram.com/planetshoespwt.id/" style="color:#111111;font-weight:600;">@planetshoespwt.id</a>
    </td>
  </tr>
</table>

<p style="margin:24px 0 0;">Salam,<br><strong style="color:#111111;">Tim Planet Shoes</strong></p>
@endsection
