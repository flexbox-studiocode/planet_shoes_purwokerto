@extends('admin.layout')
@section('title','Detail tiket')
@section('content')
<div class="admin-title-row"><div><h1>Detail tiket</h1><p class="admin-description">{{ $ticket->ticket_number }} · {{ $ticket->subject }}</p></div><a class="button" href="{{ route('admin.tickets.index') }}">Kembali</a></div>
<div class="admin-columns">
<section class="admin-panel"><h2>Percakapan</h2>
@forelse($ticket->messages as $message)
  <div class="admin-content-row" style="align-items:flex-start;flex-direction:column;gap:4px">
    <strong>{{ $message->user?->name ?? $message->customer?->name ?? 'Sistem' }} <small>{{ $message->created_at->format('d M Y H:i') }}@if($message->is_internal) · internal @endif</small></strong>
    <p>{{ $message->body }}</p>
  </div>
@empty<p class="empty">Belum ada percakapan.</p>@endforelse
@if(! $ticket->isClosed())
<form method="post" action="{{ route('admin.tickets.reply', $ticket) }}" class="admin-form">@csrf
  <label>Balasan untuk pelanggan<textarea name="body" required maxlength="5000">{{ old('body') }}</textarea></label>
  <label class="check"><input type="checkbox" name="is_internal" value="1" @checked(old('is_internal'))> Catatan internal (tidak tampil ke pelanggan)</label>
  <div class="admin-form-actions"><button class="button primary">Kirim balasan</button></div>
</form>
@endif
</section>
<section class="admin-panel"><h2>Pengelolaan tiket</h2>
<table class="admin-table"><tbody>
  <tr><th>Pelanggan</th><td>{{ $ticket->customer?->name }}<small>{{ $ticket->customer?->email }}</small></td></tr>
  <tr><th>Kategori</th><td>{{ $ticket->category }}</td></tr>
  <tr><th>Pesanan terkait</th><td>{{ $ticket->order?->order_number ?? '—' }}</td></tr>
  <tr><th>Dibuat</th><td>{{ $ticket->created_at->format('d M Y H:i') }}</td></tr>
</tbody></table>
<form method="post" action="{{ route('admin.tickets.status', $ticket) }}" class="admin-form">@csrf
  <label>Status<select name="status">@foreach(\App\Models\SupportTicket::STATUSES as $status)<option value="{{ $status }}" @selected($ticket->status === $status)>{{ (new \App\Models\SupportTicket(['status' => $status]))->statusLabel() }}</option>@endforeach</select></label>
  <label>Penanggung jawab<select name="assigned_to"><option value="">Belum ditugaskan</option>@foreach(\App\Models\User::whereIn('role', [\App\Models\User::ROLE_ADMIN, \App\Models\User::ROLE_SERVICE, \App\Models\User::ROLE_ORDER])->orderBy('name')->get() as $staff)<option value="{{ $staff->id }}" @selected($ticket->assigned_to === $staff->id)>{{ $staff->name }}</option>@endforeach</select></label>
  <div class="admin-form-actions"><button class="button primary">Simpan</button></div>
</form>
</section>
</div>
@endsection