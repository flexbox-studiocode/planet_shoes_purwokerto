@extends('admin.layout')
@section('title','Member Planet Shoes')
@section('content')
<div class="admin-title-row"><div><h1>Member Planet Shoes</h1><p class="admin-description">Kelola member, diskon eksklusif, dan hadiah aksesoris.</p></div><a class="button" href="{{ route('admin.members.discount') }}">Konfigurasi benefit</a></div>
<div class="admin-cards"><article><h2>Total member</h2><p>{{ number_format($totalMembers,0,',','.') }}</p><small>{{ $activeMembers }} aktif · {{ $totalMembers - $activeMembers }} nonaktif</small></article></div>
<form method="get" class="admin-form"><label>Cari member<input name="q" value="{{ request('q') }}" placeholder="Nama, email, atau #ID"></label><button class="button" type="submit">Cari</button></form>
<section class="admin-list"><h2>Daftar member</h2><div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>ID</th><th>Nama</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
@forelse($members as $member)
<tr><td>#{{ $member->id }}</td><td>{{ $member->name }}<br><small>{{ $member->email }}</small></td><td>{{ $member->membership_status ?? '—' }}</td><td><form method="post" action="{{ route('admin.members.membership.update', $member) }}">@csrf @method('PATCH')<input type="hidden" name="membership_status" value="{{ $member->membership_status === 'active' ? 'inactive' : 'active' }}"><button class="button" type="submit">{{ $member->membership_status === 'active' ? 'Nonaktifkan' : 'Aktifkan' }}</button></form></td></tr>
@empty
<tr><td colspan="4">Belum ada member.</td></tr>
@endforelse
</tbody></table></div>{{ $members->links() }}</section>
@endsection