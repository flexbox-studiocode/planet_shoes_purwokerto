@extends('emails.layout')

@section('content')
<p>Halo <strong>{{ $name }}</strong>,</p>

<p>Terima kasih telah mendaftar di Planet Shoes. Masukkan kode 6 digit berikut untuk memverifikasi email Anda:</p>

<div style="text-align:center;margin:24px 0;">
  <span style="font-size:32px;letter-spacing:8px;font-weight:700;color:#111;">{{ $code }}</span>
</div>

<p class="hr"></p>

<p>Kode ini berlaku <strong>10 menit</strong> dan hanya dapat digunakan satu kali.</p>

<p>Jika Anda tidak meminta pendaftaran ini, abaikan email ini.</p>

<p>Salam,<br>Tim Planet Shoes</p>
@endsection
