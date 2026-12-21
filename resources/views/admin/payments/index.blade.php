@extends('admin.layout')
@section('title','Pembayaran')
@section('content')
<div class="admin-title-row"><div><h1>Pembayaran</h1><p class="admin-description">Pantau transaksi, bukti pembayaran, dan rekonsiliasi sistem.</p></div><a class="button" href="{{ route('admin.reports.index') }}">Laporan pembayaran</a></div>
<div class="admin-cards">@foreach(['paid'=>'Pembayaran berhasil','pending'=>'Menunggu','failed'=>'Gagal','expired'=>'Kedaluwarsa'] as $key=>$label)
<article><h2>{{ $label }}</h2><p>{{ $totals->get($key)?->total ?? 0 }}</p><small>Rp{{ number_format((float)($totals->get($key)?->amount ?? 0),0,',','.') }}</small></article>
@endforeach</div>
<section class="admin-list">
<form method="get" class="admin-filters">
  <input aria-label="Cari referensi atau pesanan" name="q" type="search" value="{{ request('q') }}" placeholder="Cari referensi atau nomor pesanan...">
  <select aria-label="Provider" name="provider"><option value="">Semua provider</option>@foreach(['manual','doit','mock'] as $p)<option value="{{ $p }}" @selected(request('provider')===$p)>{{ $p }}</option>@endforeach</select>
  <select aria-label="Status pembayaran" name="status"><option value="">Semua status</option>@foreach(\App\Enums\PaymentStatus::cases() as $status)<option value="{{ $status->value }}" @selected(request('status')===$status->value)>{{ $status->label() }}</option>@endforeach</select><button class="button">Filter</button>
</form>
<div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Referensi</th><th>Pesanan</th><th>Metode</th><th>Nominal</th><th>Status</th><th>Rekonsiliasi</th><th>Aksi</th></tr></thead><tbody>
@forelse($payments as $payment)
<tr><td>{{ $payment->provider_reference ?? '—' }}</td><td><a href="{{ route('admin.orders.show',$payment->order) }}">{{ $payment->order?->order_number }}</a></td><td>{{ $payment->method }}<small>{{ $payment->provider }}</small></td>
<td>Rp{{ number_format((float)$payment->amount,0,',','.') }}</td><td><span class="admin-badge {{ $payment->status->value==='paid' ? 'green' : ($payment->status->value==='pending' ? 'yellow' : '') }}">{{ $payment->status->label() }}</span></td>
<td>@if($payment->provider==='manual'){{ $payment->approved_at ? 'Diverifikasi admin' : 'Belum diperiksa' }}@elseif($payment->provider==='mock')Pengujian lokal@elseif($payment->status->value==='paid' && $payment->notifications->contains(fn($n)=>$n->processing_status==='processed'))Notifikasi terverifikasi@else Belum terverifikasi @endif</td>
<td>
@if($payment->proof_path)<a href="{{ route('admin.payments.proof',$payment) }}">Unduh bukti</a>@endif
@if(auth()->user()->canManage('manage-payments') && $payment->provider === 'doit' && $payment->status->value !== 'paid')
<form method="post" action="{{ route('admin.payments.reconcile',$payment) }}" style="display:inline">@csrf<button class="text-button" title="Cek status ke DOIT.id">Cek status</button></form>
@endif
@if(auth()->user()->canManage('manage-payments') && $payment->provider === 'manual' && $payment->status->value==='pending' && $payment->proof_path)
<details><summary>Periksa bukti</summary><form method="post" action="{{ route('admin.payments.approve',$payment) }}" data-confirm="Setujui bukti transfer yang telah diperiksa?" data-confirm-message="Pembayaran akan ditandai terverifikasi setelah disetujui." data-confirm-label="Ya, Setujui">@csrf<button class="button primary">Setujui</button></form>
<form method="post" action="{{ route('admin.payments.reject',$payment) }}">@csrf<label>Alasan tolak<input name="reason" required></label><button class="button">Tolak</button></form></details>
@endif</td></tr>
@empty<tr><td colspan="7" class="empty">Belum ada pembayaran.</td></tr>@endforelse
</tbody></table></div>@include('admin.partials.pagination',['records'=>$payments])
</section><p class="admin-note">Pembayaran gateway mengikuti notifikasi terverifikasi. Bukti transfer manual mengikuti prosedur pemeriksaan yang sudah tersedia.</p>
@endsection
