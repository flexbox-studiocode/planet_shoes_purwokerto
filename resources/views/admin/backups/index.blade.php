@extends('admin.layout')
@section('title', 'Backup & Restore')

@section('content')
@php
  $user = auth()->user();
  $canExport = $user?->canManage('export-backups') ?? false;
  $canImport = $user?->canManage('import-backups') ?? false;
  $canDownload = $user?->canManage('download-backups') ?? false;
  $canDelete = $user?->canManage('delete-backups') ?? false;
@endphp

<div class="backup-cms" id="backup-console" data-preview-url="{{ route('admin.backups.preview-export') }}">
  <div class="backup-head">
    <div>
      <h1>Backup &amp; Restore CMS</h1>
      <p>
        Ekspor modul pilihan beserta relasi database, gambar produk, dan lampiran privat ke arsip ZIP terenkapsulasi,
        lalu validasi, preview konflik, dan pulihkan kembali dengan aman.
      </p>
    </div>
    <div class="backup-head-actions">
      @if($canExport)
        <button type="button" class="button primary" data-switch-tab="export">+ Buat Backup Baru</button>
      @endif
      @if($canImport)
        <button type="button" class="button" data-switch-tab="import">Unggah Arsip Restore</button>
      @endif
    </div>
  </div>

  {{-- 4-section navigation tabs --}}
  <nav class="backup-tabs" aria-label="Bagian Backup & Restore">
    <a class="backup-tab {{ $activeTab === 'dashboard' ? 'is-active' : '' }}" href="{{ route('admin.backups.index', ['tab' => 'dashboard']) }}" data-tab-link="dashboard">
      Dashboard Backup
    </a>
    @if($canExport)
      <a class="backup-tab {{ $activeTab === 'export' ? 'is-active' : '' }}" href="{{ route('admin.backups.index', ['tab' => 'export']) }}" data-tab-link="export">
        Ekspor Data
        <span class="backup-tab-count">{{ count($modules) }}</span>
      </a>
    @endif
    @if($canImport)
      <a class="backup-tab {{ $activeTab === 'import' ? 'is-active' : '' }}" href="{{ route('admin.backups.index', ['tab' => 'import']) }}" data-tab-link="import">
        Impor Data
        @if($stagings->isNotEmpty())
          <span class="backup-tab-count">{{ $stagings->count() }}</span>
        @endif
      </a>
    @endif
    <a class="backup-tab {{ $activeTab === 'history' ? 'is-active' : '' }}" href="{{ route('admin.backups.index', ['tab' => 'history']) }}" data-tab-link="history">
      Riwayat Backup
      <span class="backup-tab-count">{{ $stats['total'] }}</span>
    </a>
  </nav>

  {{-- SECTION 1: DASHBOARD BACKUP --}}
  <section data-tab-panel="dashboard" @if($activeTab !== 'dashboard') hidden @endif>
    <div class="backup-kpi-grid">
      <article class="backup-kpi is-accent">
        <span class="backup-kpi-label">Total Backup</span>
        <strong class="backup-kpi-value">{{ number_format($stats['total'], 0, ',', '.') }}</strong>
        <span class="backup-kpi-sub">Total riwayat ekspor &amp; impor</span>
      </article>
      <article class="backup-kpi">
        <span class="backup-kpi-label">Backup Berhasil</span>
        <strong class="backup-kpi-value" style="color:#065f46">{{ number_format($stats['success'], 0, ',', '.') }}</strong>
        <span class="backup-kpi-sub">Status selesai &amp; terverifikasi</span>
      </article>
      <article class="backup-kpi">
        <span class="backup-kpi-label">Backup Gagal</span>
        <strong class="backup-kpi-value" style="color:{{ $stats['failed'] > 0 ? '#991b1b' : '#141414' }}">{{ number_format($stats['failed'], 0, ',', '.') }}</strong>
        <span class="backup-kpi-sub">Perlu ditinjau / dicoba ulang</span>
      </article>
      <article class="backup-kpi">
        <span class="backup-kpi-label">Total Item Diekspor</span>
        <strong class="backup-kpi-value">{{ number_format($stats['total_items'], 0, ',', '.') }}</strong>
        <span class="backup-kpi-sub">Akumulasi record berhasil</span>
      </article>
    </div>

    <div class="backup-kpi-grid" style="margin-top:14px">
      <article class="backup-kpi">
        <span class="backup-kpi-label">Total Ukuran Arsip</span>
        <strong class="backup-kpi-value">{{ $stats['total_size'] }}</strong>
        <span class="backup-kpi-sub">Arsip aktif di private storage</span>
      </article>
      <article class="backup-kpi">
        <span class="backup-kpi-label">Backup Terakhir</span>
        <strong class="backup-kpi-value" style="font-size:17px">
          {{ $stats['last_backup']?->backup_uid ?? 'Belum ada' }}
        </strong>
        <span class="backup-kpi-sub">
          @if($stats['last_backup'])
            {{ $stats['last_backup']->typeLabel() }} · {{ $stats['last_backup']->statusLabel() }}
          @else
            Klik “Buat Backup Baru” untuk memulai
          @endif
        </span>
      </article>
      <article class="backup-kpi">
        <span class="backup-kpi-label">Tanggal Backup Terakhir</span>
        <strong class="backup-kpi-value" style="font-size:17px">
          {{ $stats['last_backup']?->created_at?->format('d M Y, H:i') ?? '—' }}
        </strong>
        <span class="backup-kpi-sub">Zona waktu {{ config('app.timezone') }}</span>
      </article>
      <article class="backup-kpi">
        <span class="backup-kpi-label">Pembuat Backup Terakhir</span>
        <strong class="backup-kpi-value" style="font-size:17px">
          {{ $stats['last_backup']?->actor_name ?? '—' }}
        </strong>
        <span class="backup-kpi-sub">{{ $stats['last_backup']?->scope_label ?? '—' }}</span>
      </article>
    </div>

    <div class="backup-card" style="margin-top:14px">
      <div class="backup-card-head">
        <div>
          <h2>Ringkasan Cakupan Data Tersedia</h2>
          <p>Dihitung langsung dari database sesuai hak akses {{ $user?->identityBadge() }}.</p>
        </div>
        @if($canExport)
          <button type="button" class="button primary" data-switch-tab="export">Buat Backup Baru</button>
        @endif
      </div>
      <div class="backup-summary-grid">
        @foreach($modules as $mod)
          <div class="backup-summary-stat">
            <small>{{ $mod['label'] }}</small>
            <strong>{{ number_format($mod['count'], 0, ',', '.') }} <span style="font-size:11px;font-weight:500;color:#666">{{ $mod['unit'] }}</span></strong>
          </div>
        @endforeach
      </div>
      <div class="backup-alert">
        <strong>Keamanan Aktif:</strong> Password, token autentikasi, API key chatbot, dan kredensial payment gateway
        tidak pernah dimasukkan ke arsip backup. DOIT.id tetap nonaktif saat restore.
        Seluruh bukti pembayaran dan lampiran pengaduan disimpan di ruang privat.
      </div>
    </div>
  </section>

  {{-- SECTION 2: EKSPOR DATA --}}
  @if($canExport)
    <section data-tab-panel="export" @if($activeTab !== 'export') hidden @endif>
      <form id="backup-export-form" method="post" action="{{ route('admin.backups.export') }}">
        @csrf
        <div class="backup-card">
          <div class="backup-card-head">
            <div>
              <h2>Pilih Modul Ekspor</h2>
              <p>Pilih satu atau beberapa modul. Jumlah record dihitung langsung dari database sesuai wewenang cabang Anda.</p>
            </div>
            <div class="backup-toolbar-btns">
              <button type="button" class="button" id="btn-select-all">Pilih Semua</button>
              <button type="button" class="button" id="btn-clear-all">Batalkan Pilihan</button>
            </div>
          </div>

          @foreach($groups as $groupKey => $groupLabel)
            @php $groupItems = $groupedModules->get($groupKey, collect()); @endphp
            @if($groupItems->isNotEmpty())
              <div class="backup-group" data-group="{{ $groupKey }}">
                <div class="backup-group-head">
                  <strong>{{ $groupLabel }}</strong>
                  <div class="backup-toolbar-btns">
                    <button type="button" class="text-button" data-select-group="{{ $groupKey }}" style="font-size:11.5px;font-weight:700">Pilih {{ $groupLabel }}</button>
                    <button type="button" class="text-button" data-clear-group="{{ $groupKey }}" style="font-size:11.5px;color:#666">Kosongkan</button>
                  </div>
                </div>
                <div class="backup-module-grid">
                  @foreach($groupItems as $mod)
                    @php $disabled = !($mod['can_export'] ?? true); @endphp
                    <label class="backup-module-item {{ in_array($mod['key'], old('modules', []), true) ? 'is-selected' : '' }}">
                      <input
                        type="checkbox"
                        name="modules[]"
                        value="{{ $mod['key'] }}"
                        data-module-checkbox
                        data-group="{{ $groupKey }}"
                        @checked(in_array($mod['key'], old('modules', []), true))
                        @disabled($disabled)
                      >
                      <div class="backup-module-body">
                        <strong>{{ $mod['label'] }}</strong>
                        <span>{{ $mod['description'] }}</span>
                        <div class="backup-module-meta">
                          @if($mod['has_public_media'])
                            <span class="backup-tag is-media">Media publik</span>
                          @endif
                          @if($mod['has_private_media'])
                            <span class="backup-tag is-private">File privat</span>
                          @endif
                          @if(!empty($mod['required_dependencies']))
                            <span class="backup-tag is-dep">Butuh: {{ implode(', ', array_map(fn($d) => $allModulesForFilter[$d]['label'] ?? $d, $mod['required_dependencies'])) }}</span>
                          @endif
                        </div>
                      </div>
                      <div class="backup-module-count">
                        <strong>{{ number_format($mod['count'], 0, ',', '.') }}</strong>
                        <small>{{ $mod['unit'] }}</small>
                      </div>
                    </label>
                  @endforeach
                </div>
              </div>
            @endif
          @endforeach
        </div>

        <div class="backup-card" style="margin-top:14px">
          <div class="backup-card-head">
            <div>
              <h2>Filter Ekspor &amp; Kebijakan Dependensi</h2>
              <p>Tentukan apakah seluruh data yang diizinkan diekspor atau disaring berdasarkan kriteria tertentu.</p>
            </div>
          </div>

          <div class="backup-filters-grid">
            <label class="backup-field">
              Cakupan Data
              <select name="filter_mode" id="filter-mode">
                <option value="all" @selected(old('filter_mode', 'all') === 'all')>Seluruh data yang diizinkan</option>
                <option value="filtered" @selected(old('filter_mode') === 'filtered')>Hanya data sesuai filter</option>
              </select>
            </label>

            <label class="backup-field">
              Kebijakan Dependensi FK
              <select name="dependency_mode" id="dependency-mode">
                <option value="include" @selected(old('dependency_mode', 'include') === 'include')>Sertakan dependensi yang diperlukan</option>
                <option value="existing" @selected(old('dependency_mode') === 'existing')>Gunakan referensi data yang sudah ada</option>
                <option value="strict" @selected(old('dependency_mode') === 'strict')>Hentikan jika dependensi wajib tidak tersedia</option>
              </select>
            </label>

            <label class="backup-field">
              Cabang
              @if($user?->isSuperAdmin())
                <select name="branch_id" id="filter-branch">
                  <option value="">Semua Cabang (Purwokerto &amp; Purbalingga)</option>
                  @foreach($branches as $b)
                    <option value="{{ $b->id }}" @selected((string) old('branch_id') === (string) $b->id)>{{ $b->name }} ({{ $b->code() }})</option>
                  @endforeach
                </select>
              @else
                <input type="text" value="{{ $user?->branch?->name ?? 'Cabang Terbatas' }}" readonly>
              @endif
            </label>
          </div>

          <div class="backup-filters-grid" id="export-extra-filters" @if(old('filter_mode', 'all') !== 'filtered') hidden @endif>
            <label class="backup-field">
              Tanggal Mulai
              <input type="date" name="date_from" value="{{ old('date_from') }}">
            </label>
            <label class="backup-field">
              Tanggal Selesai
              <input type="date" name="date_to" value="{{ old('date_to') }}">
            </label>
            <label class="backup-field">
              Status (opsional)
              <input type="text" name="status" value="{{ old('status') }}" placeholder="mis: active, paid, shipped">
            </label>
            <label class="backup-field">
              Kategori Produk
              <select name="category_id">
                <option value="">Semua Kategori</option>
                @foreach($categories as $c)
                  <option value="{{ $c->id }}" @selected((string) old('category_id') === (string) $c->id)>{{ $c->name }}</option>
                @endforeach
              </select>
            </label>
            <label class="backup-field">
              Brand Produk
              <select name="brand_id">
                <option value="">Semua Brand</option>
                @foreach($brands as $br)
                  <option value="{{ $br->id }}" @selected((string) old('brand_id') === (string) $br->id)>{{ $br->name }}</option>
                @endforeach
              </select>
            </label>
          </div>

          <div class="backup-summary-box" id="export-preview-box">
            <div class="backup-card-head" style="padding-bottom:8px">
              <div>
                <h2 style="font-size:14px">Ringkasan Sebelum Ekspor</h2>
                <p id="preview-status-text">Pilih modul lalu klik “Hitung Ringkasan &amp; Ukuran” untuk melihat detail jumlah data.</p>
              </div>
              <button type="button" class="button" id="btn-preview-export">Hitung Ringkasan &amp; Ukuran</button>
            </div>
            <div id="export-preview-content" hidden></div>
          </div>

          <div style="display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap">
            <button type="button" class="button primary" id="btn-open-export-modal">Buat &amp; Unduh Arsip Backup</button>
          </div>
        </div>

        {{-- Export Confirmation Modal --}}
        <div class="backup-modal-backdrop" id="export-confirm-modal" hidden role="dialog" aria-modal="true" aria-labelledby="export-modal-title">
          <div class="backup-modal">
            <h3 id="export-modal-title">Konfirmasi Pembuatan Backup</h3>
            <p id="export-modal-desc" style="font-size:13px;color:#444">
              Sistem akan membuat arsip ZIP berisi seluruh JSON data relasional, metadata manifest ber-checksum SHA-256,
              serta file media terkait di penyimpanan privat.
            </p>
            <div id="export-modal-progress" hidden role="status">
              <p style="font-size:12px;color:#666;margin-top:6px">Mengirim pekerjaan ekspor. Status dan progres backend dapat dipantau pada halaman detail backup.</p>
            </div>
            <div class="backup-modal-actions">
              <button type="button" class="button" id="btn-cancel-export-modal">Batal</button>
              <button type="submit" class="button primary" id="btn-confirm-export">Ya, Buat Arsip Backup</button>
            </div>
          </div>
        </div>
      </form>
    </section>
  @endif

  {{-- SECTION 3: IMPOR DATA --}}
  @if($canImport)
    <section data-tab-panel="import" @if($activeTab !== 'import') hidden @endif>
      <div class="backup-card">
        <div class="backup-card-head">
          <div>
            <h2>Unggah Arsip Backup Planet Shoes (.zip)</h2>
            <p>
              Sistem akan memvalidasi format ZIP, manifest JSON, versi skema, checksum SHA-256 setiap file, serta perlindungan anti ZIP-bomb
              sebelum menampilkan preview konflik. Data tidak akan langsung ditulis saat unggah.
            </p>
          </div>
        </div>

        <form method="post" action="{{ route('admin.backups.imports.upload') }}" enctype="multipart/form-data">
          @csrf
          <div class="backup-upload-zone" id="backup-dropzone">
            <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="#141414" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>
            </svg>
            <strong>Pilih atau seret file arsip ZIP ke sini</strong>
            <p>Format didukung: Arsip resmi backup Planet Shoes (versi format 1.0). Maksimum ukuran file: {{ $maxUploadHuman }}.</p>
            <input type="file" name="archive" id="backup-archive-input" accept=".zip,application/zip" required>
            <p id="backup-selected-file" style="font-weight:700;color:#141414" hidden></p>
            <button type="submit" class="button primary">Validasi &amp; Lihat Preview Impor</button>
          </div>
        </form>

        <div class="backup-alert">
          <strong>Alur Aman 3 Langkah:</strong> (1) Unggah &amp; validasi integritas ZIP → (2) Tinjau modul, dependensi, dan konflik data →
          (3) Pilih kebijakan konflik (<em>Skip Existing</em>, <em>Update Existing</em>, atau <em>Create as New</em>) lalu jalankan impor transaksional.
        </div>
      </div>

      @if($stagings->isNotEmpty())
        <div class="backup-card" style="margin-top:14px">
          <div class="backup-card-head">
            <div>
              <h2>Arsip Menunggu Konfirmasi Impor</h2>
              <p>Arsip yang sudah lolos validasi integritas namun belum dijalankan.</p>
            </div>
          </div>
          <div class="admin-table-scroll">
            <table class="admin-table">
              <thead>
                <tr>
                  <th>ID Staging</th>
                  <th>Nama File</th>
                  <th>Total Record</th>
                  <th>Konflik Terdeteksi</th>
                  <th>Kedaluwarsa</th>
                  <th>Aksi</th>
                </tr>
              </thead>
              <tbody>
                @foreach($stagings as $st)
                  <tr>
                    <td><strong class="backup-mono">{{ $st->staging_uid }}</strong></td>
                    <td>{{ $st->original_filename }}</td>
                    <td>{{ number_format((int) ($st->preview['total_records'] ?? 0), 0, ',', '.') }}</td>
                    <td>{{ number_format((int) ($st->preview['total_conflicts'] ?? 0), 0, ',', '.') }}</td>
                    <td>{{ $st->expires_at?->format('d M Y, H:i') ?? '—' }}</td>
                    <td class="admin-actions">
                      <a class="button primary" href="{{ route('admin.backups.imports.preview', $st) }}">Lanjutkan Preview</a>
                      <form method="post" action="{{ route('admin.backups.imports.cancel', $st) }}">
                        @csrf
                        <button type="submit" class="backup-btn-danger">Batalkan</button>
                      </form>
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        </div>
      @endif
    </section>
  @endif

  {{-- SECTION 4: RIWAYAT BACKUP --}}
  <section data-tab-panel="history" @if($activeTab !== 'history') hidden @endif>
    <div class="backup-card">
      <div class="backup-card-head">
        <div>
          <h2>Riwayat Backup &amp; Restore</h2>
          <p>Audit trail dipertahankan meskipun file arsip fisik sudah dihapus.</p>
        </div>
      </div>

      <form method="get" action="{{ route('admin.backups.index') }}" class="backup-history-filters">
        <input type="hidden" name="tab" value="history">
        <label class="backup-field">
          Dari Tanggal
          <input type="date" name="date_from" value="{{ request('date_from') }}">
        </label>
        <label class="backup-field">
          Sampai Tanggal
          <input type="date" name="date_to" value="{{ request('date_to') }}">
        </label>
        <label class="backup-field">
          Status
          <select name="status">
            <option value="">Semua</option>
            @foreach(\App\Models\Backup::STATUS_LABELS as $k => $lbl)
              <option value="{{ $k }}" @selected(request('status') === $k)>{{ $lbl }}</option>
            @endforeach
          </select>
        </label>
        <label class="backup-field">
          Tipe
          <select name="type">
            <option value="">Semua</option>
            <option value="export" @selected(request('type') === 'export')>Ekspor</option>
            <option value="import" @selected(request('type') === 'import')>Impor</option>
          </select>
        </label>
        <label class="backup-field">
          Pembuat
          <input type="search" name="actor" value="{{ request('actor') }}" placeholder="Nama admin…">
        </label>
        <label class="backup-field">
          Modul
          <select name="module">
            <option value="">Semua modul</option>
            @foreach($allModulesForFilter as $mk => $mv)
              <option value="{{ $mk }}" @selected(request('module') === $mk)>{{ $mv['label'] }}</option>
            @endforeach
          </select>
        </label>
        <div style="display:flex;gap:6px">
          <button type="submit" class="button primary">Filter</button>
          <a href="{{ route('admin.backups.index', ['tab' => 'history']) }}" class="button">Reset</a>
        </div>
      </form>

      <div class="admin-table-scroll">
        @if($canDelete)
          <form method="post" action="{{ route('admin.backups.bulk-destroy') }}" data-confirm="Hapus arsip terpilih?" data-confirm-message="File ZIP terpilih akan dihapus permanen. Riwayat dan audit log tetap dipertahankan." data-confirm-label="Hapus arsip">
            @csrf
            @method('delete')
        @endif
        <table class="admin-table">
          <thead>
            <tr>
              @if($canDelete)<th>Pilih</th>@endif
              <th>Backup ID</th>
              <th>Nama File</th>
              <th>Pembuat</th>
              <th>Cabang</th>
              <th>Tanggal &amp; Waktu</th>
              <th>Modul</th>
              <th>Record</th>
              <th>File</th>
              <th>Ukuran</th>
              <th>Status</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            @forelse($backups as $b)
              <tr>
                @if($canDelete)
                  <td>
                    @if($b->canDeleteArchive())
                      <input type="checkbox" name="ids[]" value="{{ $b->id }}" aria-label="Pilih {{ $b->backup_uid }}">
                    @else
                      —
                    @endif
                  </td>
                @endif
                <td>
                  <strong class="backup-mono">{{ $b->backup_uid }}</strong>
                  <small>{{ $b->typeLabel() }}</small>
                </td>
                <td>
                  <span>{{ $b->filename ?: '—' }}</span>
                  @if($b->deleted_archive_at)
                    <small style="color:#991b1b">Arsip dihapus {{ $b->deleted_archive_at->format('d/m/Y') }}</small>
                  @endif
                </td>
                <td>{{ $b->actor_name }}</td>
                <td>{{ $b->scope_label }}</td>
                <td>{{ $b->created_at?->format('d M Y, H:i') }}</td>
                <td>
                  <span style="font-size:11px">{{ count($b->modules ?? []) }} modul</span>
                </td>
                <td>{{ number_format($b->total_records, 0, ',', '.') }}</td>
                <td>{{ number_format($b->total_files, 0, ',', '.') }}</td>
                <td>{{ $b->formattedSize() }}</td>
                <td>
                  <span class="backup-status is-{{ $b->status }}">{{ $b->statusLabel() }}</span>
                </td>
                <td class="admin-actions">
                  <a class="button" href="{{ route('admin.backups.show', $b) }}">Detail</a>
                  @if($canDownload && $b->hasDownloadableArchive())
                    <a class="button primary" href="{{ route('admin.backups.download', $b) }}">Download</a>
                  @endif
                  @if($canDelete && $b->canDeleteArchive())
                    <button type="button" class="backup-btn-danger" data-delete-backup="{{ route('admin.backups.destroy', $b) }}" data-delete-uid="{{ $b->backup_uid }}">Hapus</button>
                  @endif
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="11" style="text-align:center;padding:30px;color:#666">
                  Belum ada riwayat backup atau restore yang cocok dengan filter.
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
        @if($canDelete)
            <div style="display:flex;justify-content:flex-end;margin-top:10px">
              <button type="submit" class="backup-btn-danger">Hapus arsip terpilih</button>
            </div>
          </form>
        @endif
      </div>

      @include('admin.partials.pagination', ['records' => $backups])
    </div>
  </section>
</div>

{{-- Delete Archive Confirmation Modal --}}
@if($canDelete)
  <div class="backup-modal-backdrop" id="delete-archive-modal" hidden role="dialog" aria-modal="true">
    <div class="backup-modal">
      <h3>Hapus File Arsip Backup?</h3>
      <p style="font-size:13px;color:#444">
        File ZIP untuk <strong id="delete-archive-uid" class="backup-mono"></strong> akan dihapus permanen dari penyimpanan privat.
        <strong>Catatan riwayat audit tetap dipertahankan.</strong>
      </p>
      <form id="delete-archive-form" method="post" action="">
        @csrf
        @method('DELETE')
        <div class="backup-modal-actions">
          <button type="button" class="button" id="btn-cancel-delete">Batal</button>
          <button type="submit" class="backup-btn-danger">Hapus File Arsip</button>
        </div>
      </form>
    </div>
  </div>
@endif

<script>
(() => {
  const root = document.getElementById('backup-console');
  if (!root) return;
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

  // Tab switching
  const switchTab = (name) => {
    root.querySelectorAll('[data-tab-panel]').forEach((el) => {
      el.hidden = el.getAttribute('data-tab-panel') !== name;
    });
    root.querySelectorAll('[data-tab-link]').forEach((el) => {
      el.classList.toggle('is-active', el.getAttribute('data-tab-link') === name);
    });
    const url = new URL(location.href);
    url.searchParams.set('tab', name);
    history.replaceState({}, '', url);
  };
  root.querySelectorAll('[data-tab-link]').forEach((a) => {
    a.addEventListener('click', (e) => {
      const target = a.getAttribute('data-tab-link');
      const panel = root.querySelector(`[data-tab-panel="${target}"]`);
      const needsServerLoad = (target === 'export' && !root.querySelector('[data-module-checkbox]'));
      if (!panel || needsServerLoad) return;
      e.preventDefault();
      switchTab(target);
    });
  });
  root.querySelectorAll('[data-switch-tab]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const target = btn.getAttribute('data-switch-tab');
      const needsServerLoad = (target === 'export' && !root.querySelector('[data-module-checkbox]'));
      if (needsServerLoad) {
        const url = new URL(location.href);
        url.searchParams.set('tab', target);
        location.href = url.toString();
        return;
      }
      switchTab(target);
    });
  });

  // Module selection helpers
  const syncCardState = () => {
    root.querySelectorAll('[data-module-checkbox]').forEach((cb) => {
      cb.closest('.backup-module-item')?.classList.toggle('is-selected', cb.checked);
    });
  };
  root.querySelectorAll('[data-module-checkbox]').forEach((cb) => cb.addEventListener('change', syncCardState));
  document.getElementById('btn-select-all')?.addEventListener('click', () => {
    root.querySelectorAll('[data-module-checkbox]:not(:disabled)').forEach((cb) => { cb.checked = true; });
    syncCardState();
  });
  document.getElementById('btn-clear-all')?.addEventListener('click', () => {
    root.querySelectorAll('[data-module-checkbox]').forEach((cb) => { cb.checked = false; });
    syncCardState();
  });
  root.querySelectorAll('[data-select-group]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const g = btn.getAttribute('data-select-group');
      root.querySelectorAll(`[data-module-checkbox][data-group="${g}"]:not(:disabled)`).forEach((cb) => { cb.checked = true; });
      syncCardState();
    });
  });
  root.querySelectorAll('[data-clear-group]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const g = btn.getAttribute('data-clear-group');
      root.querySelectorAll(`[data-module-checkbox][data-group="${g}"]`).forEach((cb) => { cb.checked = false; });
      syncCardState();
    });
  });
  syncCardState();

  // Toggle filter inputs
  const filterMode = document.getElementById('filter-mode');
  const extraFilters = document.getElementById('export-extra-filters');
  filterMode?.addEventListener('change', () => {
    if (extraFilters) extraFilters.hidden = filterMode.value !== 'filtered';
  });

  // Live AJAX pre-export summary
  const previewBtn = document.getElementById('btn-preview-export');
  const previewStatus = document.getElementById('preview-status-text');
  const previewContent = document.getElementById('export-preview-content');
  const exportForm = document.getElementById('backup-export-form');

  const escapeHtml = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

  previewBtn?.addEventListener('click', async () => {
    const selected = Array.from(root.querySelectorAll('[data-module-checkbox]:checked')).map((el) => el.value);
    if (selected.length === 0) {
      previewStatus.textContent = 'Pilih minimal satu modul terlebih dahulu.';
      previewContent.hidden = true;
      return;
    }

    const fd = new FormData(exportForm);
    previewBtn.disabled = true;
    previewStatus.textContent = 'Menghitung jumlah data & estimasi ukuran arsip dari database…';

    try {
      const res = await fetch(root.dataset.previewUrl, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
        body: fd,
      });
      const data = await res.json();
      if (!res.ok) {
        previewStatus.textContent = data.message || 'Gagal menghitung ringkasan ekspor.';
        previewContent.hidden = true;
        return;
      }

      previewStatus.textContent = `Cakupan: ${data.scope_label} · ${data.resolved_modules.length} modul siap diekspor.`;
      let html = `
        <div class="backup-summary-grid">
          <div class="backup-summary-stat"><small>Total Record</small><strong>${Number(data.total_records).toLocaleString('id-ID')}</strong></div>
          <div class="backup-summary-stat"><small>File Media</small><strong>${Number(data.total_files).toLocaleString('id-ID')}</strong></div>
          <div class="backup-summary-stat"><small>Estimasi Ukuran ZIP</small><strong>${escapeHtml(data.estimated_archive_human)}</strong></div>
          <div class="backup-summary-stat"><small>Status Dependensi</small><strong>${data.can_proceed ? 'Siap Diekspor' : 'Terblokir'}</strong></div>
        </div>
      `;

      if (data.added_dependencies?.length) {
        html += `<div class="backup-alert" style="margin-top:10px">Dependensi otomatis disertakan: <strong>${data.added_dependencies.map(escapeHtml).join(', ')}</strong>.</div>`;
      }
      if (data.missing_dependencies?.length) {
        const missingTxt = data.missing_dependencies.map((d) => `${d.module} → ${d.depends_on}`).join(', ');
        html += `<div class="backup-alert ${data.dependency_mode === 'strict' ? 'is-danger' : ''}" style="margin-top:10px">Dependensi tidak dipilih: <strong>${escapeHtml(missingTxt)}</strong>.</div>`;
      }

      html += '<div class="backup-breakdown-list" style="margin-top:10px">';
      Object.values(data.modules || {}).forEach((mod) => {
        const rows = Object.entries(mod.stats || {}).map(([k, v]) => `<dt>${escapeHtml(k)}</dt><dd>${escapeHtml(v)}</dd>`).join('');
        html += `<div class="backup-breakdown-card"><h4><span>${escapeHtml(mod.label)}</span><span>${Number(mod.primary_count).toLocaleString('id-ID')} ${escapeHtml(mod.unit)}</span></h4><dl>${rows}</dl></div>`;
      });
      html += '</div>';

      previewContent.innerHTML = html;
      previewContent.hidden = false;
    } catch (err) {
      previewStatus.textContent = 'Tidak dapat terhubung ke server untuk menghitung ringkasan.';
    } finally {
      previewBtn.disabled = false;
    }
  });

  // Export confirmation modal
  const exportModal = document.getElementById('export-confirm-modal');
  document.getElementById('btn-open-export-modal')?.addEventListener('click', () => {
    const selected = root.querySelectorAll('[data-module-checkbox]:checked').length;
    if (selected === 0) {
      if (previewStatus) {
        previewStatus.textContent = 'Pilih minimal satu modul terlebih dahulu sebelum membuat backup.';
        previewStatus.style.color = '#991b1b';
      }
      document.getElementById('export-preview-box')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    if (previewStatus) previewStatus.style.color = '';
    document.getElementById('export-modal-desc').textContent = `Anda akan membuat arsip ZIP untuk ${selected} modul terpilih beserta relasi data dan media yang diizinkan.`;
    exportModal.hidden = false;
  });
  document.getElementById('btn-cancel-export-modal')?.addEventListener('click', () => { exportModal.hidden = true; });
  exportForm?.addEventListener('submit', () => {
    document.getElementById('export-modal-progress').hidden = false;
    document.getElementById('btn-confirm-export').disabled = true;
  });

  // Drag & drop upload
  const dropzone = document.getElementById('backup-dropzone');
  const fileInput = document.getElementById('backup-archive-input');
  const selectedFileLabel = document.getElementById('backup-selected-file');
  fileInput?.addEventListener('change', () => {
    const f = fileInput.files?.[0];
    if (f && selectedFileLabel) {
      selectedFileLabel.textContent = `File dipilih: ${f.name} (${(f.size / 1024 / 1024).toFixed(2)} MB)`;
      selectedFileLabel.hidden = false;
    }
  });
  if (dropzone && fileInput) {
    ['dragenter', 'dragover'].forEach((evt) => dropzone.addEventListener(evt, (e) => { e.preventDefault(); dropzone.classList.add('is-drag'); }));
    ['dragleave', 'drop'].forEach((evt) => dropzone.addEventListener(evt, (e) => { e.preventDefault(); dropzone.classList.remove('is-drag'); }));
    dropzone.addEventListener('drop', (e) => {
      if (e.dataTransfer?.files?.length) {
        fileInput.files = e.dataTransfer.files;
        fileInput.dispatchEvent(new Event('change'));
      }
    });
  }

  // Delete archive modal
  const deleteModal = document.getElementById('delete-archive-modal');
  const deleteForm = document.getElementById('delete-archive-form');
  const deleteUid = document.getElementById('delete-archive-uid');
  root.querySelectorAll('[data-delete-backup]').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (!deleteModal || !deleteForm) return;
      deleteForm.action = btn.getAttribute('data-delete-backup');
      deleteUid.textContent = btn.getAttribute('data-delete-uid');
      deleteModal.hidden = false;
    });
  });
  document.getElementById('btn-cancel-delete')?.addEventListener('click', () => { if (deleteModal) deleteModal.hidden = true; });
})();
</script>
@endsection
