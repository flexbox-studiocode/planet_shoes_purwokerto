@extends('admin.layout')
@section('title', 'Permohonan '.$application->application_number)
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Permohonan {{ $application->application_number }}</h1>
    <p class="admin-description">Status: <strong>{{ $application->statusLabel() }}</strong> · Pelanggan: {{ $application->applicant_name }}</p>
  </div>
  <a class="button" href="{{ route('admin.members.index') }}">Kembali</a>
</div>

<div class="admin-columns">
  <div>
    <section class="admin-panel">
      <h2>Identitas pelanggan</h2>
      <dl class="admin-totals">
        <div><dt>Nama lengkap</dt><dd>{{ $application->full_name ?? $application->applicant_name }}</dd></div>
        <div><dt>Gender</dt><dd>{{ $application->genderLabel() }}</dd></div>
        <div><dt>Tanggal lahir</dt><dd>{{ $application->birth_date?->locale('id')->translatedFormat('j F Y') ?? '—' }}</dd></div>
        <div><dt>Email</dt><dd>{{ $application->applicant_email }}</dd></div>
        <div><dt>No HP</dt><dd>{{ $application->applicant_phone ?? '—' }}</dd></div>
        <div><dt>Provinsi</dt><dd>{{ $application->province ?? '—' }}</dd></div>
        <div><dt>Kabupaten / Kota</dt><dd>{{ $application->regency ?? '—' }}</dd></div>
        <div><dt>Kecamatan</dt><dd>{{ $application->district ?? '—' }}</dd></div>
        <div><dt>Alamat</dt><dd>{{ $application->address ?? '—' }}</dd></div>
        <div><dt>Kode pos</dt><dd>{{ $application->postal_code ?? '—' }}</dd></div>
        <div><dt>Biaya pendaftaran</dt><dd>Rp {{ number_format((int) ($application->registration_fee ?? 15000), 0, ',', '.') }}</dd></div>
        @if($application->identity_number)<div><dt>Nomor identitas</dt><dd>{{ $application->identity_number }}</dd></div>@endif
        @if($application->note)<div><dt>Catatan</dt><dd>{{ $application->note }}</dd></div>@endif
      </dl>
    </section>

    <section class="admin-panel">
      <h2>Bukti pembayaran Rp 15.000</h2>
      @if($application->hasPaymentProof())
        <div class="admin-member-proof">
          <a href="{{ route('admin.members.applications.proof', $application) }}" target="_blank" rel="noopener">
            <img src="{{ route('admin.members.applications.proof', $application) }}" alt="Bukti pembayaran {{ $application->application_number }}" style="max-width: 100%; max-height: 360px; object-fit: contain; border: 1px solid #ddd; border-radius: 8px; background: #fafafa;">
          </a>
          <p class="muted" style="margin-top: 10px;">
            {{ $application->payment_proof_original_name ?: 'bukti-pembayaran' }}
            @if($application->payment_proof_size) · {{ number_format($application->payment_proof_size / 1024, 0, ',', '.') }} KB @endif
          </p>
          <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-top: 8px;">
            <a class="button" href="{{ route('admin.members.applications.proof', $application) }}" target="_blank" rel="noopener">Buka gambar penuh</a>
            <a class="button" href="{{ route('admin.members.applications.proof', ['application' => $application, 'download' => 1]) }}">Unduh bukti</a>
          </div>
        </div>
      @else
        <p class="muted">Belum ada bukti pembayaran yang diunggah.</p>
      @endif
    </section>

    <section class="admin-panel">
      <h2>Syarat &amp; ketentuan</h2>
      <p>Status persetujuan: <strong>{{ $application->terms_accepted ? 'Disetujui pelanggan' : 'Belum disetujui' }}</strong>@if($application->terms_version) · Versi {{ $application->terms_version }}@endif</p>
      <p class="muted">Tanggal pengajuan: {{ $application->submitted_at?->locale('id')->translatedFormat('j F Y H:i') ?? '—' }}</p>
      @if($application->decided_at)
        <p class="muted">Tanggal keputusan: {{ $application->decided_at->locale('id')->translatedFormat('j F Y H:i') }}</p>
      @endif
      @if($application->reviewer)
        <p class="muted">Ditinjau oleh: {{ $application->reviewer->name }}</p>
      @endif
      @if($application->rejection_reason)
        <p class="admin-errors">Alasan penolakan: {{ $application->rejection_reason }}</p>
      @endif
    </section>

    <section class="admin-panel">
      <h2>Riwayat permohonan</h2>
      <div class="admin-table-scroll">
        <table class="admin-table">
          <thead><tr><th>Waktu</th><th>Aksi</th><th>Status</th><th>Admin</th><th>Catatan</th></tr></thead>
          <tbody>
          @forelse($histories as $history)
            <tr>
              <td>{{ $history->created_at?->locale('id')->translatedFormat('j F Y H:i') }}</td>
              <td>{{ $history->action }}</td>
              <td>{{ $history->from_status ?? '—' }} → {{ $history->to_status ?? '—' }}</td>
              <td>{{ $history->actor?->name ?? 'Sistem' }}</td>
              <td>{{ $history->note ?? '—' }}</td>
            </tr>
          @empty
            <tr><td colspan="5" class="empty">Belum ada riwayat.</td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
    </section>
  </div>

  <div>
    <section class="admin-panel">
      <h2>Status sekarang</h2>
      <dl class="admin-totals">
        <div><dt>Status pelanggan</dt><dd>{{ $application->customer?->membershipStatusLabel() ?? '—' }}</dd></div>
        <div><dt>Mulai</dt><dd>{{ $application->customer?->membership_starts_at?->locale('id')->translatedFormat('j F Y') ?? '—' }}</dd></div>
        <div><dt>Berakhir</dt><dd>{{ $application->customer?->membership_ends_at?->locale('id')->translatedFormat('j F Y') ?? '—' }}</dd></div>
        <div><dt>Poin</dt><dd>{{ number_format((int) ($application->customer?->membership_points ?? 0), 0, ',', '.') }}</dd></div>
      </dl>
    </section>

    @if($application->status === \App\Models\MembershipApplication::STATUS_PENDING)
      <section class="admin-panel">
        <h2>Setujui permohonan</h2>
        <form method="post" action="{{ route('admin.members.applications.approve', $application) }}" class="admin-form">
          @csrf
          <label>Catatan admin (opsional)<input name="note" maxlength="500" value="{{ old('note') }}"></label>
          <button class="button primary" type="submit">Setujui permohonan</button>
        </form>
        <p class="muted">Menyetujui akan mengaktifkan membership pelanggan selama {{ \App\Services\Member\MembershipService::DEFAULT_DURATION_MONTHS }} bulan (3 tahun).</p>
      </section>
      <section class="admin-panel">
        <h2>Tolak permohonan</h2>
        <form method="post" action="{{ route('admin.members.applications.reject', $application) }}" class="admin-form">
          @csrf
          <label>Alasan penolakan (wajib)<textarea name="reason" rows="3" maxlength="500" required>{{ old('reason') }}</textarea></label>
          <label>Catatan admin (opsional)<input name="note" maxlength="500" value="{{ old('note') }}"></label>
          <button class="button" type="submit">Tolak permohonan</button>
        </form>
      </section>
    @elseif($application->customer)
      <section class="admin-panel">
        <h2>Kelola status membership</h2>
        @if($application->customer->membership_status === 'active')
          <form method="post" action="{{ route('admin.members.suspend', $application->customer) }}" class="admin-form">
            @csrf
            <label>Alasan penangguhan (wajib)<textarea name="reason" rows="2" maxlength="500" required>{{ old('reason') }}</textarea></label>
            <button class="button" type="submit">Tangguhkan membership</button>
          </form>
        @endif
        @if(in_array($application->customer->membership_status, ['suspended', 'expired'], true))
          <form method="post" action="{{ route('admin.members.reactivate', $application->customer) }}" class="admin-form">
            @csrf
            <label>Catatan (opsional)<input name="note" maxlength="500" value="{{ old('note') }}"></label>
            <button class="button primary" type="submit">Aktifkan kembali</button>
          </form>
        @endif
        <form method="post" action="{{ route('admin.members.extend', $application->customer) }}" class="admin-form">
          @csrf
          <label>Perpanjang (bulan)<input type="number" name="months" min="1" max="120" value="{{ \App\Services\Member\MembershipService::DEFAULT_DURATION_MONTHS }}" required></label>
          <label>Catatan (opsional)<input name="note" maxlength="500" value="{{ old('note') }}"></label>
          <button class="button" type="submit">Perpanjang masa berlaku</button>
        </form>
      </section>
    @endif
  </div>
</div>
@endsection
