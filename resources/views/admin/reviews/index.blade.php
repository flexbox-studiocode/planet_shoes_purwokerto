@extends('admin.layout')
@section('title', 'Ulasan')
@section('content')
<h1>Ulasan</h1>
<form method="get" class="admin-filters"><select name="status"><option value="">Semua</option><option value="pending" @selected(request('status') === 'pending')>Menunggu moderasi</option><option value="approved" @selected(request('status') === 'approved')>Disetujui</option></select><button class="button" type="submit">Filter</button></form>
@if($reviews->isEmpty())<p class="empty">Belum ada ulasan.</p>@else
<div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Produk</th><th>Nama</th><th>Rating</th><th>Komentar</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
@foreach($reviews as $review)<tr>
  <td>{{ $review->product?->name }}</td><td>{{ $review->author_name }}@if($review->order?->order_number)<br><small>{{ $review->order->order_number }}</small>@endif</td><td>{{ $review->rating }}/5</td>
  <td>{{ $review->comment }}</td><td>{{ $review->is_approved ? 'Disetujui' : 'Menunggu' }}</td>
  <td class="admin-actions">
    @unless($review->is_approved)<form method="post" action="{{ route('admin.reviews.approve', $review) }}">@csrf<button class="text-button" type="submit">Setujui</button></form>@endunless
    <form method="post" action="{{ route('admin.reviews.destroy', $review) }}" data-confirm="Hapus ulasan ini?" data-confirm-message="Ulasan tidak akan tampil lagi, tetapi histori tetap disimpan." data-confirm-label="Ya, Hapus">@csrf @method('delete')<button class="text-button" type="submit">Hapus</button></form>
  </td>
</tr>@endforeach
</tbody></table></div>
@include('admin.partials.pagination', ['records' => $reviews])
@endif
@endsection