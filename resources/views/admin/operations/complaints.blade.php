@extends('admin.layout')
@section('title','Pengaduan')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Pengaduan</h1>
    <p class="admin-description">Tindak lanjuti kendala pelanggan. {{ $openCount }} tiket aktif.</p>
  </div>
  <div class="admin-actions">
    @if(auth()->user()?->canManage('manage-reviews'))
      <a class="button" href="{{ route('admin.reviews.index') }}">Kelola ulasan produk</a>
    @endif
  </div>
</div>

<div class="admin-cards complaint-stats" aria-label="Ringkasan pengaduan">
  @php
    $statCards = [
      ['key' => 'total', 'label' => 'Total Tiket', 'tone' => 'grey', 'query' => []],
      ['key' => 'open', 'label' => 'Terbuka', 'tone' => 'red', 'query' => ['status' => 'open']],
      ['key' => 'in_progress', 'label' => 'Diproses', 'tone' => 'blue', 'query' => ['status' => 'in_progress']],
      ['key' => 'waiting_customer', 'label' => 'Menunggu Pelanggan', 'tone' => 'orange', 'query' => ['status' => 'waiting_customer']],
      ['key' => 'resolved', 'label' => 'Selesai', 'tone' => 'green', 'query' => ['status' => 'resolved']],
      ['key' => 'urgent', 'label' => 'Mendesak', 'tone' => 'red', 'query' => ['priority' => 'urgent']],
    ];
  @endphp
  @foreach($statCards as $card)
    <article class="complaint-stat-card">
      <h2><span class="complaint-stat-dot tone-{{ $card['tone'] }}" aria-hidden="true"></span>{{ $card['label'] }}</h2>
      <p>{{ number_format((int) ($stats[$card['key']] ?? 0), 0, ',', '.') }}</p>
      <small><a href="{{ route('admin.complaints.index', $card['query']) }}">Lihat {{ strtolower($card['label']) }}</a></small>
    </article>
  @endforeach
</div>

<section class="admin-form complaint-filter-panel">
  <form method="get" class="admin-filters" action="{{ route('admin.complaints.index') }}" aria-label="Filter pengaduan">
    <label>Cari
      <input type="search" name="q" value="{{ request('q') }}" maxlength="120" placeholder="Nomor tiket, subjek, nama atau email pelanggan">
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
    <button type="submit" class="button primary">Terapkan</button>
    @if(request()->hasAny(['q','status','priority','category','assigned']))
      <a class="button" href="{{ route('admin.complaints.index') }}">Reset</a>
    @endif
  </form>
</section>

<section class="admin-list complaint-list-panel">
  <div class="admin-table-scroll">
    <table class="admin-table complaint-table">
      <thead>
        <tr>
          <th>Tiket</th>
          <th>Pelanggan</th>
          <th>WhatsApp</th>
          <th>Subjek</th>
          <th>Kategori</th>
          <th>Pesanan</th>
          <th>Prioritas</th>
          <th>Status</th>
          <th>Penanggung jawab</th>
          <th>Tanggal</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        @forelse($complaints as $complaint)
          @php
            $phone = $complaint->order?->recipient_phone ?: $complaint->customer?->phone;
            $waUrl = $complaint->customerWhatsAppUrl();
            $detailUrl = route('admin.complaints.editor', $complaint);
          @endphp
          <tr>
            <td data-label="Tiket">
              <div class="complaint-cell">
                <a href="{{ $detailUrl }}"><strong>{{ $complaint->ticket_number }}</strong></a>
                <small>#{{ $complaint->id }}</small>
              </div>
            </td>
            <td data-label="Pelanggan">
              <div class="complaint-cell">
                <strong>{{ $complaint->customer?->name ?? '—' }}</strong>
                <small>{{ $complaint->customer?->email ?? '—' }}</small>
              </div>
            </td>
            <td data-label="WhatsApp">
              <div class="complaint-cell">
                @if($phone)
                  <span>{{ $phone }}</span>
                  @if($waUrl)
                    <small><a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer">Chat WhatsApp →</a></small>
                  @endif
                @else
                  <span class="muted">Belum ada nomor</span>
                @endif
              </div>
            </td>
            <td data-label="Subjek">
              <div class="complaint-cell complaint-subject">
                <span>{{ \Illuminate\Support\Str::limit($complaint->subject, 70) }}</span>
              </div>
            </td>
            <td data-label="Kategori">
              <div class="complaint-cell">
                <span>{{ $complaint->categoryLabel() }}</span>
              </div>
            </td>
            <td data-label="Pesanan">
              <div class="complaint-cell">
                @if($complaint->order)
                  <a href="{{ route('admin.orders.show', $complaint->order) }}"><strong>{{ $complaint->order->order_number }}</strong></a>
                @else
                  <span class="muted">Tanpa pesanan</span>
                @endif
              </div>
            </td>
            <td data-label="Prioritas">
              <div class="complaint-cell">
                <span class="{{ \App\Support\StatusPresentation::adminComplaintPriorityBadge($complaint->priority) }}">{{ $complaint->priorityLabel() }}</span>
              </div>
            </td>
            <td data-label="Status">
              <div class="complaint-cell">
                <span class="{{ \App\Support\StatusPresentation::adminComplaintStatusBadge($complaint->status) }}">{{ $complaint->statusLabel() }}</span>
              </div>
            </td>
            <td data-label="Penanggung jawab">
              <div class="complaint-cell">
                <span>{{ $complaint->assignee?->name ?? 'Belum ditugaskan' }}</span>
              </div>
            </td>
            <td data-label="Tanggal">
              <div class="complaint-cell">
                <span>{{ $complaint->created_at?->format('d M Y H:i') ?? '—' }}</span>
                @if($complaint->updated_at && $complaint->updated_at->ne($complaint->created_at))
                  <small>Diperbarui {{ $complaint->updated_at->format('d M Y H:i') }}</small>
                @endif
              </div>
            </td>
            <td data-label="Aksi">
              <div class="complaint-cell complaint-cell-actions">
                <a class="button primary" href="{{ $detailUrl }}">Detail</a>
                @if($waUrl)
                  <a class="button" href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer">WhatsApp</a>
                @endif
              </div>
            </td>
          </tr>
        @empty
          <tr class="complaint-empty-row">
            <td colspan="11" class="empty">Belum ada pengaduan yang sesuai filter.</td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>
  @include('admin.partials.pagination', ['records' => $complaints])
</section>
<p class="admin-note">Daftar pengaduan dibatasi sesuai cabang akun admin. Catatan internal hanya terlihat oleh admin dan tidak pernah ditampilkan ke pelanggan.</p>
@endsection
