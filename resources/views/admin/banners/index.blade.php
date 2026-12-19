@extends('admin.layout')
@section('title', 'Banner')
@section('content')
<div class="admin-title-row"><h1>Banner</h1><a class="button" href="{{ route('admin.banners.create') }}">Tambah banner</a></div>
@if($banners->isEmpty())<p class="empty">Belum ada banner.</p>@else
<div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Gambar</th><th>Judul</th><th>Periode</th><th>Aktif</th><th>Urutan</th><th>Aksi</th></tr></thead><tbody>
@foreach($banners as $banner)<tr>
  <td><img src="{{ asset('storage/'.$banner->image_path) }}" alt="" width="120"></td>
  <td>{{ $banner->title }}<br><small>{{ $banner->link_url }}</small></td>
  <td>{{ $banner->starts_at?->format('d/m/Y') ?? '—' }} s.d. {{ $banner->ends_at?->format('d/m/Y') ?? '—' }}</td>
  <td>{{ $banner->is_active ? 'Ya' : 'Tidak' }}</td><td>{{ $banner->sort_order }}</td>
  <td class="admin-actions"><a href="{{ route('admin.banners.edit', $banner) }}">Ubah</a>
    <form method="post" action="{{ route('admin.banners.destroy', $banner) }}" onsubmit="return confirm('Hapus banner ini?')">@csrf @method('delete')<button class="text-button" type="submit">Hapus</button></form>
  </td>
</tr>@endforeach
</tbody></table></div>
@include('admin.partials.pagination', ['records' => $banners])
@endif
@endsection