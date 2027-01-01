<?php

namespace App\Services\Cart;

use App\Enums\ProductStatus;
use App\Models\Branch;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Services\Branch\BranchContext;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Per-branch cart service.
 *
 * One cart exists per (identity, branch) pair:
 *   - Guest  → session token + branch (token is random & server-issued).
 *   - Login  → the customer's server-side cart for that branch.
 *
 * Switching branches never deletes or merges carts: the customer simply gets
 * a different cart row for the other branch. A customer can hold an
 * independent cart in Purwokerto and Purbalingga at the same time.
 */
class CartService
{
    /** Session key for the guest cart token (one token, reused across branches). */
    private const SESSION_KEY = 'guest_cart_token';

    public function __construct(private readonly BranchContext $branches) {}

    /**
     * The cart for the current identity and the given (or active) branch.
     */
    public function current(bool $create = false, ?Branch $branch = null): ?Cart
    {
        $branch ??= $this->branches->current();

        $customerId = Auth::guard('customer')->id();

        if ($customerId) {
            $cart = $this->customerCart((int) $customerId, $branch, $create);

            if ($cart) {
                return $cart;
            }

            // A logged-in customer with no branch cart yet: fall back to a
            // pre-existing guest token cart for this branch so an in-session
            // "add to cart then login" flow never loses items.
            return $this->guestCart($branch, false);
        }

        return $this->guestCart($branch, $create);
    }

    private function customerCart(int $customerId, ?Branch $branch, bool $create): ?Cart
    {
        $query = Cart::query()->where('customer_id', $customerId);

        // A customer cart is scoped to a branch. When no branch exists (e.g.
        // legacy/anon contexts) we still key by branch_id IS NULL.
        $branch ? $query->where('branch_id', $branch->id) : $query->whereNull('branch_id');

        $cart = $query->first();

        if (! $cart && $create) {
            $cart = Cart::create([
                'customer_id' => $customerId,
                'branch_id' => $branch?->id,
                'token' => $this->freshToken(),
                'expires_at' => now()->addDays(90),
            ]);
        }

        return $this->touch($cart);
    }

    private function guestCart(?Branch $branch, bool $create): ?Cart
    {
        $token = session(self::SESSION_KEY);

        if (! $token) {
            if (! $create) {
                return null;
            }

            $token = $this->freshToken();
            session([self::SESSION_KEY => $token]);
        }

        $query = Cart::query()
            ->whereNull('customer_id')
            ->where('token', $token);

        $branch ? $query->where('branch_id', $branch->id) : $query->whereNull('branch_id');

        $cart = $query->first();

        // Legacy compatibility: a token cart created before branch scoping has
        // branch_id = null. When we have a branch and no branch cart exists yet,
        // adopt that legacy row rather than silently dropping the customer's
        // items. It is re-tagged with the active branch.
        if (! $cart && $branch) {
            $legacy = Cart::query()
                ->whereNull('customer_id')
                ->where('token', $token)
                ->whereNull('branch_id')
                ->first();

            if ($legacy) {
                $legacy->update(['branch_id' => $branch->id]);
                $cart = $legacy;
            }
        }

        if (! $cart && $create) {
            $cart = Cart::create([
                'branch_id' => $branch?->id,
                'token' => $token,
                'expires_at' => now()->addDays(30),
            ]);
        }

        return $this->touch($cart);
    }

    private function touch(?Cart $cart): ?Cart
    {
        if (! $cart) {
            return null;
        }

        if ($cart->expires_at && $cart->expires_at->isPast()) {
            $cart->items()->delete();
            $cart->delete();

            return null;
        }

        $cart->update(['expires_at' => now()->addDays($cart->customer_id ? 90 : 30)]);

        return $cart;
    }

    private function freshToken(): string
    {
        return Str::random(48);
    }

    /**
     * Move a guest cart's items into the customer's cart for the same branch
     * after login — but ONLY for that branch, and never merging across
     * branches. Called once on login.
     */
    public function adoptGuestCart(int $customerId, Branch $branch): void
    {
        $token = session(self::SESSION_KEY);

        if (! $token) {
            return;
        }

        $guestCart = Cart::query()
            ->whereNull('customer_id')
            ->where('branch_id', $branch->id)
            ->where('token', $token)
            ->first();

        if (! $guestCart || $guestCart->items()->count() === 0) {
            return;
        }

        DB::transaction(function () use ($guestCart, $customerId, $branch) {
            $customerCart = Cart::query()
                ->where('customer_id', $customerId)
                ->where('branch_id', $branch->id)
                ->lockForUpdate()
                ->first();

            if (! $customerCart) {
                $customerCart = Cart::create([
                    'customer_id' => $customerId,
                    'branch_id' => $branch->id,
                    'token' => $this->freshToken(),
                    'expires_at' => now()->addDays(90),
                ]);
            }

            foreach ($guestCart->items()->get() as $item) {
                $existing = CartItem::query()
                    ->where('cart_id', $customerCart->id)
                    ->where('product_variant_id', $item->product_variant_id)
                    ->first();

                if ($existing) {
                    $existing->update(['quantity' => min(99, $existing->quantity + $item->quantity)]);
                } else {
                    CartItem::create([
                        'cart_id' => $customerCart->id,
                        'product_variant_id' => $item->product_variant_id,
                        'quantity' => $item->quantity,
                    ]);
                }
            }

            $guestCart->items()->delete();
            $guestCart->delete();
        });
    }

    public function buyNow(ProductVariant $variant, int $quantity): ?CartItem
    {
        $branch = $this->branches->current();
        $this->assertBranchOwnership($variant, $branch);
        $this->assertPurchasable($variant, $quantity);

        if (! auth('customer')->check()) {
            session(['pending_buy_now' => ['variant_id' => $variant->id, 'quantity' => $quantity]]);

            return null;
        }

        $item = $this->add($variant, $quantity, $branch, replaceQuantity: true);
        $this->setSelection([$item->id]);
        session()->forget('pending_buy_now');

        return $item;
    }

    public function resumeBuyNow(): void
    {
        $pending = session()->pull('pending_buy_now');
        if (! $pending) {
            return;
        }

        $variant = ProductVariant::with(['product.category', 'inventory'])->find($pending['variant_id']);
        if (! $variant) {
            throw new \DomainException('Varian produk tidak tersedia lagi.');
        }
        $this->buyNow($variant, $pending['quantity']);
    }

    public function add(ProductVariant $variant, int $quantity, ?Branch $branch = null, bool $replaceQuantity = false): CartItem
    {
        // The branch that owns the variant is authoritative: a variant can only
        // ever land in its own branch's cart, no matter which tab the customer
        // sent the request from.
        $branch ??= $this->branchOf($variant) ?? $this->branches->current();
        $this->assertBranchOwnership($variant, $branch);
        $this->assertPurchasable($variant, $quantity);

        $cart = $this->current(create: true, branch: $branch);

        return DB::transaction(function () use ($cart, $variant, $quantity, $replaceQuantity) {
            $item = CartItem::query()
                ->where('cart_id', $cart->id)
                ->where('product_variant_id', $variant->id)
                ->lockForUpdate()
                ->first();

            $newQuantity = $replaceQuantity ? $quantity : min(99, ($item?->quantity ?? 0) + $quantity);
            $this->assertPurchasable($variant, $newQuantity);

            if ($item) {
                $item->update(['quantity' => $newQuantity]);

                return $item;
            }

            return CartItem::create([
                'cart_id' => $cart->id,
                'product_variant_id' => $variant->id,
                'quantity' => $newQuantity,
            ]);
        });
    }

    public function update(CartItem $item, int $quantity): void
    {
        if ($quantity < 1) {
            $item->delete();

            return;
        }

        $this->assertPurchasable($item->variant, $quantity);
        $item->update(['quantity' => min(99, $quantity)]);
    }

    public function clear(?Cart $cart = null): void
    {
        ($cart ?? $this->current())?->items()->delete();
    }

    /**
     * Return selected cart item IDs, or all IDs when no selection exists.
     */
    public function selectedItemIds(?Cart $cart = null): array
    {
        $cart ??= $this->current();
        if (! $cart) {
            return [];
        }

        $stored = session('cart_selection');
        $all = $cart->items()->pluck('id')->all();
        // No selection saved yet, or it belongs to a previous cart: everything is selected.
        if (! is_array($stored) || ($stored['cart_id'] ?? null) !== $cart->id) {
            return $all;
        }

        $ids = array_values(array_filter(array_map('intval', (array) ($stored['item_ids'] ?? []))));
        if ($ids === []) {
            return [];
        }

        $valid = $cart->items()->whereIn('id', $ids)->pluck('id')->all();

        // Stored ids all vanished (items removed): treat as no selection.
        return $valid === [] ? $all : $valid;
    }

    public function setSelection(array $ids, ?Cart $cart = null): void
    {
        $cart ??= $this->current();
        $valid = $cart ? $cart->items()->whereIn('id', $ids)->pluck('id')->all() : [];
        session(['cart_selection' => [
            'cart_id' => $cart?->id,
            'item_ids' => array_values(array_map('intval', $valid)),
        ]]);
    }

    public function clearSelection(): void
    {
        session()->forget('cart_selection');
    }

    /** Drop a deleted row from the stored selection. */
    public function pruneSelection(int $itemId, ?Cart $cart = null): void
    {
        $cart ??= $this->current();
        $stored = session('cart_selection');
        if (! is_array($stored) || ($stored['cart_id'] ?? null) !== ($cart?->id ?? null)) {
            return;
        }

        $this->setSelection(array_values(array_diff(array_map('intval', (array) ($stored['item_ids'] ?? [])), [$itemId])), $cart);
    }

    public function lines(?Cart $cart = null, ?array $itemIds = null): Collection
    {
        $cart ??= $this->current();

        if (! $cart) {
            return collect();
        }

        $query = $cart->items()->with(['variant.product.category', 'variant.inventory']);
        if ($itemIds !== null) {
            $query->whereIn('id', $itemIds);
        }
        $items = $query->get();

        return $items->filter(fn (CartItem $item) => $this->isPurchasable($item->variant))
            ->map(function (CartItem $item) {
                $variant = $item->variant;
                $unit = Money::toCents($variant->price);

                return [
                    'item' => $item,
                    'variant' => $variant,
                    'product_name' => $variant->product->name,
                    'sku' => $variant->sku,
                    'size' => $variant->size,
                    'color' => $variant->color,
                    'unit_price_cents' => $unit,
                    'line_total_cents' => $unit * $item->quantity,
                ];
            })->values();
    }

    /**
     * @return array{lines: Collection, quantity: int, subtotal_cents: int, retail_cents: int, discount_cents: int, discount_percent: int}
     */
    public function totals(?Cart $cart = null, ?array $itemIds = null): array
    {
        $lines = $this->lines($cart, $itemIds);
        $subtotal = 0;
        $retail = 0;
        $quantity = 0;

        foreach ($lines as $line) {
            $quantity += $line['item']->quantity;
            $subtotal += $line['line_total_cents'];
            $retailPrice = Money::toCents($line['variant']->compare_at_price ?: $line['variant']->price);
            $retail += $retailPrice * $line['item']->quantity;
        }

        $discount = max(0, $retail - $subtotal);

        return [
            'lines' => $lines,
            'quantity' => $quantity,
            'subtotal_cents' => $subtotal,
            'retail_cents' => $retail,
            'discount_cents' => $discount,
            'discount_percent' => $retail > 0 && $discount > 0 ? intdiv($discount * 100, $retail) : 0,
        ];
    }

    public function isPurchasable(?ProductVariant $variant): bool
    {
        return $variant
            && $variant->is_active
            && $variant->product
            && $variant->product->status === ProductStatus::Active
            && $variant->product->category?->is_active
            && $this->available($variant) > 0;
    }

    public function available(ProductVariant $variant): int
    {
        $inventory = $variant->inventory;

        if (! $inventory) {
            return 0;
        }

        return max(0, (int) $inventory->quantity_on_hand - (int) ($inventory->quantity_reserved ?? 0));
    }

    private function assertPurchasable(ProductVariant $variant, int $quantity): void
    {
        if (! $this->isPurchasable($variant)) {
            throw new \DomainException('Produk atau varian ini sedang tidak tersedia.');
        }

        if ($quantity < 1 || $quantity > 99) {
            throw new \DomainException('Jumlah produk harus antara 1 dan 99.');
        }

        if ($this->available($variant) < $quantity) {
            throw new \DomainException('Stok tidak mencukupi untuk ukuran yang dipilih.');
        }
    }

    /**
     * A variant may only be added to a cart belonging to the branch that owns
     * it. Prevents a Purwokerto cart from receiving a Purbalingga variant.
     */
    private function assertBranchOwnership(ProductVariant $variant, ?Branch $branch): void
    {
        if (! $branch) {
            return;
        }

        $variantBranch = $this->branchIdOf($variant);

        if ($variantBranch !== null && (int) $variantBranch !== (int) $branch->id) {
            throw new \DomainException('Produk ini berasal dari cabang lain. Ganti cabang aktif untuk membelinya.');
        }
    }

    /**
     * The branch id that owns a variant (variant row first, then its product).
     */
    public function branchIdOf(ProductVariant $variant): ?int
    {
        $id = $variant->branch_id ?? $variant->product?->branch_id;

        return $id !== null ? (int) $id : null;
    }

    /**
     * The branch model owning a variant, or null for legacy unassigned rows.
     */
    public function branchOf(ProductVariant $variant): ?Branch
    {
        $id = $this->branchIdOf($variant);

        return $id !== null ? Branch::query()->find($id) : null;
    }
}
