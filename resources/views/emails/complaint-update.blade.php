@extends('emails.layout')

@php $title = $heading ?? 'Pengaduan Planet Shoes'; @endphp

@section('content')
<p style="margin:0 0 16px;">Halo <strong style="color:#111111;">{{ $name }}</strong>,</p>

<p style="margin:0 0 16px;">{{ $intro }}</p>

<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:20px 0;background-color:#f4f4f2;border-radius:10px;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:14px;line-height:22px;color:#333333;">
  <tr>
    <td class="email-meta-key" style="padding:10px 14px 2px;color:#777777;">Nomor tiket</td>
    <td align="right" style="padding:10px 14px 2px;font-weight:600;color:#111111;">{{ $ticketNumber }}</td>
  </tr>
  @if(!empty($statusLabel))
  <tr>
    <td class="email-meta-key" style="padding:2px 14px;color:#777777;">Status</td>
    <td align="right" style="padding:2px 14px;font-weight:600;color:#111111;">{{ $statusLabel }}</td>
  </tr>
  @endif
  @if(!empty($subject))
  <tr>
    <td class="email-meta-key" style="padding:2px 14px 10px;color:#777777;">Subjek</td>
    <td align="right" style="padding:2px 14px 10px;">{{ $subject }}</td>
  </tr>
  @endif
</table>

@if(!empty($body))
<p style="margin:0 0 16px;">{{ $body }}</p>
@endif

@if(!empty($accountUrl))
  @include('emails.partials.button', ['url' => $accountUrl, 'label' => 'Buka Pengaduan Saya'])
@endif

<p style="margin:24px 0 0;">Salam,<br><strong style="color:#111111;">Tim Planet Shoes</strong></p>
@endsection
