@extends('admin.layout')
@section('title', $event->exists ? 'Edit event' : 'Tambah event')
@section('content')
<div class="admin-title-row"><div><h1>{{ $event->exists ? 'Edit event' : 'Tambah event' }}</h1><p class="admin-description">Atur informasi, jadwal, dan status publikasi event.</p></div><a class="button" href="{{ route('admin.events.index') }}">Kembali</a></div>
@if($event->exists)
<form method="post" action="{{ route('admin.events.update', $event) }}" class="admin-form">
  @csrf @method('put')
@else
<form method="post" action="{{ route('admin.events.store') }}" class="admin-form">
  @csrf
@endif
  <div class="admin-grid">
    <label>Judul (Bahasa Indonesia)<input name="title_id" required maxlength="255" value="{{ old('title_id', $event->title_id) }}"></label>
    <label>Title (English)<input name="title_en" maxlength="255" value="{{ old('title_en', $event->title_en) }}"></label>
    <label>Slug<input name="slug" maxlength="255" value="{{ old('slug', $event->slug) }}" placeholder="otomatis dari judul"></label>
    <label>Lokasi<input name="location" maxlength="255" value="{{ old('location', $event->location) }}"></label>
    <label>Mulai<input name="starts_at" type="datetime-local" value="{{ old('starts_at', $event->starts_at?->format('Y-m-d\TH:i')) }}"></label>
    <label>Selesai<input name="ends_at" type="datetime-local" value="{{ old('ends_at', $event->ends_at?->format('Y-m-d\TH:i')) }}"></label>
    <label>Status event
      <select name="status">
        @foreach(['draft'=>'Draft','published'=>'Terbit','archived'=>'Arsip'] as $value => $label)
          <option value="{{ $value }}" @selected(old('status', $event->status ?? 'draft') === $value)>{{ $label }}</option>
        @endforeach
      </select>
    </label>
    <label>Urutan<input name="sort_order" type="number" min="0" max="9999" value="{{ old('sort_order', $event->sort_order ?? 0) }}"></label>
  </div>
  <label>Deskripsi (Bahasa Indonesia)<textarea name="description_id" maxlength="5000">{{ old('description_id', $event->description_id) }}</textarea></label>
  <label>Description (English)<textarea name="description_en" maxlength="5000">{{ old('description_en', $event->description_en) }}</textarea></label>
  <label class="check"><input name="is_active" type="checkbox" value="1" @checked(old('is_active', $event->is_active ?? true))> Aktif (nonaktifkan untuk mengarsipkan)</label>
  <div class="admin-form-actions"><a class="button" href="{{ route('admin.events.index') }}">Batal</a><button class="button primary" type="submit">Simpan event</button></div>
</form>
@endsection
