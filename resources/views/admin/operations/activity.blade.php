@extends('admin.layout')
@section('title','Log aktivitas')
@section('content')
<h1>Log aktivitas</h1>
<p class="admin-description">Log administratif dan kesehatan teknis aplikasi.</p>
@if(auth()->user()->canManage('manage-settings'))
  @include('admin.partials.settings-tabs')
@endif

<nav class="admin-tabs" aria-label="Jenis log">
  <a href="{{ route('admin.settings.activity', array_merge(request()->except(['tab','admin_page','system_page']), ['tab'=>'admin'])) }}" @if($tab === 'admin') aria-current="page" @endif>Log Admin</a>
  @if(auth()->user()->canManage('view-logs'))
    <a href="{{ route('admin.settings.activity', array_merge(request()->except(['tab','admin_page','system_page']), ['tab'=>'system'])) }}" @if($tab === 'system') aria-current="page" @endif>Log Sistem</a>
  @endif
</nav>

@if($tab === 'system')
  <section class="admin-list">
    <form method="get" class="seller-product-filters" role="search">
      <input type="hidden" name="tab" value="system">
      <div class="seller-search-row">
        <input name="q" type="search" value="{{ request('q') }}" placeholder="Cari komponen, event, atau pesan">
        <select name="severity" aria-label="Severity">
          <option value="">Semua severity</option>
          @foreach(['debug','info','notice','warning','error','critical'] as $severity)
            <option value="{{ $severity }}" @selected(request('severity') === $severity)>{{ ucfirst($severity) }}</option>
          @endforeach
        </select>
        <button class="button primary" type="submit">Filter</button>
      </div>
    </form>
    <div class="admin-table-scroll">
      <table class="admin-table">
        <thead><tr><th>Waktu WIB</th><th>Severity</th><th>Komponen</th><th>Event</th><th>Pesan</th><th>Execution ID</th><th>Durasi</th><th>Hasil</th></tr></thead>
        <tbody>
          @forelse($systemLogs as $row)
            <tr>
              <td>{{ $row->occurred_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }}</td>
              <td><span class="admin-badge" data-status="{{ $row->severity }}">{{ strtoupper($row->severity) }}</span></td>
              <td>{{ $row->component }}</td>
              <td>{{ $row->event }}</td>
              <td>{{ Str::limit($row->message, 180) }}</td>
              <td><code>{{ $row->execution_id ?: '—' }}</code></td>
              <td>{{ $row->duration_ms !== null ? number_format($row->duration_ms).' ms' : '—' }}</td>
              <td>{{ $row->result }}</td>
            </tr>
          @empty
            <tr><td colspan="8" class="empty">Belum ada log sistem.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @include('admin.partials.pagination',['records'=>$systemLogs])
  </section>
@else
  <section class="admin-list">
    <form method="get" class="seller-product-filters" role="search">
      <input type="hidden" name="tab" value="admin">
      <div class="seller-search-row">
        <input name="q" type="search" value="{{ request('q') }}" placeholder="Cari admin, aksi, atau objek">
        <input name="action" type="search" value="{{ request('action') }}" placeholder="Filter action">
        <button class="button primary" type="submit">Filter</button>
      </div>
    </form>
    <div class="admin-table-scroll">
      <table class="admin-table">
        <thead><tr><th>Waktu WIB</th><th>Admin</th><th>Role</th><th>Cabang</th><th>Action</th><th>Objek</th><th>Ringkasan</th><th>IP</th></tr></thead>
        <tbody>
          @forelse($adminLogs as $row)
            <tr>
              <td>{{ $row->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }}</td>
              <td>{{ $row->actor_name ?: 'Sistem' }}</td>
              <td>{{ $row->actor_role ?: '—' }}</td>
              <td>{{ $row->branch?->name ?: 'Lintas cabang' }}</td>
              <td><code>{{ $row->action }}</code></td>
              <td>{{ $row->auditable_type ? class_basename($row->auditable_type).' #'.$row->auditable_id : '—' }}</td>
              <td>
                @if($row->metadata)
                  {{ \Illuminate\Support\Str::limit(json_encode($row->metadata, JSON_UNESCAPED_UNICODE), 160) }}
                @else
                  —
                @endif
              </td>
              <td>{{ $row->ip_address ?: '—' }}</td>
            </tr>
          @empty
            <tr><td colspan="8" class="empty">Belum ada log admin.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @include('admin.partials.pagination',['records'=>$adminLogs])
  </section>
@endif
@endsection
