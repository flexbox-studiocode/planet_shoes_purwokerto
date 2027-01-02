@extends('admin.layout')
@section('title', 'Detail Backup '.$backup->backup_uid)

@section('content')
@php
  $user = auth()->user();
  $report = $backup->report ?? [];
@endphp

<div class="backup-cms" id="backup-detail" data-status="{{ $backup->status }}" data-status-url="{{ route('admin.backups.status', $backup) }}">
  <div class="backup-head">
    <div>
      <h1>{{ $backup->backup_uid }}</h1>
      <p>
        {{ $backup->typeLabel() }} · {{ $backup->scope_label }} · Dibuat oleh {{ $backup->actor_name }} pada {{ $backup->created_at?->format('d M Y, H:i') }}
      </p>
    </div>
    <div class="backup-head-actions">
      <a class="button" href="{{ route('admin.backups.index', ['tab' => 'history']) }}">← Riwayat Backup</a>
      @if($user?->canManage('download-backups') && $backup->hasDownloadableArchive())
        <a class="button primary" href="{{ route('admin.backups.download', $backup) }}">Download Arsip ZIP</a>
      @endif
    </div>
  </div>

  @if(in_array($backup->status, ['pending', 'processing'], true))
    <div class="backup-card">
      <div class="backup-card-head">
        <div>
          <h2 id="live-heading">{{ $backup->status === 'pending' ? 'Dalam Antrean' : 'Proses Sedang Berjalan' }}</h2>
          <p id="live-step">{{ $backup->current_step ?? 'Memproses…' }}</p>
        </div>
        <span class="backup-status is-processing" id="live-status">{{ $backup->statusLabel() }}</span>
      </div>
      <div class="backup-progress"><span id="live-bar" style="width:{{ (int) $backup->progress }}%"></span></div>
      <div class="backup-breakdown-list" style="margin-top:12px">
        <div class="backup-breakdown-card">
          <dl>
            <dt>Record diproses</dt><dd id="live-records">{{ number_format($backup->processed_records, 0, ',', '.') }} / {{ number_format((int) ($backup->summary['total_records'] ?? 0), 0, ',', '.') }}</dd>
            <dt>Media diproses</dt><dd id="live-files">{{ number_format($backup->processed_files, 0, ',', '.') }} / {{ number_format((int) ($backup->summary['total_files'] ?? 0), 0, ',', '.') }}</dd>
            <dt>Arsip sementara</dt><dd id="live-size">{{ \App\Models\Backup::formatBytes((int) $backup->temp_archive_size) }}</dd>
            <dt>Dimulai</dt><dd id="live-started">{{ $backup->started_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') ?? 'Menunggu worker' }}</dd>
          </dl>
        </div>
      </div>
    </div>
  @endif

  @if($backup->error_message)
    <div class="backup-alert is-danger">
      <strong>Catatan Kegagalan:</strong> {{ $backup->error_message }}
    </div>
  @endif

  <div class="backup-kpi-grid">
    <article class="backup-kpi is-accent">
      <span class="backup-kpi-label">Status</span>
      <strong class="backup-kpi-value" style="font-size:20px">{{ $backup->statusLabel() }}</strong>
      <span class="backup-kpi-sub">{{ $backup->current_step ?? '—' }}</span>
    </article>
    <article class="backup-kpi">
      <span class="backup-kpi-label">Total Record</span>
      <strong class="backup-kpi-value">{{ number_format($backup->total_records, 0, ',', '.') }}</strong>
      <span class="backup-kpi-sub">{{ count($backup->modules ?? []) }} modul tercakup</span>
    </article>
    <article class="backup-kpi">
      <span class="backup-kpi-label">File Media</span>
      <strong class="backup-kpi-value">{{ number_format($backup->total_files, 0, ',', '.') }}</strong>
      <span class="backup-kpi-sub">Publik &amp; privat terverifikasi</span>
    </article>
    <article class="backup-kpi">
      <span class="backup-kpi-label">Ukuran Arsip</span>
      <strong class="backup-kpi-value">{{ $backup->formattedSize() }}</strong>
      <span class="backup-kpi-sub">
        @if($backup->deleted_archive_at)
          File arsip telah dihapus
        @elseif($backup->expires_at)
          Kedaluwarsa {{ $backup->expires_at->format('d M Y') }}
        @else
          —
        @endif
      </span>
    </article>
  </div>

  <div class="backup-card">
    <div class="backup-card-head">
      <div>
        <h2>Metadata Arsip</h2>
        <p>Identitas teknis dan checksum integritas.</p>
      </div>
    </div>
    <div class="backup-breakdown-list">
      <div class="backup-breakdown-card">
        <dl>
          <dt>Nama File</dt><dd>{{ $backup->filename ?: '—' }}</dd>
          <dt>Format Version</dt><dd>v{{ $backup->format_version }}</dd>
          <dt>Mode Dependensi</dt><dd>{{ $backup->dependency_mode }}</dd>
          @if($backup->conflict_policy)
            <dt>Kebijakan Konflik</dt><dd>{{ $backup->conflict_policy }}</dd>
          @endif
        </dl>
      </div>
      <div class="backup-breakdown-card">
        <dl>
          <dt>SHA-256 Checksum</dt><dd class="backup-mono">{{ $backup->checksum_sha256 ?: '—' }}</dd>
          <dt>Selesai Pada</dt><dd>{{ $backup->completed_at?->format('d M Y, H:i:s') ?? '—' }}</dd>
          @if($signedDownloadUrl)
            <dt>Link Unduhan Aman (15m)</dt><dd><a href="{{ $signedDownloadUrl }}" style="text-decoration:underline">Signed URL</a></dd>
          @endif
        </dl>
      </div>
    </div>
  </div>

  {{-- Import or Export Report --}}
  @if($backup->type === \App\Models\Backup::TYPE_IMPORT && !empty($report['modules']))
    <div class="backup-card">
      <div class="backup-card-head">
        <div>
          <h2>Laporan Hasil Impor per Modul</h2>
          <p>
            Berhasil: {{ count($report['succeeded_modules'] ?? []) }} modul ·
            Gagal: {{ count($report['failed_modules'] ?? []) }} modul
          </p>
        </div>
      </div>
      <div class="admin-table-scroll">
        <table class="admin-table">
          <thead>
            <tr>
              <th>Modul</th>
              <th>Status</th>
              <th>Baru</th>
              <th>Diperbarui</th>
              <th>Baru (Duplikat Aman)</th>
              <th>Dilewati</th>
              <th>Media Dipulihkan</th>
              <th>Catatan</th>
            </tr>
          </thead>
          <tbody>
            @foreach($report['modules'] as $mKey => $mr)
              <tr>
                <td><strong>{{ $mr['label'] ?? $mKey }}</strong></td>
                <td><span class="backup-status is-{{ $mr['status'] ?? 'failed' }}">{{ ($mr['status'] ?? '') === 'completed' ? 'Berhasil' : 'Gagal (Rollback)' }}</span></td>
                <td>{{ (int) ($mr['inserted'] ?? 0) }}</td>
                <td>{{ (int) ($mr['updated'] ?? 0) }}</td>
                <td>{{ (int) ($mr['created_new'] ?? 0) }}</td>
                <td>{{ (int) ($mr['skipped'] ?? 0) }}</td>
                <td>{{ (int) ($mr['media_restored'] ?? 0) }}</td>
                <td style="font-size:11.5px;max-width:260px">
                  @if(!empty($mr['error']))
                    <span style="color:#991b1b">{{ $mr['error'] }}</span>
                  @elseif(!empty($mr['warnings']))
                    <span style="color:#92400e">{{ implode(' | ', array_slice($mr['warnings'], 0, 3)) }}</span>
                  @else
                    —
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  @elseif(!empty($report['record_counts']))
    <div class="backup-card">
      <div class="backup-card-head">
        <div>
          <h2>Rincian Record yang Diekspor</h2>
          <p>Jumlah aktual record per tabel di dalam arsip ZIP.</p>
        </div>
      </div>
      <div class="backup-breakdown-list">
        @foreach($report['record_counts'] as $mKey => $tableCounts)
          <div class="backup-breakdown-card">
            <h4><span>{{ \App\Services\Backup\BackupModuleRegistry::get($mKey)['label'] ?? $mKey }}</span></h4>
            <dl>
              @foreach($tableCounts as $tName => $cnt)
                <dt>{{ $tName }}</dt><dd>{{ number_format((int) $cnt, 0, ',', '.') }}</dd>
              @endforeach
            </dl>
          </div>
        @endforeach
      </div>
    </div>
  @endif

  @if($user?->canManage('delete-backups') && $backup->canDeleteArchive())
    <div class="backup-card" style="border-color:#fecaca">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
        <div>
          <strong style="font-size:13px;color:#991b1b">Hapus File Arsip Fisik</strong>
          <p style="font-size:12px;color:#666">Hanya menghapus file ZIP di private storage. Riwayat audit backup ini tetap tersimpan permanen.</p>
        </div>
        <button type="button" class="backup-btn-danger" id="btn-open-delete-show">Hapus File Arsip</button>
      </div>
    </div>

    <div class="backup-modal-backdrop" id="delete-show-modal" hidden role="dialog" aria-modal="true">
      <div class="backup-modal">
        <h3>Hapus File Arsip Backup?</h3>
        <p style="font-size:13px;color:#444">
          File ZIP untuk <strong class="backup-mono">{{ $backup->backup_uid }}</strong> akan dihapus permanen dari private storage.
          <strong>Catatan riwayat audit tetap dipertahankan.</strong>
        </p>
        <form method="post" action="{{ route('admin.backups.destroy', $backup) }}">
          @csrf
          @method('DELETE')
          <div class="backup-modal-actions">
            <button type="button" class="button" id="btn-cancel-delete-show">Batal</button>
            <button type="submit" class="backup-btn-danger">Ya, Hapus File Arsip</button>
          </div>
        </form>
      </div>
    </div>
    <script>
      (() => {
        const modal = document.getElementById('delete-show-modal');
        document.getElementById('btn-open-delete-show')?.addEventListener('click', () => { if (modal) modal.hidden = false; });
        document.getElementById('btn-cancel-delete-show')?.addEventListener('click', () => { if (modal) modal.hidden = true; });
      })();
    </script>
  @endif
</div>

@if(in_array($backup->status, ['pending', 'processing'], true))
<script>
(() => {
  const el = document.getElementById('backup-detail');
  if (!el) return;
  const poll = async () => {
    try {
      const res = await fetch(el.dataset.statusUrl, { headers: { 'Accept': 'application/json' } });
      if (!res.ok) return;
      const data = await res.json();
      const bar = document.getElementById('live-bar');
      const step = document.getElementById('live-step');
      const status = document.getElementById('live-status');
      const heading = document.getElementById('live-heading');
      const records = document.getElementById('live-records');
      const files = document.getElementById('live-files');
      const size = document.getElementById('live-size');
      const started = document.getElementById('live-started');
      if (bar) bar.style.width = `${data.progress}%`;
      if (step) step.textContent = data.current_step || '';
      if (status) status.textContent = data.status_label || '';
      if (heading) heading.textContent = data.status === 'pending' ? 'Dalam Antrean' : 'Proses Sedang Berjalan';
      if (records) records.textContent = `${Number(data.processed_records || 0).toLocaleString('id-ID')} / ${Number(data.estimated_total_records || 0).toLocaleString('id-ID')}`;
      if (files) files.textContent = `${Number(data.processed_files || 0).toLocaleString('id-ID')} / ${Number(data.total_files || 0).toLocaleString('id-ID')}`;
      if (size) size.textContent = data.temp_archive_size_human || '0 B';
      if (started && data.started_at) started.textContent = new Date(data.started_at).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' });
      if (['completed', 'failed', 'cancelled'].includes(data.status)) {
        location.reload();
        return;
      }
    } catch {}
    setTimeout(poll, 2000);
  };
  setTimeout(poll, 1500);
})();
</script>
@endif
@endsection
