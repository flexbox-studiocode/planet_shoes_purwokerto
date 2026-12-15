<?php

namespace App\Services\Promotion;

use App\Models\Promotion;
use App\Support\Money;

class PromotionService
{
    /**
     * @return array{promotion: Promotion, discount_cents: int}|null
     */
    public function resolve(?string $code, int $subtotalCents): ?array
    {
        if (! $code) {
            return null;
        }

        $promotion = Promotion::query()->whereRaw('UPPER(code) = ?', [mb_strtoupper(trim($code))])->first();

        if (! $promotion || ! $promotion->is_active) {
            throw new \DomainException('Kode voucher tidak ditemukan atau tidak aktif.');
        }

        $now = now();
        if (($promotion->starts_at && $promotion->starts_at->isFuture()) || ($promotion->ends_at && $promotion->ends_at->isPast())) {
            throw new \DomainException('Voucher berada di luar periode berlaku.');
        }

        if ($promotion->isExhausted()) {
            throw new \DomainException('Kuota voucher sudah habis.');
        }

        $minimum = Money::toCents($promotion->minimum_purchase);
        if ($subtotalCents < $minimum) {
            throw new \DomainException('Minimum belanja untuk voucher ini adalah '.Money::rupiah($minimum).'.');
        }

        $discount = $promotion->type === 'percent'
            ? intdiv($subtotalCents * Money::toCents($promotion->value), 10000)
            : Money::toCents($promotion->value);

        return [
            'promotion' => $promotion,
            'discount_cents' => min($subtotalCents, max(0, $discount)),
        ];
    }
}
