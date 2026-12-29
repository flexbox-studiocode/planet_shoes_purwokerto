@extends('emails.layout')

@php $title = 'Pesanan Diterima'; @endphp
@php $heading = 'Pesanan Anda Berhasil Dibuat'; @endphp


@section('content')
<p style="margin:0 0 16px;">Halo <strong style="color:#111111;">{{ $name }}</strong>,</p>

<p style="margin:0 0 16px;">Terima kasih sudah berbelanja di Planet Shoes. Pesanan <strong style="color:#111111;">{{ $orderNumber }}</strong> berhasil kami terima.</p>

@if (!empty($branchName))
<p style="margin:0 0 16px;color:#555555;">Cabang pelayanan pesanan Anda: <strong style="color:#111111;">{{ $branchName }}</strong>@if (!empty($branchAddress))<br><span style="font-size:13px;">{{ $branchAddress }}</span>@endif</p>
@endif

<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:20px 0;background-color:#f4f4f2;border-radius:10px;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:14px;line-height:22px;color:#333333;">
  <tr>
    <td class="email-meta-key" style="padding:10px 14px 2px;color:#777777;">Tanggal</td>
    <td align="right" style="padding:10px 14px 2px;font-weight:600;color:#111111;">{{ $placedAt }}</td>
  </tr>
  <tr>
    <td class="email-meta-key" style="padding:2px 14px;color:#777777;">Status pembayaran</td>
    <td align="right" style="padding:2px 14px;"><span style="display:inline-block;padding:3px 9px;background-color:#ffea00;color:#111111;border-radius:4px;font-size:12px;font-weight:700;">{{ $paymentStatus }}</span></td>
  </tr>
  <tr>
    <td class="email-meta-key" style="padding:2px 14px 10px;color:#777777;">Total</td>
    <td align="right" style="padding:2px 14px 10px;font-weight:700;font-size:16px;color:#111111;">{{ $grandTotal }}</td>
  </tr>
</table>

<p style="margin:0 0 8px;font-weight:700;color:#111111;">Item pesanan:</p>
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 18px;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:13px;line-height:20px;color:#333333;">
  @foreach ($items as $item)
    <tr>
      <td style="padding:6px 0;border-bottom:1px solid #ecece8;">{{ $item['name'] }} &times; {{ $item['qty'] }}</td>
      <td align="right" style="padding:6px 0;border-bottom:1px solid #ecece8;font-weight:600;color:#111111;">{{ $item['lineTotal'] }}</td>
    </tr>
  @endforeach
</table>

@include('emails.partials.button', ['url' => $statusUrl, 'label' => 'Lihat Pesanan'])

<p style="margin:0 0 16px;">Anda dapat memantau status pesanan kapan saja melalui halaman pesanan.</p>

<p style="margin:0 0 12px;">Jika ada pertanyaan, hubungi kami melalui <a href="https://wa.me/628981103354" style="color:#111111;font-weight:600;">WhatsApp 0898 1103 354</a>.</p>

<p style="margin:24px 0 0;">Salam,<br><strong style="color:#111111;">Tim Planet Shoes</strong></p>
@endsection
