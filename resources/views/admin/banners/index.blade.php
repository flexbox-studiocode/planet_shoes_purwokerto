@extends('admin.layout')
@section('title', 'Banner')
@section('content')
<div class="admin-title-row"><h1>Banner</h1><a class="button" href="{{ route('admin.banners.create') }}">Tambah banner</a></div>
@if($banners->isEmpty())<p class="empty">Belum ada banner.</p>@else
<section class="admin-list" data-bulk-scope data-bulk-endpoint="{{ route('admin.banners.bulk-archive') }}" data-bulk-resource="banner">
@include('admin.partials.bulk-bar', ['endpoint' => route('admin.banners.bulk-archive'), 'resource' => 'banner'])
<div class="admin-table-scroll"><table class="admin-table"><thead><tr>
  <th class="admin-check"><input type="checkbox" data-bulk-all aria-label="Pilih semua banner di halaman ini"></th>
  <th>Gambar</th><th>Judul</th><th>Periode</th><th>Aktif</th><th>Urutan</th><th>Aksi</th></tr></thead><tbody>
@foreach($banners as $banner)<tr>
  <td class="admin-check"><input type="checkbox" data-bulk-item value="{{ $banner->id }}" aria-label="Pilih {{ $banner->title }}"></td>
  <td><img src="{{ asset('storage/'.$banner->image_path) }}" alt="" width="120" loading="lazy" decoding="async"></td>
  <td>{{ $banner->title }}<br><small>{{ $banner->link_url }}</small></td>
  <td>{{ $banner->starts_at?->format('d/m/Y') ?? '—' }} s.d. {{ $banner->ends_at?->format('d/m/Y') ?? '—' }}</td>
  <td>{{ $banner->is_active ? 'Ya' : 'Tidak' }}</td><td>{{ $banner->sort_order }}</td>
  <td class="admin-actions"><a href="{{ route('admin.banners.edit', $banner) }}">Ubah</a>
    @if($banner->is_active)
      <form method="post" action="{{ route('admin.banners.destroy', $banner) }}" class="inline-delete" data-confirm="Arsipkan banner ini?" data-confirm-message="Banner tidak akan tampil lagi di halaman Home. File gambarnya tetap tersimpan." data-confirm-label="Ya, Arsipkan">@csrf @method('delete')<button class="text-button" type="submit">Hapus</button></form>
    @else
      <form method="post" action="{{ route('admin.banners.restore', $banner) }}" class="inline-delete" data-confirm="Pulihkan banner ini?" data-confirm-message="Banner akan kembali aktif dan tampil di website." data-confirm-label="Ya, Pulihkan">@csrf<button class="text-button" type="submit">Pulihkan</button></form>
      <form method="post" action="{{ route('admin.banners.force-destroy', $banner) }}" class="inline-delete" data-confirm="Hapus permanen banner ini?" data-confirm-message="Data dan file gambarnya akan dihapus dan tidak bisa dikembalikan." data-confirm-label="Ya, Hapus Permanen">@csrf<button class="text-button text-danger" type="submit">Hapus permanen</button></form>
    @endif
  </td>
</tr>@endforeach
</tbody></table></div>
@include('admin.partials.pagination', ['records' => $banners])
</section>
@endif
@endsection
