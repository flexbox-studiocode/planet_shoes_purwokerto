@extends('emails.layout')

@section('content')
<p>Halo <strong>{{ $name }}</strong>,</p>

<p>Status pesanan <strong>{{ $orderNumber }}</strong> telah diperbarui.</p>

<p class="hr"></p>

<table style="width:100%;font-size:14px;">
  <tr><td style="padding:4px 0;font-weight:600;">Status baru:</td><td><span class="badge">{{ $newStatus }}</span></td></tr>
  <tr><td style="padding:4px 0;font-weight:600;">Catatan:</td><td>{{ $note ?? '-' }}</td></tr>
</table>

<p class="hr"></p>

<p>Lihat detail di <a href="{{ $statusUrl }}">halaman pesanan</a>.</p>

<p>Salam,<br>Tim Planet Shoes</p>
@endsection
