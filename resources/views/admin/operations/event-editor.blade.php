@extends('admin.layout')
@section('title', $event->exists ? 'Edit event' : 'Tambah event')
@section('content')
<div class="admin-title-row"><div><h1>{{ $event->exists ? 'Edit event' : 'Tambah event' }}</h1><p class="admin-description">Atur informasi, jadwal, dan status publikasi event.</p></div><a class="button" href="{{ route('admin.events.index') }}">Kembali</a></div>
@if($event->exists)
<form method="post" action="{{ route('admin.events.update', $event) }}" class="admin-form" enctype="multipart/form-data">
  @csrf @method('put')
@else
<form method="post" action="{{ route('admin.events.store') }}" class="admin-form" enctype="multipart/form-data">
  @csrf
@endif
  <div class="admin-grid">
    <label>Judul (Bahasa Indonesia)<input name="title_id" required maxlength="255" value="{{ old('title_id', $event->title_id) }}" data-event-title></label>
    <label>Title (English)<input name="title_en" maxlength="255" value="{{ old('title_en', $event->title_en) }}"></label>
    <label>Slug<input name="slug" maxlength="255" value="{{ old('slug', $event->slug) }}" placeholder="otomatis dari judul" data-event-slug autocomplete="off" spellcheck="false"><small class="admin-note">Huruf kecil, kata dipisah tanda minus. Ubah manual untuk menimpanya.</small></label>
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
  <label>Foto utama event (JPG/PNG/WebP, maks 4 MB)<input type="file" name="banner" accept="image/jpeg,image/png,image/webp"></label>
  @if($event->exists && $event->banner_path)
    <div><img src="{{ asset('storage/'.$event->banner_path) }}" alt="{{ $event->title_id }}" width="240" loading="lazy" decoding="async"><small>Foto utama saat ini (biarkan kosong untuk mempertahankan).</small></div>
  @endif
  <label class="check"><input name="is_active" type="checkbox" value="1" @checked(old('is_active', $event->is_active ?? true))> Aktif (nonaktifkan untuk mengarsipkan)</label>
  <div class="admin-form-actions"><a class="button" href="{{ route('admin.events.index') }}">Batal</a><button class="button primary" type="submit">Simpan event</button></div>
</form>
@if($event->exists)
  <section class="admin-panel">
    <h2>Galeri gambar event</h2>
    <div class="admin-images">
      @forelse($event->images as $image)
        <figure>
          <img src="{{ asset('storage/'.$image->path) }}" alt="{{ $image->alt }}" width="94" height="94" loading="lazy" decoding="async">
          <figcaption>
            <form method="post" action="{{ route('admin.events.images.destroy', [$event, $image]) }}" data-confirm="Hapus gambar ini?" data-confirm-message="File gambar akan dihapus dari penyimpanan." data-confirm-label="Ya, Hapus">@csrf @method('delete')<button class="text-button">Hapus</button></form>
          </figcaption>
        </figure>
      @empty
        <p class="muted">Belum ada gambar tambahan.</p>
      @endforelse
    </div>
    <form method="post" action="{{ route('admin.events.images.store', $event) }}" enctype="multipart/form-data" class="admin-form">
      @csrf
      <label>Gambar tambahan<input type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label>
      <label>Alt gambar<input type="text" name="alt" maxlength="255"></label>
      <button class="button">Unggah gambar</button>
    </form>
  </section>
@endif
<script>
  (() => {
    const title = document.querySelector('[data-event-title]');
    const slug = document.querySelector('[data-event-slug]');
    if (!title || !slug) return;

    // Same normalisation the server applies: lowercase, non-alnum -> hyphen, collapse.
    const normalise = (value) => value
      .normalize('NFKD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/-+/g, '-')
      .replace(/^-+|-+$/g, '');

    // A slug that was saved explicitly (edit screen) is treated as manual.
    let manual = slug.value.trim() !== '';
    slug.addEventListener('input', () => {
      manual = slug.value.trim() !== '';
    });

    title.addEventListener('input', () => {
      if (manual) return;
      slug.value = normalise(title.value);
    });
  })();
</script>
@endsection
