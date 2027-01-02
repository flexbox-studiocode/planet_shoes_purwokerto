@extends('admin.layout')
@section('title', 'Super Admin Control Center')
@section('content')
<header class="seller-page-head">
  <div>
    <h1>Super Admin Control Center</h1>
    <p class="admin-description">Ringkasan lintas cabang dan pintasan ke modul CMS yang memakai izin serta aturan bisnis masing-masing.</p>
  </div>
</header>

<section class="admin-list" aria-label="Filter cabang">
  <form method="get" class="seller-product-filters">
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
      <p class="admin-description">Setiap tautan membuka workflow CMS dengan otorisasi server-side dan business rules modul.</p>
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
@endsection
