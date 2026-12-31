@extends('admin.layout')
@section('title','Log aktivitas')
@section('content')
<h1>Log aktivitas</h1><p class="admin-description">Jejak perubahan yang tersedia · {{ $module }}</p>
@if(auth()->user()->canManage('manage-settings'))@include('admin.partials.settings-tabs')@endif
<section class="admin-list"><div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Waktu</th><th>Pelaku</th><th>Modul</th><th>Aktivitas</th><th>Objek</th></tr></thead><tbody>@forelse($rows as $row)<tr><td>{{ $row['time']->format('d M Y H:i') }}</td><td>{{ $row['actor'] }}</td><td>{{ $row['module'] }}</td><td>{{ $row['action'] }}</td><td>{{ $row['object'] ?? '—' }}</td></tr>@empty<tr><td colspan="5" class="empty">Belum ada aktivitas yang tercatat.</td></tr>@endforelse</tbody></table></div><p class="admin-pagination">Menampilkan {{ $rows->count() }} aktivitas terakhir.</p></section>
<p class="admin-note">Histori bersumber dari Audit Log terpusat (login/logout, pembayaran, QRIS/rekening, retur/penukaran, hak akses), perubahan status pesanan, pergerakan stok, dan notifikasi pembayaran.</p>
@endsection
