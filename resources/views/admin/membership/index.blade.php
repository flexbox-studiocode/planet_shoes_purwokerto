@extends('admin.layout')
@section('title', 'Membership')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Membership</h1>
    <p class="admin-description">Kelola permohonan membership pelanggan dan status keanggotaan Planet Shoes.</p>
  </div>
  <div class="admin-title-actions">
    <a class="button" href="{{ route('admin.members.discount') }}">Program benefit</a>
    <a class="button" href="{{ route('admin.members.accessories') }}">Hadiah aksesori</a>
    <a class="button" href="{{ route('admin.members.loyalty') }}">Poin loyalitas</a>
  </div>
</div>

<div class="admin-cards">
  <article><h2>Total member</h2><p>{{ number_format($stats['total'], 0, ',', '.') }}</p><small>Semua pelanggan terdaftar membership</small></article>
  <article><h2>Member aktif</h2><p>{{ number_format($stats['active'], 0, ',', '.') }}</p><small>Masa berlaku masih aktif</small></article>
  <article><h2>Menunggu</h2><p>{{ number_format($stats['pending'], 0, ',', '.') }}</p><small>Permohonan pending</small></article>
  <article><h2>Ditolak</h2><p>{{ number_format($stats['rejected'], 0, ',', '.') }}</p><small>Permohonan ditolak</small></article>
  <article><h2>Expired</h2><p>{{ number_format($stats['expired'], 0, ',', '.') }}</p><small>Masa berlaku habis</small></article>
  <article><h2>Suspended</h2><p>{{ number_format($stats['suspended'], 0, ',', '.') }}</p><small>Dinonaktifkan admin</small></article>
</div>

<form method="get" class="admin-form inline">
  <label>Cari
    <input name="q" value="{{ $filters['q'] }}" placeholder="Nama, email, telepon, atau #ID" maxlength="100">
  </label>
  <label>Status
    <select name="status">
      @foreach(['active' => 'Aktif', 'inactive' => 'Nonaktif (expired)', 'pending' => 'Menunggu', 'rejected' => 'Ditolak', 'suspended' => 'Suspended', 'all' => 'Semua'] as $value => $label)
        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
      @endforeach
    </select>
  </label>
  <label>Dari tanggal
    <input type="date" name="from" value="{{ $filters['from'] }}">
  </label>
  <label>Sampai tanggal
    <input type="date" name="to" value="{{ $filters['to'] }}">
  </label>
  <button class="button" type="submit">Terapkan</button>
  <a class="text-button" href="{{ route('admin.members.index') }}">Reset</a>
</form>

<section class="admin-list">
  <h2>Daftar member</h2>
  <div class="admin-table-scroll">
    <table class="admin-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Nama</th>
          <th>Email</th>
          <th>Status membership</th>
          <th>Mulai</th>
          <th>Berakhir</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
      @forelse($members as $member)
        <tr>
          <td>#{{ $member->id }}</td>
          <td>{{ $member->name }}</td>
          <td>{{ $member->email }}</td>
          <td>{{ $member->membershipStatusLabel() }}</td>
          <td>{{ $member->membership_starts_at?->locale('id')->translatedFormat('j F Y') ?? '—' }}</td>
          <td>{{ $member->membership_ends_at?->locale('id')->translatedFormat('j F Y') ?? '—' }}</td>
          <td>
            @if($member->membership_status === 'active')
              <form method="post" action="{{ route('admin.members.suspend', $member) }}" class="admin-inline-form">
                @csrf
                <input type="hidden" name="reason" value="Ditangguhkan dari daftar member">
                <button class="button" type="submit">Tangguhkan</button>
              </form>
            @elseif(in_array($member->membership_status, ['suspended', 'expired'], true))
              <form method="post" action="{{ route('admin.members.reactivate', $member) }}" class="admin-inline-form">
                @csrf
                <button class="button" type="submit">Aktifkan kembali</button>
              </form>
            @else
              <span class="muted">—</span>
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="7" class="empty">Belum ada member.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  @include('admin.partials.pagination', ['records' => $members])
</section>

<section class="admin-list">
  <h2>Daftar permohonan</h2>
  <div class="admin-table-scroll">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Nomor permohonan</th>
          <th>Nama pengguna</th>
          <th>Email</th>
          <th>Nomor telepon</th>
          <th>Tanggal pengajuan</th>
          <th>Status</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
      @forelse($applications as $application)
        <tr>
          <td><strong>{{ $application->application_number }}</strong></td>
          <td>{{ $application->applicant_name }}<br><small>#{{ $application->customer_id }}</small></td>
          <td>{{ $application->applicant_email }}</td>
          <td>{{ $application->applicant_phone ?? '—' }}</td>
          <td>{{ $application->submitted_at?->locale('id')->translatedFormat('j F Y H:i') ?? '—' }}</td>
          <td><span class="admin-tag">{{ $application->statusLabel() }}</span></td>
          <td><a class="button" href="{{ route('admin.members.applications.show', $application) }}">Detail</a></td>
        </tr>
      @empty
        <tr><td colspan="7" class="empty">Belum ada permohonan membership.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  @include('admin.partials.pagination', ['records' => $applications])
</section>

<section class="admin-list">
  <h2>Audit trail membership terbaru</h2>
  <div class="admin-table-scroll">
    <table class="admin-table">
      <thead><tr><th>Waktu</th><th>Pelanggan</th><th>Aksi</th><th>Status</th><th>Admin</th><th>Catatan</th></tr></thead>
      <tbody>
      @forelse($histories as $history)
        <tr>
          <td>{{ $history->created_at?->locale('id')->translatedFormat('j F Y H:i') }}</td>
          <td>{{ $history->customer?->name ?? '—' }}</td>
          <td>{{ $history->action }}</td>
          <td>{{ $history->from_status ?? '—' }} → {{ $history->to_status ?? '—' }}</td>
          <td>{{ $history->actor?->name ?? 'Sistem' }}</td>
          <td>{{ $history->note ?? '—' }}</td>
        </tr>
      @empty
        <tr><td colspan="6" class="empty">Belum ada aktivitas membership.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</section>
@endsection
