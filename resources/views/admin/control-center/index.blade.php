@extends('admin.layout')
@section('title', 'Super Admin Control Center')
@section('content')
@php
  $actionLabels = [
    'activate' => 'Aktifkan',
    'archive' => 'Arsipkan',
    'publish' => 'Terbitkan',
    'suspend' => 'Nonaktifkan',
    'trash' => 'Pindahkan ke Sampah',
    'restore' => 'Pulihkan dari Sampah',
    'force_delete' => 'Hapus Permanen (Aman)',
    'delete' => 'Hapus Permanen (Aman)',
    'delete_archive' => 'Hapus File Arsip ZIP',
  ];
  $destructiveActions = ['trash', 'force_delete', 'delete', 'delete_archive'];
  $statusOptions = match ($tab) {
    'products' => ['active' => 'Aktif', 'draft' => 'Draft', 'inactive' => 'Arsip', 'trashed' => 'Di Sampah'],
    'events' => ['published' => 'Terbit', 'draft' => 'Draft', 'archived' => 'Arsip'],
    'backups' => ['completed' => 'Selesai', 'failed' => 'Gagal', 'processing' => 'Diproses', 'pending' => 'Antrean'],
    default => ['active' => 'Aktif', 'inactive' => 'Nonaktif'],
  };
  $createRoute = match ($tab) {
    'products' => route('admin.products.create'),
    'categories' => route('admin.categories.create'),
    'brands' => route('admin.brands.create'),
    'promotions' => route('admin.promotions.create'),
    'events' => route('admin.events.create'),
    'banners' => route('admin.banners.create'),
    'backups' => route('admin.backups.index', ['tab' => 'export']),
    default => null,
  };
@endphp

<header class="seller-page-head">
  <div>
    <h1>Super Admin Control Center</h1>
    <p class="admin-description">Pengelolaan lintas cabang, aksi massal teraudit, dan perlindungan penuh untuk histori pesanan serta pembayaran.</p>
  </div>
  @if($createRoute)
    <a class="button primary" href="{{ $createRoute }}">+ Tambah {{ $moduleLabels[$tab] ?? 'Data' }}</a>
  @endif
</header>

<section class="admin-list" aria-label="Filter cabang">
  <form method="get" class="seller-product-filters">
    <input type="hidden" name="tab" value="{{ $tab }}">
    <label><span>Ruang lingkup cabang</span>
      <select name="cabang" onchange="this.form.submit()">
        <option value="all" @selected($activeBranchId === null)>Semua Cabang</option>
        @foreach($branches as $branch)
          <option value="{{ $branch->slug }}" @selected((int) $activeBranchId === (int) $branch->id)>{{ $branch->name }}</option>
        @endforeach
      </select>
    </label>
  </form>
</section>

<nav class="admin-tabs admin-settings-tabs" aria-label="Tab Control Center">
  <a href="{{ route('admin.control-center', ['tab' => 'overview']) }}" @if($tab === 'overview') aria-current="page" @endif>Ringkasan</a>
  @foreach($moduleLabels as $key => $label)
    <a href="{{ route('admin.control-center', ['tab' => $key]) }}" @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
  @endforeach
</nav>

@if($tab === 'overview')
  <section class="admin-cards" aria-label="Statistik lintas cabang">
    @foreach([
      'Produk' => $stats['products'],
      'Pesanan' => $stats['orders'],
      'Pembayaran' => $stats['payments'],
      'Varian stok' => $stats['inventory'],
      'Pelanggan' => $stats['customers'],
      'Riwayat backup' => $stats['backups'],
    ] as $label => $value)
      <article>
        <h2>{{ $label }}</h2>
        <p>{{ number_format($value, 0, ',', '.') }}</p>
      </article>
    @endforeach
  </section>

  <section class="admin-list">
    <div class="admin-panel-head">
      <div>
        <h2>Kelola modul</h2>
        <p class="admin-description">Setiap tautan membuka workflow CMS dengan otorisasi server-side dan business rules modul. Pesanan, pembayaran, pengiriman, mutasi stok, dan log audit dilindungi dari penghapusan.</p>
      </div>
    </div>
    @foreach($sections as $section)
      <div class="admin-control-group">
        <h3>{{ $section['label'] }}</h3>
        <div class="admin-control-links">
          @foreach($section['items'] as $item)
            <a class="button" href="{{ route($item['route']) }}">{{ $item['label'] }} <span aria-hidden="true">→</span></a>
          @endforeach
        </div>
      </div>
    @endforeach

    <div class="admin-control-group">
      <h3>Audit dan pengaturan global</h3>
      <div class="admin-control-links">
        <a class="button" href="{{ route('admin.settings.activity', ['tab' => 'admin']) }}">Log Admin</a>
        @if(auth()->user()->canManage('view-logs'))
          <a class="button" href="{{ route('admin.settings.activity', ['tab' => 'system']) }}">Log Sistem</a>
        @endif
        <a class="button" href="{{ route('admin.settings.roles') }}">Pengelolaan Admin</a>
        <a class="button" href="{{ route('admin.branches.index') }}">Pengelolaan Cabang</a>
      </div>
    </div>
  </section>

  <section class="admin-list">
    <h2>Ekspor backup terakhir</h2>
    @if($latestBackup)
      <p>{{ $latestBackup->backup_uid }} · {{ $latestBackup->statusLabel() }} · {{ $latestBackup->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }}</p>
    @else
      <p>Belum ada ekspor backup.</p>
    @endif
    <a class="button primary" href="{{ route('admin.backups.index', ['tab' => 'dashboard']) }}">Buka Backup &amp; Restore</a>
  </section>
@else
  <section class="admin-list">
    <form method="get" action="{{ route('admin.control-center') }}" class="admin-filters">
      <input type="hidden" name="tab" value="{{ $tab }}">
      <label>
        <span>Cari {{ strtolower($moduleLabels[$tab] ?? 'data') }}</span>
        <input type="search" name="q" value="{{ $search }}" placeholder="Kata kunci...">
      </label>
      <label>
        <span>Status</span>
        <select name="status">
          <option value="">Semua Status</option>
          @foreach($statusOptions as $val => $lbl)
            <option value="{{ $val }}" @selected($status === $val)>{{ $lbl }}</option>
          @endforeach
        </select>
      </label>
      <button type="submit" class="button">Terapkan</button>
      @if($search !== '' || $status !== '')
        <a class="button" href="{{ route('admin.control-center', ['tab' => $tab]) }}">Reset</a>
      @endif
    </form>

    <form method="post" action="{{ route('admin.control-center.bulk-action') }}" id="cc-bulk-form">
      @csrf
      <input type="hidden" name="module" value="{{ $tab }}">
      <input type="hidden" name="return_q" value="{{ $search }}">
      <input type="hidden" name="return_status" value="{{ $status }}">
      <input type="hidden" name="confirmed" id="cc-confirmed" value="0">

      <div class="admin-bulk-bar">
        <span id="cc-selected-count">0 item dipilih</span>
        <div class="admin-bulk-action" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
          <select name="action" id="cc-action-select" required aria-label="Pilih aksi massal">
            <option value="">Pilih aksi massal…</option>
            @foreach($allowedActions as $act)
              <option value="{{ $act }}" data-destructive="{{ in_array($act, $destructiveActions, true) ? '1' : '0' }}">
                {{ $actionLabels[$act] ?? $act }}
              </option>
            @endforeach
          </select>
          <button type="submit" class="button primary" id="cc-run-bulk" disabled>Jalankan Aksi</button>
        </div>
      </div>

      @if($tab === 'customers')
        <p class="admin-note" style="margin:12px 20px">Histori transaksi pelanggan dilindungi. Control Center hanya mendukung aktif/nonaktifkan akun, tanpa penghapusan permanen.</p>
      @elseif($tab === 'backups')
        <p class="admin-note" style="margin:12px 20px">Aksi hapus hanya menghapus file ZIP fisik di private storage dan mempertahankan catatan audit backup permanen.</p>
      @endif

      <div class="admin-table-scroll">
        <table class="admin-table">
          <thead>
            <tr>
              <th class="admin-check"><input type="checkbox" id="cc-select-all" aria-label="Pilih semua baris"></th>
              <th>Item</th>
              <th>Cabang / Cakupan</th>
              <th>Status</th>
              <th>Info Relasi</th>
              <th class="admin-col-nowrap">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @forelse($items as $row)
              @php
                $rowTitle = match ($tab) {
                  'products', 'categories', 'brands', 'customers' => $row->name,
                  'promotions' => $row->code.' — '.$row->name,
                  'events' => $row->title_id,
                  'banners' => $row->title,
                  'backups' => $row->backup_uid,
                  default => '#'.$row->id,
                };
                $rowSub = match ($tab) {
                  'products' => $row->slug,
                  'categories', 'brands' => $row->slug,
                  'promotions' => $row->type.' · '.number_format((float) $row->value, 0, ',', '.'),
                  'events' => $row->slug,
                  'banners' => $row->link_url ?? '—',
                  'customers' => $row->email,
                  'backups' => $row->actor_name.' · '.$row->formattedSize(),
                  default => '',
                };
                $scopeLabel = match ($tab) {
                  'categories', 'brands', 'customers' => 'Global',
                  'promotions' => $row->applies_to_all_branches ? 'Semua Cabang' : ($row->branch?->name ?? 'Global'),
                  'backups' => $row->scope_label,
                  default => $row->branch?->name ?? 'Global',
                };
                $badgeClass = 'grey';
                $statusLabel = '—';
                if ($tab === 'products') {
                  if ($row->trashed()) { $badgeClass = 'red'; $statusLabel = 'Di Sampah'; }
                  else {
                    $sv = $row->status instanceof \BackedEnum ? $row->status->value : (string) $row->status;
                    $badgeClass = $sv === 'active' ? 'green' : ($sv === 'draft' ? 'yellow' : 'grey');
                    $statusLabel = $sv === 'active' ? 'Aktif' : ($sv === 'draft' ? 'Draft' : 'Arsip');
                  }
                } elseif ($tab === 'events') {
                  $badgeClass = $row->status === 'published' ? 'green' : ($row->status === 'archived' ? 'red' : 'yellow');
                  $statusLabel = $row->statusLabel();
                } elseif ($tab === 'backups') {
                  $badgeClass = $row->status === 'completed' ? 'green' : ($row->status === 'failed' ? 'red' : 'yellow');
                  $statusLabel = $row->statusLabel();
                } else {
                  $badgeClass = $row->is_active ? 'green' : 'red';
                  $statusLabel = $row->is_active ? 'Aktif' : 'Nonaktif';
                }
                $relInfo = match ($tab) {
                  'products' => $row->variants_count.' varian · '.($row->category?->name ?? 'Tanpa kategori'),
                  'categories' => $row->products_count.' produk · '.$row->children_count.' sub',
                  'brands' => $row->products_count.' produk',
                  'promotions' => $row->usages_count.' pemakaian',
                  'events' => $row->location ?? '—',
                  'banners' => 'Urutan '.$row->sort_order,
                  'customers' => $row->orders_count.' pesanan',
                  'backups' => $row->hasDownloadableArchive() ? 'Arsip tersedia' : 'File tidak tersedia',
                  default => '—',
                };
                $editUrl = match ($tab) {
                  'products' => $row->trashed() ? null : route('admin.products.edit', $row),
                  'categories' => route('admin.categories.edit', $row),
                  'brands' => route('admin.brands.edit', $row),
                  'promotions' => route('admin.promotions.edit', $row),
                  'events' => route('admin.events.edit', $row),
                  'banners' => route('admin.banners.edit', $row),
                  'customers' => route('admin.customers.show', $row),
                  'backups' => route('admin.backups.show', $row),
                  default => null,
                };
              @endphp
              <tr>
                <td class="admin-check">
                  <input type="checkbox" name="ids[]" value="{{ $row->id }}" class="cc-row-check" aria-label="Pilih {{ $rowTitle }}">
                </td>
                <td>
                  <strong>{{ $rowTitle }}</strong>
                  <small>{{ $rowSub }}</small>
                </td>
                <td>{{ $scopeLabel }}</td>
                <td><span class="admin-badge {{ $badgeClass }}">{{ $statusLabel }}</span></td>
                <td>{{ $relInfo }}</td>
                <td class="admin-actions">
                  @if($editUrl)
                    <a href="{{ $editUrl }}">{{ in_array($tab, ['customers', 'backups'], true) ? 'Detail' : 'Edit' }}</a>
                  @else
                    <span class="muted">—</span>
                  @endif
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="6" class="empty">Tidak ada data {{ strtolower($moduleLabels[$tab] ?? 'item') }} yang cocok dengan filter.</td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </form>

    @if($items)
      @include('admin.partials.pagination', ['records' => $items])
    @endif
  </section>

  <dialog id="cc-confirm-dialog" class="admin-modal" aria-labelledby="cc-confirm-title">
    <div class="admin-modal-content">
      <div class="admin-modal-header">
        <h2 class="admin-modal-title" id="cc-confirm-title">Konfirmasi Aksi Destruktif</h2>
      </div>
      <p class="admin-modal-body" id="cc-confirm-body"></p>
      <div class="admin-modal-footer">
        <button type="button" class="button admin-modal-cancel" id="cc-confirm-cancel">Batal</button>
        <button type="button" class="button admin-modal-confirm" id="cc-confirm-submit">Ya, Lanjutkan</button>
      </div>
    </div>
  </dialog>

  <script>
  (() => {
    const form = document.getElementById('cc-bulk-form');
    if (!form) return;
    const selectAll = document.getElementById('cc-select-all');
    const checks = Array.from(form.querySelectorAll('.cc-row-check'));
    const countEl = document.getElementById('cc-selected-count');
    const actionEl = document.getElementById('cc-action-select');
    const submitBtn = document.getElementById('cc-run-bulk');
    const confirmedInput = document.getElementById('cc-confirmed');
    const dialog = document.getElementById('cc-confirm-dialog');
    const bodyEl = document.getElementById('cc-confirm-body');

    const updateState = () => {
      const selected = checks.filter((c) => c.checked).length;
      countEl.textContent = `${selected} item dipilih`;
      submitBtn.disabled = selected === 0 || !actionEl.value;
      if (selectAll) selectAll.checked = checks.length > 0 && selected === checks.length;
    };

    selectAll?.addEventListener('change', () => {
      checks.forEach((c) => { c.checked = selectAll.checked; });
      updateState();
    });
    checks.forEach((c) => c.addEventListener('change', updateState));
    actionEl?.addEventListener('change', updateState);

    form.addEventListener('submit', (event) => {
      const opt = actionEl?.selectedOptions?.[0];
      const isDestructive = opt?.dataset?.destructive === '1';
      if (isDestructive && confirmedInput.value !== '1' && dialog?.showModal) {
        event.preventDefault();
        const selected = checks.filter((c) => c.checked).length;
        bodyEl.textContent = `Jalankan "${opt.textContent.trim()}" pada ${selected} item terpilih? Item yang memiliki histori transaksi atau dependensi wajib akan dilewati secara otomatis dan dicatat di audit log.`;
        dialog.showModal();
      }
    });

    document.getElementById('cc-confirm-cancel')?.addEventListener('click', () => dialog?.close());
    document.getElementById('cc-confirm-submit')?.addEventListener('click', () => {
      confirmedInput.value = '1';
      dialog?.close();
      form.submit();
    });
  })();
  </script>
@endif
@endsection
