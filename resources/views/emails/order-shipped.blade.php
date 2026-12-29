@extends('emails.layout')

@php $title = 'Pesanan Dikirim'; @endphp
@php $heading = 'Pesanan Anda Sedang Dikirim'; @endphp


@section('content')
<p style="margin:0 0 16px;">Halo <strong style="color:#111111;">{{ $name }}</strong>,</p>

<p style="margin:0 0 16px;">Kabar baik! Pesanan <strong style="color:#111111;">{{ $orderNumber }}</strong> sudah <strong style="color:#111111;">dikirim</strong>.</p>

@if (!empty($branchName))
<p style="margin:0 0 16px;color:#555555;">Dikirim dari cabang: <strong style="color:#111111;">{{ $branchName }}</strong>@if (!empty($branchAddress))<br><span style="font-size:13px;">{{ $branchAddress }}</span>@endif</p>
@endif

<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:20px 0;background-color:#f4f4f2;border-radius:10px;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:14px;line-height:22px;color:#333333;">
  <tr>
    <td class="email-meta-key" style="padding:10px 14px 2px;color:#777777;">Kurir</td>
    <td align="right" style="padding:10px 14px 2px;font-weight:600;color:#111111;">{{ $courier }}</td>
  </tr>
  <tr>
    <td class="email-meta-key" style="padding:2px 14px;color:#777777;">Nomor resi</td>
    <td align="right" style="padding:2px 14px;font-weight:600;color:#111111;">{{ $trackingNumber }}</td>
  </tr>
  <tr>
    <td class="email-meta-key" style="padding:2px 14px 10px;color:#777777;">Waktu pengiriman</td>
    <td align="right" style="padding:2px 14px 10px;">{{ $shippedAt }}</td>
  </tr>
</table>

@if (! empty($trackingUrl))
  @include('emails.partials.button', ['url' => $trackingUrl, 'label' => 'Lacak Paket'])
  <p style="margin:0 0 16px;font-size:13px;color:#555555;word-break:break-all;">Atau buka tautan pelacakan kami: {{ $trackingUrl }}</p>
@endif

<p style="margin:0 0 16px;">Simpan nomor resi ini untuk memantau perjalanan paket Anda.</p>

<p style="margin:0 0 12px;">Jika ada pertanyaan, hubungi kami melalui <a href="https://wa.me/628981103354" style="color:#111111;font-weight:600;">WhatsApp 0898 1103 354</a>.</p>

<p style="margin:24px 0 0;">Salam,<br><strong style="color:#111111;">Tim Planet Shoes</strong></p>
@endsection
