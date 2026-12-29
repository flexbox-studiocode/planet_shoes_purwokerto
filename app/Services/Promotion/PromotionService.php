<?php

namespace App\Services\Promotion;

use App\Models\Branch;
use App\Models\Promotion;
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

        if (! $promotion || ! $promotion->is_active) {
            throw new \DomainException('Kode voucher tidak ditemukan atau tidak aktif.');
        }

        if ($branch !== null && ! $this->appliesToBranch($promotion, $branch)) {
            throw new \DomainException('Voucher ini hanya berlaku di cabang lain.');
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
