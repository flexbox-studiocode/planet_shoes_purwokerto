<?php

namespace App\Services\Notifications;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class CustomerNotificationService
{
    private ?bool $tableReadyCache = null;

    public function tableReady(): bool
    {
        if ($this->tableReadyCache !== null) {
            return $this->tableReadyCache;
        }

        try {
            return $this->tableReadyCache = Schema::hasTable('customer_notifications');
        } catch (\Throwable) {
            return $this->tableReadyCache = false;
        }
    }

    public function notifyPointsEarned(Customer $customer, Order $order, int $points, int $balanceAfter): ?CustomerNotification
    {
        if (! $this->tableReady() || $points <= 0) {
            return null;
        }

        $formattedPoints = number_format($points, 0, ',', '.');
        $formattedBalance = number_format($balanceAfter, 0, ',', '.');

        return CustomerNotification::create([
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'type' => CustomerNotification::TYPE_POINTS_EARNED,
            'title' => 'Kamu berhasil mendapatkan +'.$formattedPoints.' poin!',
            'body' => 'Poin dari pesanan '.$order->order_number.' sudah masuk ke akunmu. Saldo poin sekarang '.$formattedBalance.' poin.',
            'action_url' => route('customer.profile').'#member',
            'meta' => [
                'points' => $points,
                'balance_after' => $balanceAfter,
                'order_number' => $order->order_number,
            ],
            'show_toast' => true,
        ]);
    }

    public function notifyPointsReversed(Customer $customer, Order $order, int $points, int $balanceAfter, string $reason): ?CustomerNotification
    {
        if (! $this->tableReady() || $points <= 0) {
            return null;
        }

        $formattedPoints = number_format($points, 0, ',', '.');
        $formattedBalance = number_format($balanceAfter, 0, ',', '.');

        return CustomerNotification::create([
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'type' => CustomerNotification::TYPE_POINTS_REVERSED,
            'title' => 'Penyesuaian −'.$formattedPoints.' poin member',
            'body' => 'Poin dari pesanan '.$order->order_number.' dikembalikan karena '.$reason.'. Saldo poin sekarang '.$formattedBalance.' poin.',
            'action_url' => route('customer.profile').'#member',
            'meta' => [
                'points' => -$points,
                'balance_after' => $balanceAfter,
                'order_number' => $order->order_number,
            ],
            'show_toast' => false,
        ]);
    }

    public function notifyMembershipApproved(Customer $customer, ?Carbon $endsAt = null): ?CustomerNotification
    {
        if (! $this->tableReady()) {
            return null;
        }

        $until = $endsAt ? ' hingga '.$endsAt->copy()->locale('id')->translatedFormat('j F Y') : '';

        return CustomerNotification::create([
            'customer_id' => $customer->id,
            'type' => CustomerNotification::TYPE_MEMBERSHIP_APPROVED,
            'title' => 'Membership Planet Shoes Aktif!',
            'body' => 'Selamat! Permohonan membership kamu disetujui dan berlaku'.$until.'. Nikmati diskon khusus & kumpulkan poin di setiap pembelian.',
            'action_url' => route('customer.profile').'#member',
            'meta' => [
                'membership_ends_at' => $endsAt?->toIso8601String(),
            ],
            'show_toast' => true,
        ]);
    }

    public function notifyMembershipRejected(Customer $customer, string $reason): ?CustomerNotification
    {
        if (! $this->tableReady()) {
            return null;
        }

        return CustomerNotification::create([
            'customer_id' => $customer->id,
            'type' => CustomerNotification::TYPE_MEMBERSHIP_REJECTED,
            'title' => 'Permohonan membership belum disetujui',
            'body' => trim($reason) !== '' ? 'Alasan: '.$reason : 'Silakan periksa kembali data pengajuan dan ajukan ulang.',
            'action_url' => route('customer.profile').'#member',
            'show_toast' => false,
        ]);
    }

    public function notifyOrderStatus(Order $order, OrderStatus $newStatus, ?string $note = null): ?CustomerNotification
    {
        if (! $this->tableReady() || ! $order->customer_id) {
            return null;
        }

        $body = 'Status pesanan '.$order->order_number.' diperbarui menjadi '.$newStatus->label().'.';
        if (filled($note)) {
            $body .= ' '.$note;
        }

        return CustomerNotification::create([
            'customer_id' => $order->customer_id,
            'order_id' => $order->id,
            'type' => CustomerNotification::TYPE_ORDER_STATUS,
            'title' => 'Pesanan '.$order->order_number.': '.$newStatus->label(),
            'body' => mb_substr($body, 0, 500),
            'action_url' => route('order.status', ['order' => $order->access_token]),
            'meta' => [
                'order_number' => $order->order_number,
                'status' => $newStatus->value,
            ],
            'show_toast' => false,
        ]);
    }

    public function notifyPaymentConfirmed(Order $order): ?CustomerNotification
    {
        if (! $order->customer_id || ! $this->tableReady()) {
            return null;
        }

        return CustomerNotification::firstOrCreate([
            'customer_id' => $order->customer_id,
            'order_id' => $order->id,
            'type' => CustomerNotification::TYPE_PAYMENT_CONFIRMED,
        ], [
            'title' => 'Pembayaran terverifikasi',
            'body' => 'Pembayaran untuk pesanan '.$order->order_number.' telah diterima.',
            'action_url' => route('order.status', $order),
            'show_toast' => true,
        ]);
    }

    /**
     * @return Collection<int, CustomerNotification>
     */
    public function recentFor(Customer $customer, int $limit = 10): Collection
    {
        if (! $this->tableReady()) {
            return collect();
        }

        return CustomerNotification::query()
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    public function unreadCountFor(Customer $customer): int
    {
        if (! $this->tableReady()) {
            return 0;
        }

        return CustomerNotification::query()
            ->where('customer_id', $customer->id)
            ->unread()
            ->count();
    }

    public function pendingToastFor(Customer $customer): ?CustomerNotification
    {
        if (! $this->tableReady()) {
            return null;
        }

        return CustomerNotification::query()
            ->where('customer_id', $customer->id)
            ->pendingToast()
            ->latest('id')
            ->first();
    }

    public function markRead(Customer $customer, CustomerNotification $notification): bool
    {
        if ((int) $notification->customer_id !== (int) $customer->id) {
            return false;
        }

        if ($notification->read_at === null) {
            $notification->update([
                'read_at' => now(),
                'toast_shown_at' => $notification->toast_shown_at ?? now(),
            ]);
        }

        return true;
    }

    public function markAllRead(Customer $customer): int
    {
        if (! $this->tableReady()) {
            return 0;
        }

        return CustomerNotification::query()
            ->where('customer_id', $customer->id)
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
                'toast_shown_at' => now(),
            ]);
    }

    public function markToastShown(Customer $customer, CustomerNotification $notification): bool
    {
        if ((int) $notification->customer_id !== (int) $customer->id) {
            return false;
        }

        if ($notification->toast_shown_at === null) {
            $notification->update(['toast_shown_at' => now()]);
        }

        return true;
    }
}
