@extends('admin.layout')
@section('title','Hadiah aksesoris member')
@section('content')
<h1>Hadiah aksesoris member</h1>
<p class="admin-description">Program hadiah memakai stok aksesoris dan mencatat setiap alokasi.</p>
<div class="admin-form">
<form method="post" action="{{ route('admin.members.discount.save') }}" class="admin-benefit-switch">
 @csrf
 <input type="hidden" name="type" value="gift">
 <input type="hidden" name="value" value="0">
 <input type="hidden" name="redirect_to" value="accessories">
 <div class="admin-accessories-grid">
  <label>Nama program<input name="name" required maxlength="100" value="{{ old('name','Hadiah aksesoris member') }}"></label>
  <label>Varian aksesoris
   @if($variants->isNotEmpty())
    <select name="gift_product_variant_id" required>
     <option value="">Pilih varian aksesoris</option>
     @foreach($variants as $variant)
      <option value="{{ $variant->id }}" @selected(old('gift_product_variant_id') == $variant->id)>
       #{{ $variant->id }} · {{ $variant->product?->name ?? 'Produk' }} — {{ $variant->sku }} ({{ collect([$variant->size, $variant->color])->filter()->implode('/') }}, stok: {{ $variant->inventory?->quantity_on_hand ?? 0 }})
      </option>
     @endforeach
    </select>
   @else
    <input name="gift_product_variant_id" type="number" min="1" value="{{ old('gift_product_variant_id') }}" required>
   @endif
  </label>
  <label>Jumlah per member<input name="gift_quantity" type="number" min="1" value="{{ old('gift_quantity', 1) }}" required></label>
 </div>
 <div class="admin-form-actions"><a class="button" href="{{ route('admin.members.index') }}">Kembali</a><button class="button primary" type="submit">Simpan program hadiah</button></div>
</form>
</div>

<section class="admin-list">
 <div class="admin-list-heading"><h2>Program hadiah terdaftar</h2></div>
 <div class="admin-table-scroll">
  <table class="admin-table">
   <thead><tr><th>ID</th><th>Nama</th><th>Varian ID</th><th>Jumlah</th><th>Alokasi</th><th>Status</th></tr></thead>
   <tbody>
    @forelse($programs as $program)
     <tr>
      <td class="admin-col-nowrap">#{{ $program->id }}</td>
      <td>{{ $program->name }}</td>
      <td class="admin-col-nowrap">{{ $program->gift_product_variant_id ? '#'.$program->gift_product_variant_id : '—' }}</td>
      <td class="admin-col-nowrap">{{ $program->gift_quantity ?? 1 }}</td>
      <td class="admin-col-nowrap">{{ $program->claims_count }}</td>
      <td><span class="admin-badge {{ $program->is_active ? 'green' : '' }}">{{ $program->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
     </tr>
    @empty
     <tr><td colspan="6" class="empty">Belum ada program hadiah terdaftar.</td></tr>
    @endforelse
   </tbody>
  </table>
 </div>
</section>

@if($claims->isNotEmpty())
<section class="admin-list">
 <div class="admin-list-heading"><h2>Riwayat alokasi terbaru</h2></div>
 <div class="admin-table-scroll">
  <table class="admin-table">
   <thead><tr><th>ID</th><th>Program</th><th>Member</th><th>Jumlah</th><th>Status</th><th>Waktu</th></tr></thead>
   <tbody>
    @foreach($claims as $claim)
     <tr>
      <td class="admin-col-nowrap">#{{ $claim->id }}</td>
      <td>{{ $claim->program?->name ?? '—' }}</td>
      <td>{{ $claim->customer?->name ?? '—' }}</td>
      <td class="admin-col-nowrap">{{ $claim->quantity }}</td>
      <td><span class="admin-badge">{{ $claim->status }}</span></td>
      <td class="admin-col-nowrap">{{ $claim->created_at?->locale('id')->translatedFormat('d M Y, H:i') }}</td>
     </tr>
    @endforeach
   </tbody>
  </table>
 </div>
</section>
@endif
@endsection
