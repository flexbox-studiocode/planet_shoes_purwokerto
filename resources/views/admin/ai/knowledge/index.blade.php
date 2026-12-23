@extends('admin.layout')
@section('title', 'Knowledge Management')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Knowledge Management</h1>
    <p class="admin-description">Kelola FAQ, panduan ukuran, promo, dan konteks resmi toko yang otomatis dibaca oleh Planet AI.</p>
  </div>
  <div class="admin-title-actions">
    <a class="button" href="{{ route('admin.ai.settings.index') }}">Pengaturan AI</a>
    <a class="button primary" href="{{ route('admin.ai.knowledge.create') }}">Tambah Knowledge</a>
  </div>
</div>

<div class="admin-cards admin-ai-kpi-row">
  <article>
    <h2>Total entri</h2>
    <p>{{ $totalCount }}</p>
    <small>Semua pengetahuan tersimpan</small>
  </article>
  <article>
    <h2>Entri aktif</h2>
    <p>{{ $activeCount }}</p>
    <small>Dipakai saat AI menjawab</small>
  </article>
</div>

<section class="admin-list">
  <form class="admin-filters" method="get" action="{{ route('admin.ai.knowledge.index') }}">
    <label>
      Cari judul, kata kunci, atau isi
      <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Mis. retur, ukuran, cabang...">
    </label>
    <label>
      Kategori
      <select name="category">
        <option value="">Semua kategori</option>
        @foreach($categories as $key => $label)
          <option value="{{ $key }}" @selected($filters['category'] === $key)>{{ $label }}</option>
        @endforeach
      </select>
    </label>
    <label>
      Status
      <select name="status">
        <option value="">Semua status</option>
        <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
        <option value="inactive" @selected($filters['status'] === 'inactive')>Nonaktif</option>
      </select>
    </label>
    <button type="submit" class="button">Filter</button>
    @if($filters['q'] !== '' || $filters['category'] !== '' || $filters['status'] !== '')
      <a class="button" href="{{ route('admin.ai.knowledge.index') }}">Reset</a>
    @endif
  </form>

  <div class="admin-table-scroll">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Judul</th>
          <th>Kategori</th>
          <th>Prioritas</th>
          <th>Status</th>
          <th>Diperbarui</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        @forelse($entries as $entry)
          <tr>
            <td>
              <strong>{{ $entry->title }}</strong>
              <small>{{ \Illuminate\Support\Str::limit($entry->content, 110) }}</small>
              @if($entry->keywords)
                <small class="admin-ai-keywords">Kata kunci: {{ $entry->keywords }}</small>
              @endif
            </td>
            <td><span class="admin-badge">{{ $entry->categoryLabel() }}</span></td>
            <td>{{ $entry->priority }}</td>
            <td>
              <span class="admin-badge {{ $entry->is_active ? 'green' : '' }}">{{ $entry->is_active ? 'Aktif' : 'Nonaktif' }}</span>
            </td>
            <td>
              <small>{{ $entry->updated_at?->translatedFormat('d M Y, H.i') }}</small>
              @if($entry->updatedBy)
                <small>{{ $entry->updatedBy->email }}</small>
              @endif
            </td>
            <td class="admin-actions">
              <a href="{{ route('admin.ai.knowledge.edit', $entry) }}">Edit</a>
              <form method="post" action="{{ route('admin.ai.knowledge.destroy', $entry) }}" class="inline-delete"
                    data-admin-confirm
                    data-confirm-title="Hapus entri knowledge?"
                    data-confirm-message="Entri '{{ $entry->title }}' akan dihapus dan tidak lagi digunakan AI."
                    data-confirm-label="Ya, Hapus">
                @csrf
                @method('DELETE')
                <button type="submit">Hapus</button>
              </form>
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="6" class="empty">Belum ada entri knowledge. Tambahkan informasi FAQ, ukuran, cabang, atau kebijakan toko agar jawaban AI semakin akurat.</td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>
  @include('admin.partials.pagination', ['records' => $entries])
</section>
@endsection
