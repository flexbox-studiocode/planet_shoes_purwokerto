@extends('admin.layout')
@section('title', $title)
@section('content')
<div class="admin-title-row"><h1>{{ $title }}</h1><a class="button" href="{{ route($routeName.'.create') }}">Tambah {{ $title }}</a></div>
@if($records->isEmpty())
  <p class="empty">Belum ada data {{ strtolower($title) }}.</p>
@else
<table class="admin-table">
  <thead><tr>@foreach($columns as $label)<th>{{ $label }}</th>@endforeach<th>Aksi</th></tr></thead>
  <tbody>
  @foreach($records as $record)
    <tr>
      @foreach($columns as $key => $label)<td>{{ is_bool($record->{$key}) ? ($record->{$key} ? 'Ya' : 'Tidak') : $record->{$key} }}</td>@endforeach
      <td class="admin-actions">
        <a href="{{ route($routeName.'.edit', $record) }}">Ubah</a>
        <form method="post" action="{{ route($routeName.'.destroy', $record) }}" onsubmit="return confirm('Hapus data ini?')">@csrf @method('delete')<button type="submit" class="text-button">Hapus</button></form>
      </td>
    </tr>
  @endforeach
  </tbody>
</table>
{{ $records->links() }}
@endif
@endsection