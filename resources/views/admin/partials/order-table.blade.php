<div class="admin-table-scroll">
<table class="admin-table"><thead><tr><th>Nomor pesanan</th><th>Pelanggan</th><th>Produk</th><th>Total</th><th>Pembayaran</th><th>Pesanan</th><th><span class="sr-only">Aksi</span></th></tr></thead><tbody>
@forelse($orders as $order)
  <tr>
    <td class="admin-col-nowrap">{{ $order->order_number }}</td>
    <td>{{ $order->recipient_name }}</td>
    <td class="admin-col-nowrap">{{ $order->items_sum_quantity ?? 0 }} item</td>
    <td class="admin-col-nowrap">Rp{{ number_format((float)$order->grand_total, 0, ',', '.') }}</td>
    <td><span class="admin-badge {{ $order->isPaid() ? 'green' : ($order->payment_status->value === 'pending' ? 'yellow' : '') }}">{{ $order->payment_status->label() }}</span></td>
    <td><span class="admin-badge {{ $order->order_status->value === 'processing' ? 'yellow' : '' }}">{{ $order->order_status->label() }}</span></td>
    <td class="admin-col-nowrap"><a href="{{ route('admin.orders.show', $order) }}">Lihat detail</a></td>
  </tr>
@empty
  <tr><td colspan="7" class="empty">Belum ada pesanan.</td></tr>
@endforelse
</tbody></table>
</div>
