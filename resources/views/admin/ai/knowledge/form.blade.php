@extends('admin.layout')
@section('title', $entry->exists ? 'Edit Knowledge' : 'Tambah Knowledge')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>{{ $entry->exists ? 'Edit Knowledge' : 'Tambah Knowledge' }}</h1>
    <p class="admin-description">Tuliskan fakta resmi toko secara ringkas dan jelas agar AI tidak mengarang jawaban.</p>
  </div>
  <a class="button" href="{{ route('admin.ai.knowledge.index') }}">Kembali ke daftar</a>
</div>

<form class="admin-form" method="post" action="{{ $entry->exists ? route('admin.ai.knowledge.update', $entry) : route('admin.ai.knowledge.store') }}">
  @csrf
  @if($entry->exists)
    @method('PUT')
  @endif

  <div class="admin-grid">
    <label>
      Judul pengetahuan
      <input type="text" name="title" maxlength="160" required value="{{ old('title', $entry->title) }}" placeholder="Contoh: Kebijakan tukar ukuran sepatu">
    </label>
    <label>
      Kategori
      <select name="category" required>
        @foreach($categories as $key => $label)
          <option value="{{ $key }}" @selected(old('category', $entry->category) === $key)>{{ $label }}</option>
        @endforeach
      </select>
    </label>
  </div>

  <label>
    Isi informasi resmi
    <textarea name="content" rows="6" maxlength="4000" required placeholder="Tuliskan informasi yang akurat dan siap disampaikan kepada pelanggan.">{{ old('content', $entry->content) }}</textarea>
  </label>

  <div class="admin-grid">
    <label>
      Kata kunci pencocokan (pisahkan dengan koma)
      <input type="text" name="keywords" maxlength="255" value="{{ old('keywords', $entry->keywords) }}" placeholder="tukar, ukuran, size, retur">
    </label>
    <label>
      Prioritas (-100 s.d. 100)
      <input type="number" name="priority" min="-100" max="100" value="{{ old('priority', $entry->priority) }}">
    </label>
  </div>

  <label class="check">
    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $entry->is_active))>
    Aktifkan agar ikut dipakai sebagai konteks Planet AI
  </label>

  <div class="admin-form-actions">
    <a class="button" href="{{ route('admin.ai.knowledge.index') }}">Batal</a>
    <button type="submit" class="button primary">{{ $entry->exists ? 'Simpan perubahan' : 'Simpan knowledge' }}</button>
  </div>
</form>
@endsection
