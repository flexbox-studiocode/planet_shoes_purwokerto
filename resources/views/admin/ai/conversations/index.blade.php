@extends('admin.layout')
@section('title', 'Data Pengguna AI')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Data Pengguna AI</h1>
    <p class="admin-description">Pantau riwayat percakapan pelanggan dan pengunjung tamu bersama Planet AI.</p>
  </div>
  <div class="admin-title-actions">
    <a class="button" href="{{ route('admin.ai.settings.index') }}">Pengaturan AI</a>
    <a class="button" href="{{ route('admin.ai.knowledge.index') }}">Knowledge Management</a>
  </div>
</div>

<div class="admin-cards">
  <article>
    <h2>Total percakapan</h2>
    <p>{{ $stats['totalConversations'] }}</p>
    <small>Seluruh sesi chat AI</small>
  </article>
  <article>
    <h2>Total pesan</h2>
    <p>{{ $stats['totalMessages'] }}</p>
    <small>Pengguna &amp; balasan AI</small>
  </article>
  <article>
    <h2>Pelanggan login</h2>
    <p>{{ $stats['customerConversations'] }}</p>
    <small>Terhubung ke akun pelanggan</small>
  </article>
  <article>
    <h2>Aktif hari ini</h2>
    <p>{{ $stats['todayConversations'] }}</p>
    <small>Sesi dengan aktivitas hari ini</small>
  </article>
</div>

<section class="admin-list">
  <form class="admin-filters" method="get" action="{{ route('admin.ai.conversations.index') }}">
    <label>
      Cari topik, nama, email, atau sesi
      <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Cari percakapan...">
    </label>
    <label>
      Tipe pengunjung
      <select name="visitor_type">
        <option value="all" @selected($filters['visitor_type'] === 'all')>Semua pengunjung</option>
        <option value="customer" @selected($filters['visitor_type'] === 'customer')>Pelanggan login</option>
        <option value="guest" @selected($filters['visitor_type'] === 'guest')>Pengunjung tamu</option>
      </select>
    </label>
    <button type="submit" class="button">Filter</button>
    @if($filters['q'] !== '' || $filters['visitor_type'] !== 'all')
      <a class="button" href="{{ route('admin.ai.conversations.index') }}">Reset</a>
    @endif
  </form>

  <div class="admin-table-scroll">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Pengguna</th>
          <th>Topik percakapan</th>
          <th>Provider</th>
          <th>Pesan</th>
          <th>Aktivitas terakhir</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        @forelse($conversations as $conversation)
          <tr>
            <td>
              <strong>{{ $conversation->visitorDisplayName() }}</strong>
              <small>{{ $conversation->customer?->email ?? ('Sesi: '.$conversation->session_id) }}</small>
            </td>
            <td>
              <strong>{{ $conversation->title ?: 'Percakapan #'.$conversation->id }}</strong>
              <small>
                <span class="admin-badge {{ $conversation->customer_id ? 'green' : '' }}">{{ $conversation->customer_id ? 'Pelanggan' : 'Tamu' }}</span>
              </small>
            </td>
            <td>{{ $conversation->provider ? \App\Models\ChatbotSetting::providerLabel($conversation->provider) : '—' }}</td>
            <td>{{ $conversation->message_count }}</td>
            <td><small>{{ $conversation->last_activity_at?->translatedFormat('d M Y, H.i') ?: '—' }}</small></td>
            <td class="admin-actions">
              <a href="{{ route('admin.ai.conversations.show', $conversation) }}">Lihat transkrip</a>
              <form method="post" action="{{ route('admin.ai.conversations.destroy', $conversation) }}" class="inline-delete"
                    data-admin-confirm
                    data-confirm-title="Hapus percakapan AI?"
                    data-confirm-message="Seluruh pesan pada percakapan ini akan dihapus permanen."
                    data-confirm-label="Ya, Hapus">
                @csrf
                @method('DELETE')
                <button type="submit">Hapus</button>
              </form>
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="6" class="empty">Belum ada percakapan pengguna dengan Planet AI.</td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>
  @include('admin.partials.pagination', ['records' => $conversations])
</section>
@endsection
