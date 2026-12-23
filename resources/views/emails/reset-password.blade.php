@extends('emails.layout')

@section('content')
<p>Halo <strong>{{ $name }}</strong>,</p>

<p>Kami menerima permintaan reset kata sandi untuk akun Planet Shoes Anda.</p>

<p>Klik tombol di bawah untuk mengatur kata sandi baru:</p>

<div style="text-align:center;margin:24px 0;">
  <a href="{{ $url }}" style="display:inline-block;background:#111;color:#ffea00;padding:12px 24px;text-decoration:none;font-weight:700;border-radius:4px;">Atur Kata Sandi Baru</a>
</div>

<p class="hr"></p>

<p>Link ini berlaku <strong>60 menit</strong> dan hanya bisa dipakai satu kali. Jika tombol tidak bisa diklik, salin tautan berikut ke browser:</p>

<p style="word-break:break-all;color:#555;">{{ $url }}</p>

<p>Jika Anda tidak meminta reset ini, abaikan email ini — kata sandi Anda tidak berubah.</p>

<p>Salam,<br>Tim Planet Shoes</p>
@endsection
