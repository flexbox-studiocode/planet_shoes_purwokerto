@extends('admin.layout')
@section('title', $title)
@section('content')
@php
  $canEdit = str_contains($routeName,'categories') || str_contains($routeName,'brands') ? auth()->user()->canManage('manage-catalog') : true;
  $isCategory = $routeName === 'admin.categories';
  $isPromotion = $routeName === 'admin.promotions';
  $isBranch = str_contains($routeName, 'branches');
  $bulkEndpoint = match(true) {
    $isCategory => route('admin.categories.bulk-archive'),
    str_contains($routeName,'brands') => route('admin.brands.bulk-archive'),
    $isPromotion => route('admin.promotions.bulk-archive'),
    default => null,
  };
  $bulkResource = match(true) {
    $isCategory => 'kategori',
    str_contains($routeName,'brands') => 'brand',
    $isPromotion => 'voucher',
    default => 'cabang',
  };
  $description = match($routeName) {
    'admin.categories'=>'Struktur utama untuk memudahkan pelanggan menemukan produk.',
    'admin.brands'=>'Atur nama, logo, dan ketersediaan brand di toko.',
    'admin.promotions'=>'Atur periode dan syarat penggunaan diskon.',
    default=>'Kelola profil cabang toko.'
  };
@endphp
<div class="admin-title-row"><div><h1>{{ $isPromotion ? 'Promo & voucher' : $title }}</h1><p class="admin-description">{{ $description }}</p></div>@if($canEdit && !$isBranch)<a class="button primary" href="{{ route($routeName.'.create') }}">Tambah {{ strtolower($title) }}</a>@endif</div>
<section class="admin-list admin-resource-list" @if($canEdit && $bulkEndpoint) data-bulk-scope data-bulk-endpoint="{{ $bulkEndpoint }}" data-bulk-resource="{{ $bulkResource }}" @endif>
<form method="get" class="admin-filters">
  <input aria-label="Cari {{ strtolower($title) }}" name="q" type="search" value="{{ request('q') }}" placeholder="Cari {{ strtolower($title) }}...">
  <select aria-label="Status" name="active"><option value="">Semua status</option><option value="1" @selected(request('active')==='1')>Aktif</option><option value="0" @selected(request('active')==='0')>Nonaktif</option></select>
  @if(str_contains($routeName,'brands'))
    <select aria-label="Kelengkapan logo" name="logo"><option value="">Semua logo</option><option value="1" @selected(request('logo')==='1')>Sudah ada logo</option><option value="0" @selected(request('logo')==='0')>Belum ada logo</option></select>
  @endif
  <button class="button">Cari</button>
  @if(request()->hasAny(['q','active','logo']))<a class="admin-filter-reset" href="{{ route($routeName.'.index') }}">Reset</a>@endif
</form>
<p class="admin-result-count">{{ $records->total() }} {{ strtolower($title) }} @if(request()->hasAny(['q','active','logo'])) ditemukan @endif</p>
@if($canEdit && $bulkEndpoint)@include('admin.partials.bulk-bar', ['endpoint' => $bulkEndpoint, 'resource' => $bulkResource])@endif
<div class="admin-table-scroll" role="region" tabindex="0" aria-label="Daftar {{ strtolower($title) }}"><table class="admin-table"><thead><tr>
  @if($canEdit && $bulkEndpoint)<th class="admin-check"><input type="checkbox" data-bulk-all aria-label="Pilih semua {{ $bulkResource }} di halaman ini"></th>@endif
  @foreach($columns as $label)<th>{{ $label }}</th>@endforeach @if($canEdit)<th>Aksi</th>@endif</tr></thead><tbody>
@forelse($records as $record)
<tr>
  @if($canEdit && $bulkEndpoint)<td class="admin-check"><input type="checkbox" data-bulk-item value="{{ $record->id }}" aria-label="Pilih {{ $record->name ?? $record->code ?? $record->id }}"></td>@endif
  @foreach($columns as $key=>$label)
    <td data-label="{{ $label }}" data-field="{{ $key }}">
    @if($routeName==='admin.brands' && $key==='name')
      @php
        $cmsLogo = $record->logoUrl();
        $effectiveLogo = $record->displayLogoUrl();
        $isCroppedBundled = ! $cmsLogo && $record->isBundledLogoCropped();
        $isInvertedBundled = ! $cmsLogo && $record->isBundledLogoInverted();
      @endphp
      <span class="admin-brand-cell">
        <span class="admin-brand-logo @if($isCroppedBundled) is-cropped @endif" aria-hidden="true">
          @if($effectiveLogo)
            <img src="{{ $effectiveLogo }}" alt="" width="36" height="36" loading="lazy" decoding="async" class="@if($isCroppedBundled) is-cropped @endif @if($isInvertedBundled) is-inverted @endif">
          @else
            <span class="admin-brand-logo-fallback">{{ $record->initials() }}</span>
          @endif
        </span>
        <span class="admin-brand-meta">
          <span class="admin-brand-name">{{ $record->name }}</span>
          @if($cmsLogo)
            <span class="admin-brand-logo-tag is-cms">Logo CMS</span>
          @elseif($effectiveLogo)
            <span class="admin-brand-logo-tag is-bundled">Logo bawaan</span>
          @else
            <span class="admin-brand-logo-tag is-empty">Inisial ({{ $record->initials() }})</span>
          @endif
        </span>
      </span>
    @elseif($key === 'name')<strong class="admin-record-name">{{ $record->name }}</strong>
    @elseif($isCategory && $key === 'parent_name'){{ $record->parent_name ?: 'Kategori utama' }}
    @elseif(is_bool($record->{$key}))<span class="admin-badge {{ $record->{$key} ? 'green' : '' }}">{{ $record->{$key} ? 'Aktif' : 'Nonaktif' }}</span>
    @elseif($routeName==='admin.promotions' && $key==='value'){{ $record->type==='percent' ? rtrim(rtrim(number_format((float)$record->value,2,',','.'),'0'),',').'%' : 'Rp '.number_format((float)$record->value,0,',','.') }}
    @elseif($routeName==='admin.promotions' && $key==='used_count'){{ $record->used_count }} / {{ $record->usage_limit ?? '∞' }}@if($record->isExhausted()) <span class="admin-badge">Habis</span>@endif
    @elseif($record->{$key} instanceof \DateTimeInterface){{ $record->{$key}->format('d M Y') }}
    @else{{ $record->{$key} ?? '—' }}@endif
    </td>
  @endforeach
  @if($canEdit)<td class="admin-actions">
    @php
      $isArchived = is_bool($record->is_active ?? null) && ! $record->is_active;
    @endphp
    <a class="admin-edit-action" href="{{ route($routeName.'.edit',$record) }}">Ubah</a>
    @if(! $isArchived && ! $isBranch && ! $isPromotion)<a href="{{ route($routeName.'.preview', $record) }}" target="_blank" rel="noopener">Lihat di toko ↗</a>@endif
    @if($isArchived && ! $isBranch && ! $isPromotion)
      <form method="post" action="{{ route($routeName.'.restore', $record) }}" class="inline-delete" data-confirm="Pulihkan {{ strtolower($title) }} ini?" data-confirm-message="Data akan kembali aktif dan tampil di website." data-confirm-label="Ya, Pulihkan">@csrf<button type="submit">Pulihkan</button></form>
    @endif
    @if($isArchived && ! $isBranch && ! $isPromotion)
      <form method="post" action="{{ route($routeName.'.force-destroy', $record) }}" class="inline-delete" data-confirm="Hapus permanen {{ strtolower($title) }} ini?" data-confirm-message="Data akan dihapus dari database dan tidak bisa dikembalikan." data-confirm-label="Ya, Hapus Permanen">@csrf<button type="submit" class="text-danger">Hapus permanen</button></form>
    @else
<form method="post" action="{{ route($routeName.'.destroy',$record) }}" class="inline-delete" data-confirm="Arsipkan {{ strtolower($title) }} ini?" data-confirm-message="{{ $isCategory ? 'Kategori tidak akan tampil lagi, tetapi produk dan histori transaksinya tetap aman.' : ($isPromotion ? 'Voucher tidak bisa dipakai saat checkout, tetapi histori pemakaian dan order lama tetap tersimpan.' : ($isBranch ? 'Cabang tidak akan tampil lagi di website.' : 'Data tidak akan tampil lagi, tetapi histori transaksi tetap disimpan.')) }}" data-confirm-label="Ya, Arsipkan">@csrf @method('delete')<button type="submit">Arsipkan</button></form>
    @endif
  </td>@endif
</tr>
@empty<tr><td colspan="{{ count($columns) + ($canEdit ? ($bulkEndpoint ? 2 : 1) : 0) }}" class="empty">Belum ada data {{ strtolower($title) }}.</td></tr>@endforelse
</tbody></table></div>
@include('admin.partials.pagination')
</section>
@endsection
