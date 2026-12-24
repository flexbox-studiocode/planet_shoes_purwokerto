@extends('admin.layout')
@section('title','Hak akses admin')
@section('content')
<h1>Hak akses admin</h1><p class="admin-description">Setiap admin hanya mendapat akses yang dibutuhkan untuk tugasnya.</p>
@include('admin.partials.settings-tabs')
<section class="admin-list"><div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Modul</th><th>Produk</th><th>Pesanan</th><th>Layanan</th><th>Super Admin</th></tr></thead><tbody>
@foreach([
['Produk, kategori, brand','Kelola','Lihat','—','Kelola'],
['Stok & harga','Kelola','Lihat','—','Kelola'],
['Pesanan','—','Kelola','Terbatas (tertunda)','Kelola'],
['Pembayaran','—','Lihat','—','Lihat / rekonsiliasi'],
['Pengaduan','—','Terkait (tertunda)','Tertunda','Tertunda'],
['Event & konten','—','—','—','Kelola konten'],
['Pengaturan & role','—','—','—','Lihat / kelola cabang'],
['Laporan & log','—','Lihat pesanan','Tiket (tertunda)','Lihat tersedia'],
['Menu AI (Pengaturan, Knowledge, Log)','—','—','—','Kelola'],
['Member & voucher','—','—','—','Kelola voucher']
] as $row)<tr>@foreach($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>@endforeach
</tbody></table></div></section>
<section class="admin-list"><h2>Anggota admin</h2><div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Akun</th><th>Peran</th><th>Status</th></tr></thead><tbody>@forelse($admins as $admin)<tr><td>{{ $admin->email }}</td><td>{{ $admin->roleLabel() }}</td><td><span class="admin-badge {{ $admin->is_active ? 'green' : '' }}">{{ $admin->is_active ? 'Aktif' : 'Nonaktif' }}</span></td></tr>@empty<tr><td colspan="3" class="empty">Belum ada akun admin.</td></tr>@endforelse</tbody></table></div>@include('admin.partials.pagination',['records'=>$admins])</section><p class="admin-note">Perubahan role melalui panel ditunda hingga audit perubahan peran tersedia.</p>
@endsection
