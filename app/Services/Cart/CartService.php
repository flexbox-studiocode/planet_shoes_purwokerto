<?php

namespace App\Services\Cart;

use App\Enums\ProductStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CartService
{
    private const SESSION_KEY = 'guest_cart_token';

    public function current(bool $create = false): ?Cart
    {
        $token = session(self::SESSION_KEY);

        if (! $token) {
            if (! $create) {
                return null;
            }

            $token = Str::random(48);
            session([self::SESSION_KEY => $token]);
        }

        $cart = Cart::query()->where('token', $token)->first();

        if ($cart && $cart->expires_at && $cart->expires_at->isPast()) {
            $cart->items()->delete();
            $cart->delete();
            $cart = null;
        }

        if (! $cart && $create) {
            $cart = Cart::create([
                'token' => $token,
                'expires_at' => now()->addDays(30),
            ]);
        }

        if ($cart) {
            $cart->update(['expires_at' => now()->addDays(30)]);
        }

        return $cart;
    }

    public function add(ProductVariant $variant, int $quantity): CartItem
    {
        $this->assertPurchasable($variant, $quantity);
        $cart = $this->current(create: true);

        return DB::transaction(function () use ($cart, $variant, $quantity) {
            $item = CartItem::query()
                ->where('cart_id', $cart->id)
                ->where('product_variant_id', $variant->id)
                ->lockForUpdate()
                ->first();

            $newQuantity = min(99, ($item?->quantity ?? 0) + $quantity);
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
     * @return Collection<int, array{item: CartItem, variant: ProductVariant, product_name: string, sku: string, size: string, color: ?string, unit_price_cents: int, line_total_cents: int}>
     */
    /** Return selected cart item IDs, or all IDs when no selection exists. */
    public function selectedItemIds(?Cart $cart = null): array
    {
        $cart ??= $this->current();
        if (! $cart) return [];

        $stored = session('cart_selection');
        $all = $cart->items()->pluck('id')->all();
        // No selection saved yet, or it belongs to a previous cart: everything is selected.
        if (! is_array($stored) || ($stored['cart_id'] ?? null) !== $cart->id) return $all;

        $ids = array_values(array_filter(array_map('intval', (array) ($stored['item_ids'] ?? []))));
        if ($ids === []) return [];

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
        if (! is_array($stored) || ($stored['cart_id'] ?? null) !== ($cart?->id ?? null)) return;

        $this->setSelection(array_values(array_diff(array_map('intval', (array) ($stored['item_ids'] ?? [])), [$itemId])), $cart);
    }

    public function lines(?Cart $cart = null, ?array $itemIds = null): Collection
    {
        $cart ??= $this->current();

        if (! $cart) {
            return collect();
        }

        $query = $cart->items()->with(['variant.product.category', 'variant.inventory']);
        if ($itemIds !== null) $query->whereIn('id', $itemIds);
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
     * @return array{lines: Collection, quantity: int, subtotal_cents: int, retail_cents: int, discount_cents: int}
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

        return [
            'lines' => $lines,
            'quantity' => $quantity,
            'subtotal_cents' => $subtotal,
            'retail_cents' => $retail,
            'discount_cents' => max(0, $retail - $subtotal),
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
        return (int) ($variant->inventory?->quantity_on_hand ?? 0);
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
}
