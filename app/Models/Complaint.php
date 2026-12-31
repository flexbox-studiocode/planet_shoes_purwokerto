<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Complaint extends Model
{
    public const STATUSES = [
        'open' => 'Terbuka',
        'in_progress' => 'Diproses',
        'waiting_customer' => 'Menunggu pelanggan',
        'resolved' => 'Selesai',
        'closed' => 'Ditutup',
    ];

    public const PRIORITIES = [
        'low' => 'Rendah',
        'normal' => 'Normal',
        'high' => 'Tinggi',
        'urgent' => 'Mendesak',
    ];

    public const CATEGORIES = [
        'order_shipping' => 'Pesanan dan pengiriman',
        'payment' => 'Pembayaran dan verifikasi',
        'product_size' => 'Produk dan ukuran',
        'refund_return' => 'Retur dan pengembalian dana (Refund)',
        'membership' => 'Membership',
        'account' => 'Akun',
        'other' => 'Lainnya',
    ];

    protected $fillable = [
        'branch_id',
        'ticket_number',
        'customer_id',
        'order_id',
        'order_item_id',
        'category',
        'subject',
        'message',
        'whatsapp_consultation_notes',
        'last_whatsapp_contact_at',
        'status',
        'priority',
        'assigned_to',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'closed_at' => 'datetime',
            'last_whatsapp_contact_at' => 'datetime',
        ];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function returnRequests(): HasMany
    {
        return $this->hasMany(ReturnRequest::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeForBranch(Builder $query, Branch|int|null $branch): void
    {
        if ($branch === null) {
            return;
        }

        $query->where('branch_id', $branch instanceof Branch ? $branch->id : $branch);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ComplaintMessage::class)->orderBy('created_at');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ComplaintAttachment::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function priorityLabel(): string
    {
        return self::PRIORITIES[$this->priority] ?? $this->priority;
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function isClosed(): bool
    {
        return in_array($this->status, ['resolved', 'closed'], true);
    }

    public function customerCanReply(): bool
    {
        return in_array($this->status, ['open', 'in_progress', 'waiting_customer'], true);
    }

    public function customerWhatsAppUrl(): ?string
    {
        $raw = (string) ($this->order?->recipient_phone ?: $this->customer?->phone ?: '');
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }
        if (strlen($digits) < 9 || strlen($digits) > 15) {
            return null;
        }

        $lines = array_filter([
            'Halo '.($this->customer?->name ?: 'Pelanggan Planet Shoes').',',
            'Kami dari admin Planet Shoes menindaklanjuti pengaduan Anda.',
            'Nomor tiket: '.$this->ticket_number,
            $this->order?->order_number ? 'Nomor pesanan: '.$this->order->order_number : null,
            'Topik: '.$this->categoryLabel(),
            'Subjek: '.$this->subject,
            'Ada informasi tambahan yang bisa kami bantu?',
        ]);

        return 'https://wa.me/'.$digits.'?text='.rawurlencode(implode("\n", $lines));
    }

    public static function generateTicketNumber(): string
    {
        $prefix = 'PS-CS-'.now()->format('Ymd').'-';

        for ($i = 0; $i < 10; $i++) {
            $candidate = $prefix.str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
            if (! static::query()->where('ticket_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        return $prefix.strtoupper(substr(bin2hex(random_bytes(4)), 0, 5));
    }
}
