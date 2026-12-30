@extends('emails.layout')

@php $title = 'Selamat Datang'; @endphp
@php $heading = 'Selamat Datang di Planet Shoes'; @endphp


@section('content')
<p style="margin:0 0 16px;">Halo <strong style="color:#111111;">{{ $name }}</strong>,</p>

<p style="margin:0 0 16px;">Akun Planet Shoes Anda sekarang sudah terverifikasi dan siap digunakan. Dengan akun ini Anda dapat:</p>

<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 18px;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:14px;line-height:22px;color:#333333;">
  <tr><td style="padding:6px 0;"><span style="color:#c9b900;font-weight:700;">&#10003;</span>&nbsp; Melihat riwayat pesanan dan status pengiriman</td></tr>
  <tr><td style="padding:6px 0;"><span style="color:#c9b900;font-weight:700;">&#10003;</span>&nbsp; Menyimpan alamat pengiriman untuk checkout lebih cepat</td></tr>
  <tr><td style="padding:6px 0;"><span style="color:#c9b900;font-weight:700;">&#10003;</span>&nbsp; Mendapatkan notifikasi benefit member</td></tr>
  <tr><td style="padding:6px 0;"><span style="color:#c9b900;font-weight:700;">&#10003;</span>&nbsp; Mengelola preferensi notifikasi dan keamanan akun</td></tr>
</table>

@include('emails.partials.button', ['url' => \App\Support\EmailUrl::route('customer.profile'), 'label' => 'Buka Akun Saya'])

<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:22px 0;background-color:#f4f4f2;border-radius:8px;">
  <tr>
    <td style="padding:14px 16px;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:13px;line-height:20px;color:#555555;">
      <strong>Catatan keamanan:</strong> kami tidak akan pernah meminta kata sandi atau kode verifikasi Anda melalui email maupun chat. Selalu pastikan alamat halaman dimulai dari domain resmi Planet Shoes.
    </td>
  </tr>
</table>

<p style="margin:0 0 12px;">Butuh bantuan? Hubungi kami melalui <a href="https://wa.me/628981103354" style="color:#111111;font-weight:600;">WhatsApp 0898 1103 354</a>.</p>

<p style="margin:24px 0 0;">Salam,<br><strong style="color:#111111;">Tim Planet Shoes</strong></p>
@endsection
