<?php

namespace App\Services\Promotion;

use App\Models\Branch;
use App\Models\Promotion;
use App\Models\PromotionUsage;
use App\Support\Money;

class PromotionService
{
    /**
     * Resolve a voucher code for a checkout in the given branch.
     *
     * A promotion belongs to a branch (promotions.branch_id). It is only valid
     * for that branch, unless it is explicitly flagged `applies_to_all_branches`.
     * Passing a null branch (legacy contexts) skips the branch check.
     *
     * @return array{promotion: Promotion, discount_cents: int}|null
     */
    public function resolve(?string $code, int $subtotalCents, ?Branch $branch = null): ?array
    {
        if (! $code) {
            return null;
        }

        $promotion = Promotion::query()->whereRaw('UPPER(code) = ?', [mb_strtoupper(trim($code))])->first();

        if (! $promotion) {
            throw new \DomainException('Kode voucher tidak ditemukan.');
        }

        if (! $promotion->is_active) {
            throw new \DomainException('Voucher ini sedang tidak aktif.');
        }

        if ($branch !== null && ! $this->appliesToBranch($promotion, $branch)) {
            throw new \DomainException('Voucher ini hanya berlaku di cabang lain atau produk tertentu.');
        }

        $now = now();
        if ($promotion->starts_at && $promotion->starts_at->isFuture()) {
            throw new \DomainException('Voucher ini belum mulai berlaku.');
        }
        if ($promotion->ends_at && $promotion->ends_at->isPast()) {
            throw new \DomainException('Voucher ini sudah kedaluwarsa.');
        }

        if ($promotion->isExhausted()) {
            throw new \DomainException('Kuota voucher sudah habis.');
        }

        $minimum = Money::toCents($promotion->minimum_purchase);
        if ($subtotalCents < $minimum) {
            throw new \DomainException('Minimum belanja untuk voucher ini adalah '.Money::rupiah($minimum).'.');
        }

        // Per-customer limits are not modelled in the current schema; if one is
        // ever attached to the promotion payload, reject it explicitly here
        // instead of silently allowing unlimited use.
        $userLimit = (int) ($promotion->getAttribute('per_customer_limit') ?? 0);
        if ($userLimit > 0) {
            $customerId = auth('customer')->id();
            $used = $customerId
                ? PromotionUsage::query()
                    ->where('promotion_id', $promotion->id)
                    ->whereHas('order', fn ($query) => $query->where('customer_id', $customerId))
                    ->count()
                : 0;
            if ($used >= $userLimit) {
                throw new \DomainException('Batas penggunaan voucher ini untuk akunmu sudah tercapai.');
            }
        }

        $discount = $promotion->type === 'percent'
            ? intdiv($subtotalCents * Money::toCents($promotion->value), 10000)
            : Money::toCents($promotion->value);

        return [
            'promotion' => $promotion,
            'discount_cents' => min($subtotalCents, max(0, $discount)),
        ];
    }

    /**
     * Whether a promotion is usable in the given branch.
     */
    public function appliesToBranch(Promotion $promotion, Branch $branch): bool
    {
        if ($promotion->applies_to_all_branches) {
            return true;
        }

        // A promotion with no branch (legacy global) is usable everywhere.
        if ($promotion->branch_id === null) {
            return true;
        }

        return (int) $promotion->branch_id === (int) $branch->id;
    }
}
