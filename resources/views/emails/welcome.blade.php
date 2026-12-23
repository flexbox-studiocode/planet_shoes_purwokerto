@extends('emails.layout')

@section('content')
<p>Halo <strong>{{ $name }}</strong>,</p>

<p>Selamat datang di Planet Shoes! Akun Anda sekarang sudah terverifikasi dan siap digunakan.</p>

<p>Dengan akun ini Anda bisa:</p>
<ul>
  <li>Melihat riwayat pesanan dan status pengiriman</li>
  <li>Menyimpan alamat pengiriman untuk checkout cepat</li>
  <li>Mendapatkan notifikasi benefit member</li>
  <li>Mengelola preferensi notifikasi dan keamanan akun</li>
</ul>

<p class="hr"></p>

<p>Butuh bantuan? <a href="https://wa.me/628981103354">Hubungi admin via WhatsApp</a>.</p>

<p>Salam,<br>Tim Planet Shoes</p>
@endsection
