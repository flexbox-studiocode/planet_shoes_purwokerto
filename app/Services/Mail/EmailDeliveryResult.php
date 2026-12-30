<?php

namespace App\Services\Mail;

/**
 * Hasil pengiriman satu email transaksional.
 *
 * Nilai status sengaja dibedakan agar pelanggan tidak dibohongi:
 *  - QUEUED               : masih di antrean, belum tentu terkirim
 *  - HANDED_TO_PROVIDER   : provider menerima request (HTTP 2xx)
 *  - DELIVERED            : provider melaporkan delivery (bila tersedia)
 *  - FAILED               : provider menolak / timeout / validasi gagal
 *
 * `send()` pada BrevoMailService tetap mengembalikan bool untuk kompatibilitas
 * pemanggil lama. `sendDetailed()` memberi konteks lengkap untuk job/notifier.
 */
final class EmailDeliveryResult
{
    public const QUEUED = 'queued';

    public const HANDED_TO_PROVIDER = 'handed_to_provider';

    public const DELIVERED = 'delivered';

    public const FAILED = 'failed';

    private function __construct(
        public readonly string $status,
        public readonly ?int $httpStatus = null,
        public readonly ?string $reason = null,
        public readonly ?string $channel = null,
    ) {}

    public static function queued(): self
    {
        return new self(self::QUEUED, null, null, 'queue');
    }

    public static function handedToProvider(?int $httpStatus = null, ?string $channel = 'brevo_api'): self
    {
        return new self(self::HANDED_TO_PROVIDER, $httpStatus, null, $channel);
    }

    public static function delivered(?string $channel = 'brevo_api'): self
    {
        return new self(self::DELIVERED, null, null, $channel);
    }

    public static function failed(string $reason, ?int $httpStatus = null, ?string $channel = null): self
    {
        return new self(self::FAILED, $httpStatus, $reason, $channel);
    }

    public function ok(): bool
    {
        return in_array($this->status, [self::HANDED_TO_PROVIDER, self::DELIVERED], true);
    }

    public function isFailed(): bool
    {
        return $this->status === self::FAILED;
    }
}
