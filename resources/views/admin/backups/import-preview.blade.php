@extends('admin.layout')
@section('title', 'Preview Impor Backup')

@section('content')
<div class="backup-cms">
  <div class="backup-head">
    <div>
      <h1>Preview Sebelum Impor</h1>
      <p>
        Periksa integritas arsip, modul yang tersedia, potensi konflik, serta dependensi sebelum menyetujui proses pemulihan data.
      </p>
    </div>
    <div class="backup-head-actions">
      <a class="button" href="{{ route('admin.backups.index', ['tab' => 'import']) }}">← Kembali ke Impor</a>
    </div>
  </div>

  <div class="backup-kpi-grid">
    <article class="backup-kpi is-accent">
      <span class="backup-kpi-label">ID Backup Sumber</span>
      <strong class="backup-kpi-value backup-mono" style="font-size:16px">{{ $preview['backup_id'] ?? $staging->staging_uid }}</strong>
      <span class="backup-kpi-sub">Format v{{ $preview['format_version'] ?? '1.0' }} · Checksum SHA-256 valid</span>
    </article>
    <article class="backup-kpi">
      <span class="backup-kpi-label">Total Record</span>
      <strong class="backup-kpi-value">{{ number_format((int) ($preview['total_records'] ?? 0), 0, ',', '.') }}</strong>
      <span class="backup-kpi-sub">{{ number_format((int) ($preview['total_new'] ?? 0), 0, ',', '.') }} baru · {{ number_format((int) ($preview['total_conflicts'] ?? 0), 0, ',', '.') }} potensi konflik</span>
    </article>
    <article class="backup-kpi">
      <span class="backup-kpi-label">File Media</span>
      <strong class="backup-kpi-value">{{ number_format((int) ($preview['total_media'] ?? 0), 0, ',', '.') }}</strong>
      <span class="backup-kpi-sub">{{ (int) ($preview['public_media'] ?? 0) }} publik · {{ (int) ($preview['private_media'] ?? 0) }} privat</span>
    </article>
    <article class="backup-kpi">
      <span class="backup-kpi-label">Cakupan Arsip</span>
      <strong class="backup-kpi-value" style="font-size:16px">{{ $preview['scope_label'] ?? 'Semua Cabang' }}</strong>
      <span class="backup-kpi-sub">{{ $staging->original_filename }}</span>
    </article>
  </div>

  @if(!empty($preview['branch_warning']))
    <div class="backup-alert">{{ $preview['branch_warning'] }}</div>
  @endif

  @if(!$isImportable)
    <div class="backup-alert is-danger">
      Arsip staging ini tidak lagi dapat diimpor (status: {{ $staging->status }} atau sudah kedaluwarsa). Silakan unggah ulang arsip ZIP.
    </div>
  @endif

  <div class="backup-card">
    <div class="backup-card-head">
      <div>
        <h2>Informasi Manifest &amp; Integritas</h2>
        <p>Seluruh checksum file JSON dan media di dalam arsip telah diverifikasi.</p>
      </div>
      <span class="backup-status is-completed">Tervalidasi</span>
    </div>
    <div class="backup-breakdown-list">
      <div class="backup-breakdown-card">
        <dl>
          <dt>Staging ID</dt><dd class="backup-mono">{{ $staging->staging_uid }}</dd>
          <dt>Aplikasi Sumber</dt><dd>{{ $manifest['app_source'] ?? 'planet-shoes' }}</dd>
          <dt>Waktu Backup</dt><dd>{{ $preview['created_at'] ?? '—' }}</dd>
          <dt>Ukuran Arsip</dt><dd>{{ \App\Models\Backup::formatBytes((int) $staging->archive_size) }}</dd>
        </dl>
      </div>
      <div class="backup-breakdown-card">
        <dl>
          <dt>SHA-256 Arsip</dt><dd class="backup-mono">{{ substr((string) $staging->checksum_sha256, 0, 24) }}…</dd>
          <dt>Pembuat Backup</dt><dd>{{ $metadata['actor_name'] ?? '—' }}</dd>
          <dt>Schema Version</dt><dd class="backup-mono">{{ $manifest['schema_version'] ?? '—' }}</dd>
          <dt>Batas Staging</dt><dd>{{ $staging->expires_at?->format('d M Y, H:i') ?? '—' }}</dd>
        </dl>
      </div>
    </div>
  </div>

  @if($isImportable)
    <form method="post" action="{{ route('admin.backups.imports.run', $staging) }}" id="import-run-form">
      @csrf
      <div class="backup-card">
        <div class="backup-card-head">
          <div>
            <h2>Pilih Modul yang Akan Diimpor</h2>
            <p>Hanya modul yang tersedia dalam arsip dan diizinkan oleh hak akses Anda yang dapat dipilih.</p>
          </div>
        </div>

        <div class="backup-module-grid">
          @foreach(($preview['modules'] ?? []) as $modKey => $mod)
            <label class="backup-module-item {{ ($mod['can_import'] ?? false) ? 'is-selected' : '' }}">
              <input
                type="checkbox"
                name="modules[]"
                value="{{ $modKey }}"
                @checked($mod['can_import'] ?? false)
                @disabled(!($mod['can_import'] ?? false))
              >
              <div class="backup-module-body">
                <strong>{{ $mod['label'] }}</strong>
                <span>
                  {{ number_format((int) $mod['total'], 0, ',', '.') }} record akan diproses ·
                  <strong style="color:#065f46">{{ (int) $mod['new_count'] }} baru</strong> ·
                  <strong style="color:{{ $mod['conflict_count'] > 0 ? '#92400e' : '#666' }}">{{ (int) $mod['conflict_count'] }} konflik</strong>
                  @if(($mod['media_count'] ?? 0) > 0)
                    · {{ (int) $mod['media_count'] }} file media
                  @endif
                </span>
                @if(!empty($mod['conflict_note']))
                  <span style="color:#92400e">{{ $mod['conflict_note'] }}</span>
                @endif
                @if(!empty($mod['conflict_samples']))
                  <span class="backup-mono" style="font-size:10.5px;color:#666">Contoh konflik: {{ implode(', ', $mod['conflict_samples']) }}</span>
                @endif
                @if(!empty($mod['required_dependencies']))
                  <div class="backup-module-meta">
                    <span class="backup-tag is-dep">Dependensi wajib: {{ implode(', ', $mod['required_dependencies']) }}</span>
                  </div>
                @endif
              </div>
              <div class="backup-module-count">
                <strong>{{ number_format((int) $mod['total'], 0, ',', '.') }}</strong>
                <small>{{ $mod['unit'] }}</small>
              </div>
            </label>
          @endforeach
        </div>

        <div style="margin-top:6px">
          <h3 style="font-size:14px;font-weight:700;margin-bottom:8px">Kebijakan Konflik Data</h3>
          <div class="backup-policy-grid">
            <label class="backup-policy-card">
              <div style="display:flex;gap:8px;align-items:center">
                <input type="radio" name="conflict_policy" value="skip" checked>
                <strong>Skip Existing</strong>
              </div>
              <small>Data yang sudah ada tidak ditimpa. Direkomendasikan untuk restore aman &amp; idempoten.</small>
            </label>
            <label class="backup-policy-card">
              <div style="display:flex;gap:8px;align-items:center">
                <input type="radio" name="conflict_policy" value="update">
                <strong>Update Existing</strong>
              </div>
              <small>Perbarui data yang memiliki identifier sama. Nominal pembayaran &amp; stok tidak digandakan.</small>
            </label>
            <label class="backup-policy-card">
              <div style="display:flex;gap:8px;align-items:center">
                <input type="radio" name="conflict_policy" value="create_new">
                <strong>Create as New</strong>
              </div>
              <small>Buat entitas baru dengan slug/SKU unik jika aman. Order &amp; email duplikat tetap dilindungi.</small>
            </label>
          </div>
        </div>

        <div class="backup-filters-grid">
          <label class="backup-field">
            Penanganan Dependensi
            <select name="dependency_mode">
              <option value="existing" selected>Gunakan referensi data yang sudah ada di database</option>
              <option value="include">Sertakan dependensi wajib yang ada di arsip</option>
              <option value="strict">Hentikan impor jika dependensi wajib tidak dipilih</option>
            </select>
          </label>
        </div>

        <label class="check" style="padding:12px 14px;border-radius:10px;border:1px solid #e5e5df;background:#fafaf6">
          <input type="checkbox" name="confirm_import" value="1" required>
          <span>Saya sudah meninjau preview konflik dan menyetujui proses impor transaksional ke sistem ini.</span>
        </label>

        <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap">
          <button type="submit" formaction="{{ route('admin.backups.imports.cancel', $staging) }}" formnovalidate class="backup-btn-danger">Batalkan Impor</button>
          <button type="submit" class="button primary" id="btn-run-import">Jalankan Impor Sekarang</button>
        </div>
      </div>
    </form>
  @endif
</div>
@endsection
