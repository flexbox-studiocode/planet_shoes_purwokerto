<?php

namespace App\Services\Checkout;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Cart;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Services\Audit\AuditLogService;
use App\Services\Branch\BranchContext;
use App\Services\Cart\CartService;
use App\Services\Inventory\InventoryService;
use App\Services\Mail\OrderEmailNotifier;
use App\Services\Member\LoyaltyPointService;
use App\Services\Member\MemberBenefitService;
use App\Services\Promotion\PromotionService;
use App\Services\Shipping\ShippingAddress;
use App\Services\Shipping\ShippingService;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class CheckoutService
{
    /**
     * @param  array{recipient_name: string, recipient_phone: string, address: string, province: string, city: string, district: string, postal_code?: ?string, notes?: ?string, shipping_service: string, promotion_code?: ?string}  $data
     */
    public function __construct(
        private readonly CartService $cartService,
        private readonly PromotionService $promotionService,
        private readonly ShippingService $shippingService,
        private readonly OrderEmailNotifier $emails,
        private readonly BranchContext $branches,
    ) {}

    /**
     * Create an order from the guest cart. Every price, discount and shipping cost
     * is re-read server-side; nothing in the request is trusted for money.
     */
    public function placeOrder(array $data): Order
    {
        $cart = $this->cartService->current();

        if (! $cart || $cart->items()->count() === 0) {
            throw new \DomainException('Keranjang masih kosong.');
        }

        $address = new ShippingAddress(
            (string) $data['province'],
            (string) $data['city'],
            (string) $data['district'],
            $data['postal_code'] ?? null,
            $data['address'] ?? null,
            isset($data['latitude']) && is_numeric($data['latitude']) ? (float) $data['latitude'] : null,
            isset($data['longitude']) && is_numeric($data['longitude']) ? (float) $data['longitude'] : null,
        );

        try {
            return DB::transaction(fn () => $this->createOrder($cart, $data, $address));
        } catch (Throwable $exception) {
            Log::error('Checkout gagal.', [
                'message' => app()->environment(['local', 'testing'])
                    ? $exception->getMessage()
                    : 'Checkout failed ('.get_class($exception).')',
                'cart_id' => $cart->id,
            ]);

            throw $exception;
        }
    }

    private function createOrder(Cart $cart, array $data, ShippingAddress $address): Order
    {
        // Lock the cart row so a double submit cannot create two orders from one cart.
        $cart = Cart::query()->lockForUpdate()->findOrFail($cart->id);

        // Validate the cached shipping quote against the same rows used for totals.
        $cart->items()->orderBy('id')->lockForUpdate()->pluck('id');

        // ---- Branch ownership -------------------------------------------
        // The order's branch is taken from the cart (itself server-validated)
        // and every line is verified to belong to that single branch.
        $branch = $this->resolveBranchForCheckout($cart);

        $rate = $this->shippingService->rateByService($cart, $data['shipping_service'], $address);

        if (! $rate) {
            throw new \DomainException('Layanan pengiriman tidak valid. Hitung ulang ongkir terlebih dahulu.');
        }

        $selectedIds = $this->cartService->selectedItemIds($cart);
        $totals = $this->cartService->totals($cart, $selectedIds);

        if ($totals['lines']->isEmpty()) {
            throw new \DomainException('Tidak ada produk yang tersedia di keranjang.');
        }

        $this->assertSingleBranch($totals['lines'], $branch);

        $subtotal = $totals['subtotal_cents'];
        $promotion = null;
        $discount = 0;
        $memberDiscount = 0;
        $memberDiscountInfo = null;
        $customer = Auth::guard('customer')->user();

        // Member discount applies automatically for active members.
        if ($customer && $customer->isMember()) {
            $memberDiscountInfo = app(MemberBenefitService::class)
                ->discountFor($customer, $subtotal);
            if ($memberDiscountInfo) {
                $memberDiscount = $memberDiscountInfo['cents'];
            }
        }

        if (! empty($data['promotion_code'])) {
            $resolved = $this->promotionService->resolve($data['promotion_code'], $subtotal, $branch);

            $promotion = Promotion::query()->lockForUpdate()->find($resolved['promotion']->id);

            if (! $promotion || $promotion->isExhausted()) {
                throw new \DomainException('Kuota voucher sudah habis.');
            }

            // Atomically consume a slot — a conditional UPDATE so two concurrent
            // checkouts can't both pass the isExhausted() read above.
            if (! $promotion->consumeQuota()) {
                throw new \DomainException('Kuota voucher sudah habis.');
            }

            $discount = $resolved['discount_cents'];
        }

        $shipping = (int) $rate['cost_cents'];

        // Loyalty points redemption: only for logged-in customers with a
        // positive balance. Validate the request against the config caps up
        // front (before any rows are written); the ledger row itself is
        // written after the order exists.
        $loyalty = app(LoyaltyPointService::class);
        $loyaltyPoints = max(0, (int) ($data['loyalty_points'] ?? 0));
        $loyaltyDiscount = 0;
        if ($loyaltyPoints > 0) {
            if (! $customer) {
                throw new \DomainException('Poin hanya dapat dipakai setelah masuk sebagai pelanggan.');
            }
            $loyalty->assertRedeemable($customer, $loyaltyPoints, $subtotal);
            $loyaltyDiscount = $loyalty->discountCentsForPoints($loyaltyPoints);
        }

        $totalDiscount = min($subtotal, $discount + $memberDiscount + $loyaltyDiscount);
        $grand = max(0, $subtotal - $totalDiscount + $shipping);

        // Preserve the confirmed destination coordinate snapshot on the order so
        // later edits to saved addresses never alter historical order records.
        $rateSnapshot = array_merge($rate, array_filter([
            'destination_latitude' => $address->latitude,
            'destination_longitude' => $address->longitude,
            'destination_address' => $address->address,
            'destination_postal_code' => $address->postalCode,
        ], fn ($value) => $value !== null && $value !== ''));

        $order = Order::create([
            'customer_id' => Auth::guard('customer')->id(),
            'branch_id' => $branch?->id,
            'branch_code' => $branch?->code(),
            'order_number' => $this->uniqueOrderNumber($branch),
            'access_token' => Str::random(48),
            'recipient_name' => $data['recipient_name'],
            'recipient_phone' => $data['recipient_phone'],
            'address' => $data['address'],
            'province' => $data['province'],
            'city' => $data['city'],
            'district' => $data['district'],
            'village' => $data['village'],
            'postal_code' => $data['postal_code'] ?? null,
            'notes' => $data['notes'] ?? null,
            'subtotal' => Money::fromCents($subtotal),
            'discount_total' => Money::fromCents($totalDiscount),
            'shipping_cost' => Money::fromCents($shipping),
            'grand_total' => Money::fromCents($grand),
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
            'promotion_id' => $promotion?->id,
            'promotion_code' => $promotion?->code,
            'shipping_provider' => $rate['provider'],
            'shipping_service' => $rate['label'].($rate['is_mock'] ? ' [MOCK]' : ''),
            'shipping_rate_snapshot' => $rateSnapshot,
            'placed_at' => now(),
            'payment_deadline_at' => now()->addHours(12),
            'policy_version' => ! empty($data['terms']) ? config('policies.version') : null,
            'policy_accepted_at' => ! empty($data['terms']) ? now() : null,
        ]);

        foreach ($totals['lines'] as $line) {
            $order->items()->create([
                'product_variant_id' => $line['variant']->id,
                'product_name' => $line['product_name'],
                'sku' => $line['sku'],
                'variant_size' => $line['size'],
                'variant_color' => $line['color'],
                'unit_price' => Money::fromCents($line['unit_price_cents']),
                'quantity' => $line['item']->quantity,
                'line_total' => Money::fromCents($line['line_total_cents']),
            ]);
        }

        // Atomically reserve stock for every ordered variant before committing checkout.
        app(InventoryService::class)->reserveForOrder($order, $order->payment_deadline_at);

        if ($promotion) {
            $order->usages()->create([
                'promotion_id' => $promotion->id,
                'amount' => Money::fromCents($discount),
            ]);
            // used_count is already incremented atomically by consumeQuota().
        }

        if ($memberDiscountInfo && $customer && $memberDiscount > 0) {
            app(MemberBenefitService::class)
                ->recordDiscountClaim($customer, $order, $memberDiscountInfo['program'], $memberDiscount);
        }

        if ($loyaltyPoints > 0 && $customer) {
            $loyalty->redeemForCheckout($customer, $order, $loyaltyPoints, $subtotal);
        }

        $order->histories()->create([
            'from_status' => null,
            'to_status' => OrderStatus::PendingPayment->value,
            'note' => 'Pesanan dibuat. Batas waktu pembayaran 12 jam.',
            'changed_by' => null,
        ]);

        app(AuditLogService::class)->record(
            action: 'order.created',
            auditable: $order,
            actor: $customer,
            branchId: $order->branch_id ? (int) $order->branch_id : null,
            source: 'web',
            newValues: [
                'order_number' => $order->order_number,
                'grand_total' => (string) $order->grand_total,
                'order_status' => $order->order_status->value,
                'payment_deadline_at' => $order->payment_deadline_at?->toIso8601String(),
            ],
        );

        // Remove only the purchased (selected) items; unselected cart rows stay.
        $cart->items()->whereIn('id', collect($totals['lines'])->pluck('item.id'))->delete();
        $this->cartService->clearSelection();

        // Notifikasi email pesanan (hanya pelanggan login; kegagalan email tidak
        // membatalkan pesanan).
        $this->emails->orderCreated($order);

        return $order->load('items');
    }

    public function validateCartStillAvailable(): void
    {
        $cart = $this->cartService->current();

        if (! $cart || $cart->items()->count() === 0) {
            throw new \DomainException('Keranjang masih kosong.');
        }

        $selectedIds = $this->cartService->selectedItemIds($cart);
        foreach ($cart->items()->whereIn('id', $selectedIds)->with(['variant.product', 'variant.inventory'])->get() as $item) {
            if (! $this->cartService->isPurchasable($item->variant)) {
                throw new \DomainException('Produk '.$item->variant?->product?->name.' sedang tidak tersedia.');
            }

            if ($item->quantity > $this->cartService->available($item->variant)) {
                throw new \DomainException('Stok '.$item->variant?->sku.' tidak mencukupi.');
            }
        }
    }

    private function uniqueOrderNumber(?Branch $branch = null): string
    {
        $prefix = $branch ? 'PS-'.$branch->code().'-'.now()->format('Ymd') : 'PS-'.now()->format('Ymd');

        for ($i = 0; $i < 5; $i++) {
            $number = $prefix.'-'.strtoupper(Str::random(6));
            if (! Order::query()->where('order_number', $number)->exists()) {
                return $number;
            }
        }

        throw new \RuntimeException('Gagal membuat nomor order unik.');
    }

    /**
     * Resolve the branch this checkout belongs to. Prefer the cart's own
     * branch; if the cart has none (legacy rows), fall back to the active
     * storefront branch. Never trust a client-supplied branch.
     */
    private function resolveBranchForCheckout(Cart $cart): ?Branch
    {
        if ($cart->branch_id !== null) {
            $branch = Branch::query()->find($cart->branch_id);

            if ($branch && $branch->is_active) {
                return $branch;
            }
        }

        return $this->branches->current();
    }

    /**
     * Every cart line must belong to the same branch as the order. A mixed
     * cart (products from two branches) is rejected with a clear message.
     *
     * @param  Collection<int, array<string, mixed>>  $lines
     */
    private function assertSingleBranch(Collection $lines, ?Branch $branch): void
    {
        if (! $branch) {
            return;
        }

        $branches = [];

        foreach ($lines as $line) {
            /** @var ProductVariant $variant */
            $variant = $line['variant'];
            $lineBranchId = $variant->branch_id ?? $variant->product?->branch_id;

            if ($lineBranchId !== null && (int) $lineBranchId !== (int) $branch->id) {
                throw new \DomainException(
                    'Keranjang berisi produk dari cabang lain ('.$line['product_name'].'). Satu pesanan hanya untuk satu cabang — ganti cabang aktif atau hapus produk tersebut.'
                );
            }

            $branches[$lineBranchId] = true;
        }

        if (count($branches) > 1) {
            throw new \DomainException('Keranjang berisi produk dari lebih dari satu cabang. Satu pesanan hanya untuk satu cabang.');
        }
    }
}
