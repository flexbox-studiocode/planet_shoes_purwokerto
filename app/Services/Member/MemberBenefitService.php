<?php

namespace App\Services\Member;

use App\Enums\InventoryMovementType;
use App\Models\Customer;
use App\Models\MemberBenefitClaim;
use App\Models\MemberBenefitProgram;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class MemberBenefitService
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * The single active member discount program, if any.
     */
    public function activeDiscountProgram(): ?MemberBenefitProgram
    {
        return MemberBenefitProgram::query()
            ->active()
            ->whereIn('type', [MemberBenefitProgram::TYPE_DISCOUNT_PERCENT, MemberBenefitProgram::TYPE_DISCOUNT_FIXED])
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Member discount for a subtotal, in cents. Members only; respects the
     * program's minimum purchase and maximum discount.
     *
     * @return array{program: MemberBenefitProgram, cents: int}|null
     */
    public function discountFor(?Customer $customer, int $subtotalCents): ?array
    {
        if (! $customer || ! $customer->isMember() || $subtotalCents <= 0) {
            return null;
        }

        $program = $this->activeDiscountProgram();
        if (! $program || $program->isExhausted()) {
            return null;
        }

        $minimum = (int) round(((float) ($program->minimum_purchase ?? 0)) * 100);
        if ($subtotalCents < $minimum) {
            return null;
        }

        $cents = $program->type === MemberBenefitProgram::TYPE_DISCOUNT_PERCENT
            ? (int) floor($subtotalCents * ((float) $program->value) / 100)
            : (int) round(((float) $program->value) * 100);

        if ($program->max_discount !== null) {
            $cents = min($cents, (int) round(((float) $program->max_discount) * 100));
        }

        return ['program' => $program, 'cents' => max(0, min($cents, $subtotalCents))];
    }

    /**
     * Record a discount claim for a placed order. Must run in a transaction;
     * the program row is locked so usage_limit cannot be double-consumed.
     */
    public function recordDiscountClaim(Customer $customer, Order $order, MemberBenefitProgram $program, int $cents): MemberBenefitClaim
    {
        $locked = MemberBenefitProgram::query()->lockForUpdate()->findOrFail($program->id);

        $perMember = $locked->per_member_limit;
        if ($perMember !== null) {
            $used = MemberBenefitClaim::query()
                ->where('member_benefit_program_id', $locked->id)
                ->where('customer_id', $customer->id)
                ->count();
            if ($used >= $perMember) {
                throw new \DomainException('Kuota diskon member untuk akun ini sudah habis.');
            }
        }

        if ($locked->usage_limit !== null && $locked->usage_limit <= 0) {
            throw new \DomainException('Kuota diskon member sudah habis.');
        }

        if ($locked->usage_limit !== null) {
            $locked->decrement('usage_limit');
        }

        return MemberBenefitClaim::create([
            'member_benefit_program_id' => $locked->id,
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'status' => MemberBenefitClaim::STATUS_USED,
            'quantity' => 1,
            'discount_amount' => Money::fromCents($cents),
        ]);
    }

    /**
     * Grant a gift accessory to a member. Atomic: locks the program row,
     * checks per-member and global quotas, then deducts accessory stock with
     * an inventory movement so the ledger stays auditable.
     */
    public function grantGift(MemberBenefitProgram $program, Customer $customer, ?User $actor, ?string $note = null): MemberBenefitClaim
    {
        if ($program->type !== MemberBenefitProgram::TYPE_GIFT) {
            throw new \DomainException('Program ini bukan program hadiah.');
        }

        return DB::transaction(function () use ($program, $customer, $actor, $note) {
            $locked = MemberBenefitProgram::query()->lockForUpdate()->findOrFail($program->id);

            if (! $locked->is_active || ($locked->ends_at && $locked->ends_at->isPast())) {
                throw new \DomainException('Program hadiah tidak aktif.');
            }

            if (! $customer->isMember()) {
                throw new \DomainException('Penerima bukan member aktif.');
            }

            $perMember = $locked->per_member_limit;
            if ($perMember !== null) {
                $granted = MemberBenefitClaim::query()
                    ->where('member_benefit_program_id', $locked->id)
                    ->where('customer_id', $customer->id)
                    ->count();
                if ($granted >= $perMember) {
                    throw new \DomainException('Member ini sudah menerima hadiah dari program tersebut.');
                }
            }

            if ($locked->usage_limit !== null && $locked->usage_limit <= 0) {
                throw new \DomainException('Kuota hadiah sudah habis.');
            }

            $variant = $locked->gift_product_variant_id
                ? ProductVariant::query()->find($locked->gift_product_variant_id)
                : null;
            if (! $variant) {
                throw new \DomainException('Aksesoris untuk hadiah belum dipilih.');
            }

            $quantity = max(1, (int) $locked->gift_quantity);
            if ($this->inventory->availableFor($variant) < $quantity) {
                throw new \DomainException('Stok aksesoris tidak mencukupi.');
            }

            $this->inventory->adjust(
                $variant,
                -$quantity,
                InventoryMovementType::GiftAllocation,
                $actor,
                'Hadiah member: '.$locked->name,
                MemberBenefitClaim::class,
            );

            if ($locked->usage_limit !== null) {
                $locked->decrement('usage_limit');
            }

            return MemberBenefitClaim::create([
                'member_benefit_program_id' => $locked->id,
                'customer_id' => $customer->id,
                'status' => MemberBenefitClaim::STATUS_GRANTED,
                'quantity' => $quantity,
                'granted_by' => $actor?->id,
                'note' => $note,
            ]);
        });
    }

    public function markDelivered(MemberBenefitClaim $claim): MemberBenefitClaim
    {
        $claim->update(['status' => MemberBenefitClaim::STATUS_DELIVERED]);

        return $claim->refresh();
    }
}
