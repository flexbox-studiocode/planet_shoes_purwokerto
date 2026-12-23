@extends('emails.layout')

@section('content')
<p>Halo <strong>{{ $name }}</strong>,</p>

<p>Kami ingin menginformasikan bahwa akun Planet Shoes Anda telah dihapus pada <strong>{{ $deletedAt }}</strong>.</p>

<p class="hr"></p>

<table style="width:100%;font-size:14px;">
  <tr><td style="padding:4px 0;font-weight:600;">Email akun:</td><td>{{ $email }}</td></tr>
  <tr><td style="padding:4px 0;font-weight:600;">Waktu penghapusan:</td><td>{{ $deletedAt }}</td></tr>
</table>

<p class="hr"></p>

<p>Akses ke akun sudah dihentikan dan tidak dapat login lagi.</p>

<p>Jika Anda <strong>tidak merasa melakukan tindakan ini</strong>, silakan hubungi kami segera:</p>

<ul>
  <li>WhatsApp: <a href="https://wa.me/628981103354">0898 1103 354</a></li>
  <li>Instagram: <a href="https://www.instagram.com/planetshoespwt.id/">@planetshoespwt.id</a></li>
</ul>

<p>Salam,<br>Tim Planet Shoes</p>
@endsection
