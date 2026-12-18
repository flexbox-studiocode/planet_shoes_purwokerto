@extends('admin.layout')
@section('title','Support Ticket')
@section('content')
<div class="admin-title-row"><div><h1>Support Ticket</h1><p class="admin-description">Antrean pengaduan dan tiket layanan pelanggan.</p></div></div>
<section class="admin-list">
<nav class="admin-tabs" aria-label="Status tiket">
  <a href="{{ route('admin.tickets.index', array_filter(['q' => request('q')])) }}" @if(!request('status')) aria-current="page" @endif>Semua ({{ $counts->sum() }})</a>
  @foreach(\App\Models\SupportTicket::STATUSES as $status)
    <a href="{{ route('admin.tickets.index', array_filter(['status' => $status, 'q' => request('q')])) }}" @if(request('status') === $status) aria-current="page" @endif>{{ (new \App\Models\SupportTicket(['status' => $status]))->statusLabel() }} ({{ $counts[$status] ?? 0 }})</a>
  @endforeach
</nav>
<form method="get" class="admin-filters">
  <label>Cari tiket<input aria-label="Cari tiket" name="q" type="search" value="{{ request('q') }}" placeholder="Nomor tiket, subjek, atau pelanggan..."></label>
  <input type="hidden" name="status" value="{{ request('status') }}">
  <button class="button" type="submit">Cari</button>
</form>
<div class="admin-table-scroll">
<table class="admin-table"><thead><tr><th>Nomor</th><th>Subjek</th><th>Pelanggan</th><th>Kategori</th><th>Status</th><th>Balasan</th><th>Masuk</th><th><span class="sr-only">Aksi</span></th></tr></thead><tbody>
@forelse($tickets as $ticket)
  <tr>
    <td>{{ $ticket->ticket_number }}</td>
    <td>{{ $ticket->subject }}</td>
    <td>{{ $ticket->customer?->name ?? '—' }}</td>
    <td>{{ $ticket->category }}</td>
    <td><span class="admin-badge {{ $ticket->isClosed() ? 'green' : 'yellow' }}">{{ $ticket->statusLabel() }}</span></td>
    <td>{{ $ticket->messages_count }}</td>
    <td>{{ $ticket->created_at->format('d M Y') }}</td>
    <td><a href="{{ route('admin.tickets.show', $ticket) }}">Buka</a></td>
  </tr>
@empty
  <tr><td colspan="8" class="empty">Belum ada tiket masuk.</td></tr>
@endforelse
</tbody></table>
</div>
@include('admin.partials.pagination', ['records' => $tickets])
</section>
@endsection