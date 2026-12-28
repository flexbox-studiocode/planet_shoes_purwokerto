@extends('admin.layout')
@section('title','Pengaduan')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Pengaduan</h1>
    <p class="admin-description">Tindak lanjuti kendala pelanggan. {{ $openCount }} tiket aktif.</p>
  </div>
  @if(auth()->user()?->canManage('manage-reviews'))
    <a class="button" href="{{ route('admin.reviews.index') }}">Kelola ulasan produk</a>
  @endif
</div>

<section class="admin-form">
  <form method="get" class="admin-filters" action="{{ route('admin.complaints.index') }}">
    <label>Cari
      <input type="search" name="q" value="{{ request('q') }}" placeholder="Nomor tiket, subjek, nama atau email pelanggan">
    </label>
    <label>Status
      <select name="status">
        <option value="">Semua status</option>
        @foreach(\App\Models\Complaint::STATUSES as $value => $label)
          <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
        @endforeach
      </select>
    </label>
    <label>Prioritas
      <select name="priority">
        <option value="">Semua prioritas</option>
        @foreach(\App\Models\Complaint::PRIORITIES as $value => $label)
          <option value="{{ $value }}" @selected(request('priority') === $value)>{{ $label }}</option>
        @endforeach
      </select>
    </label>
    <label>Kategori
      <select name="category">
        <option value="">Semua kategori</option>
        @foreach(\App\Models\Complaint::CATEGORIES as $value => $label)
          <option value="{{ $value }}" @selected(request('category') === $value)>{{ $label }}</option>
        @endforeach
      </select>
    </label>
    <label>Penanggung jawab
      <select name="assigned">
        <option value="">Semua</option>
        <option value="unassigned" @selected(request('assigned') === 'unassigned')>Belum ditugaskan</option>
        @foreach($supportUsers as $user)
          <option value="{{ $user->id }}" @selected((string) request('assigned') === (string) $user->id)>{{ $user->name }}</option>
        @endforeach
      </select>
    </label>
    <button type="submit" class="button">Terapkan</button>
    @if(request()->hasAny(['q','status','priority','category','assigned']))
      <a class="button" href="{{ route('admin.complaints.index') }}">Reset</a>
    @endif
  </form>
</section>

<section class="admin-list">
  <div class="admin-table-scroll">
  <table class="admin-table">
    <thead>
      <tr>
        <th>Tiket</th>
        <th>Pelanggan</th>
        <th>Kategori / pesanan</th>
        <th>Prioritas</th>
        <th>Masuk</th>
        <th>Status</th>
        <th>Penanggung jawab</th>
      </tr>
    </thead>
    <tbody>
      @forelse($complaints as $complaint)
        <tr>
          <td>
            <a href="{{ route('admin.complaints.editor', $complaint) }}"><strong>{{ $complaint->ticket_number }}</strong></a><br>
            <small>{{ \Illuminate\Support\Str::limit($complaint->subject, 60) }}</small>
          </td>
          <td>
            {{ $complaint->customer?->name }}<br>
            <small>{{ $complaint->customer?->email }}</small>
          </td>
          <td>
            {{ $complaint->categoryLabel() }}<br>
            <small>{{ $complaint->order?->order_number ?? 'Tanpa pesanan' }}</small>
          </td>
          <td>
            <span class="admin-badge {{ $complaint->priority === 'urgent' ? '' : ($complaint->priority === 'high' ? 'yellow' : '') }}">{{ $complaint->priorityLabel() }}</span>
          </td>
          <td>{{ $complaint->created_at?->format('d M Y H:i') }}</td>
          <td>
            <span class="admin-badge {{ in_array($complaint->status, ['resolved','closed']) ? 'green' : ($complaint->status === 'waiting_customer' ? 'yellow' : '') }}">{{ $complaint->statusLabel() }}</span>
          </td>
          <td>{{ $complaint->assignee?->name ?? 'Belum ditugaskan' }}</td>
        </tr>
      @empty
        <tr><td colspan="7" class="empty">Belum ada pengaduan.</td></tr>
      @endforelse
    </tbody>
  </table>
  </div>
  {{ $complaints->links() }}
</section>
@endsection
