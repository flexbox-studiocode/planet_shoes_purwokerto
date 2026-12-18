@extends('admin.layout')
@section('title','Penyesuaian stok')
@section('content')
<h1>Penyesuaian stok</h1><p class="admin-description">{{ $variant->product?->name }} · {{ $variant->sku }}</p>
<div class="admin-columns equal">
<form method="post" action="{{ route('admin.inventory.adjust',$variant) }}" class="admin-form">
  @csrf<h2>Perubahan stok</h2>
  <label>SKU<input value="{{ $variant->sku }}" readonly></label>
  <div class="admin-grid"><label>Stok tersedia<input value="{{ $variant->inventory?->quantity_on_hand ?? 0 }}" readonly></label><label>Ukuran<input value="{{ $variant->size }}" readonly></label></div>
  <label>Jenis penyesuaian<select name="direction" id="adjust-direction"><option value="in" @selected(old('direction')==='in')>Stok masuk</option><option value="out" @selected(old('direction')==='out')>Stok keluar</option></select></label>
  <label>Jumlah<input name="quantity" id="adjust-quantity" type="number" min="1" max="1000000" required value="{{ old('quantity') }}"></label>
  <label>Alasan<textarea name="reason" required maxlength="255">{{ old('reason') }}</textarea></label>
  <p class="admin-note">Estimasi stok setelah perubahan: <output id="adjust-estimate" aria-live="polite" data-current="{{ $variant->inventory?->quantity_on_hand ?? 0 }}">{{ $variant->inventory?->quantity_on_hand ?? 0 }}</output></p>
  <div class="admin-form-actions"><a class="button" href="{{ route('admin.inventory.index') }}">Batal</a><button class="button primary" type="submit">Simpan penyesuaian</button></div>
</form>
<section class="admin-panel"><h2>Riwayat perubahan</h2><ul class="admin-timeline">
@forelse($movements as $movement)<li><strong>{{ $movement->created_at->format('d M · H:i') }}</strong><small>{{ $movement->quantity_delta }} · {{ $movement->reason }}</small><small>{{ $movement->actor?->name ?? 'Sistem' }} · Sisa {{ $movement->quantity_after }}</small></li>@empty<li>Belum ada perubahan stok.</li>@endforelse
</ul>@include('admin.partials.pagination',['records'=>$movements])</section>
</div>
<script>
  const quantity = document.getElementById('adjust-quantity');
  const direction = document.getElementById('adjust-direction');
  const estimate = document.getElementById('adjust-estimate');
  function updateEstimate() {
    const next = Number(estimate.dataset.current) + (direction.value === 'out' ? -1 : 1) * Number(quantity.value || 0);
    estimate.value = next < 0 ? 'Stok tidak mencukupi' : next;
  }
  quantity.addEventListener('input', updateEstimate);
  direction.addEventListener('change', updateEstimate);
  updateEstimate();
</script>
@endsection
