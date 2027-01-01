@extends('admin.layout')
@section('title','Hak akses admin')
@section('content')
<h1>Hak akses admin</h1>
<p class="admin-description">Setiap admin hanya mendapat akses sesuai peran dan cabangnya. Semua perubahan peran dicatat pada Audit Log.</p>
@include('admin.partials.settings-tabs')

<section class="admin-panel">
  <h2>Tambah akun admin</h2>
  <form method="post" action="{{ route('admin.settings.roles.store') }}" class="admin-form">
    @csrf
    <div class="admin-grid">
      <label>Nama<input name="name" required maxlength="120" value="{{ old('name') }}"></label>
      <label>Email<input type="email" name="email" required maxlength="254" value="{{ old('email') }}"></label>
    </div>
    <div class="admin-grid">
      <label>Password (min. 10 karakter)<input type="password" name="password" required minlength="10"></label>
      <label>Peran
        <select name="role" required>
          <option value="admin">Admin (Super Admin jika tanpa cabang / Admin Cabang)</option>
          <option value="admin_produk">Admin Produk</option>
          <option value="admin_pesanan">Admin Pesanan</option>
          <option value="admin_layanan">Admin Layanan</option>
        </select>
      </label>
    </div>
    <label>Cabang (kosongkan hanya untuk Super Admin)
      <select name="branch_id">
        <option value="">Semua cabang (Super Admin)</option>
        @foreach($branches as $b)
          <option value="{{ $b->id }}">{{ $b->name }}</option>
        @endforeach
      </select>
    </label>
    <button class="button primary" type="submit">Buat akun admin</button>
  </form>
</section>

<section class="admin-list">
  <h2>Anggota admin</h2>
  <div class="admin-table-scroll">
    <table class="admin-table">
      <thead><tr><th>Akun</th><th>Peran &amp; Cabang</th><th>Status</th><th>Ubah akses</th></tr></thead>
      <tbody>
      @forelse($admins as $admin)
        <tr>
          <td><strong>{{ $admin->name }}</strong><small style="display:block;">{{ $admin->email }}</small></td>
          <td>{{ $admin->roleLabel() }}</td>
          <td><span class="admin-badge {{ $admin->is_active ? 'green' : '' }}">{{ $admin->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
          <td>
            <form method="post" action="{{ route('admin.settings.roles.update', $admin) }}" style="display:flex;gap:.4rem;flex-wrap:wrap;align-items:center;">
              @csrf @method('PUT')
              <select name="role">
                @foreach(['admin'=>'Admin','admin_produk'=>'Produk','admin_pesanan'=>'Pesanan','admin_layanan'=>'Layanan'] as $rk => $rl)
                  <option value="{{ $rk }}" @selected($admin->role === $rk)>{{ $rl }}</option>
                @endforeach
              </select>
              <select name="branch_id">
                <option value="">Semua cabang</option>
                @foreach($branches as $b)
                  <option value="{{ $b->id }}" @selected((int)$admin->branch_id === (int)$b->id)>{{ $b->name }}</option>
                @endforeach
              </select>
              <label style="display:flex;align-items:center;gap:.25rem;"><input type="checkbox" name="is_active" value="1" @checked($admin->is_active)>Aktif</label>
              <button class="button" type="submit">Simpan</button>
            </form>
          </td>
        </tr>
      @empty
        <tr><td colspan="4" class="empty">Belum ada akun admin.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  @include('admin.partials.pagination', ['records' => $admins])
</section>
@endsection
