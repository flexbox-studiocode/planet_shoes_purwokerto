@extends('admin.layout')
@section('title','Event')
@section('content')
<div class="admin-title-row"><div><h1>Event</h1><p class="admin-description">Kelola jadwal, banner, lokasi, dan status publikasi.</p></div><a class="button primary" href="{{ route('admin.events.create') }}">Tambah event</a></div>
<section class="admin-list" data-bulk-scope data-bulk-endpoint="{{ route('admin.events.bulk-archive') }}" data-bulk-resource="event">
<form method="get" class="admin-filters">
  <input aria-label="Cari event" name="q" type="search" value="{{ request('q') }}" placeholder="Cari judul atau lokasi event...">
  <select aria-label="Status event" name="status"><option value="">Semua status</option>@foreach(['draft'=>'Draft','published'=>'Terbit','archived'=>'Arsip'] as $value=>$label)<option value="{{ $value }}" @selected(request('status')===$value)>{{ $label }}</option>@endforeach</select>
  <button class="button" type="submit">Filter</button>
</form>
@include('admin.partials.bulk-bar', ['endpoint' => route('admin.events.bulk-archive'), 'resource' => 'event'])
<div class="admin-table-scroll"><table class="admin-table"><thead><tr>
  <th class="admin-check"><input type="checkbox" data-bulk-all aria-label="Pilih semua event di halaman ini"></th>
  <th>Event</th><th>Jadwal</th><th>Lokasi</th><th>Urutan</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
@forelse($events as $event)
<tr>
  <td class="admin-check"><input type="checkbox" data-bulk-item value="{{ $event->id }}" aria-label="Pilih {{ $event->title_id }}"></td>
  <td><strong>{{ $event->title_id }}</strong><small>{{ $event->title_en }}</small></td>
  <td>{{ $event->starts_at?->format('d M Y H:i') ?? '—' }}<br><small>{{ $event->ends_at?->format('d M Y H:i') }}</small></td>
  <td>{{ $event->location ?? '—' }}</td>
  <td><span class="admin-badge {{ $event->status === 'published' ? 'green' : ($event->status === 'archived' ? 'red' : 'yellow') }}">{{ $event->statusLabel() }}</span>@unless($event->is_active)<span class="admin-badge red">Arsip</span>@endunless</td>
  <td class="admin-actions"><a href="{{ route('admin.events.edit', $event) }}">Edit</a>
    @if($event->is_active)
      <form method="post" action="{{ route('admin.events.archive', $event) }}" class="inline-delete" data-confirm="Arsipkan event ini?" data-confirm-message="Event tidak akan tampil lagi sebagai event aktif di website." data-confirm-label="Ya, Arsipkan">@csrf<button type="submit">Hapus</button></form>
    @else
      <form method="post" action="{{ route('admin.events.restore', $event) }}" class="inline-delete" data-confirm="Pulihkan event ini?" data-confirm-message="Event akan kembali terbit dan tampil di website." data-confirm-label="Ya, Pulihkan">@csrf<button type="submit">Pulihkan</button></form>
      <form method="post" action="{{ route('admin.events.force-destroy', $event) }}" class="inline-delete" data-confirm="Hapus permanen event ini?" data-confirm-message="Event beserta gambarnya akan dihapus dari database dan tidak bisa dikembalikan." data-confirm-label="Ya, Hapus Permanen">@csrf<button type="submit" class="text-danger">Hapus permanen</button></form>
    @endif
  </td>
</tr>
@empty<tr><td colspan="6" class="empty">Belum ada data event.</td></tr>@endforelse
</tbody></table></div>
@include('admin.partials.pagination', ['records' => $events])
</section>
<p class="admin-note">Event yang diarsipkan tidak tampil di halaman kegiatan. Data tetap tersimpan sehingga histori dapat dipulihkan.</p>
<a class="button" href="{{ route('events') }}">Lihat halaman kegiatan</a>
@endsection
