<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\Concerns\RendersStorefrontPage;
use App\Models\ProductVariant;
use App\Services\Cart\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CartController extends Controller
{
    use RendersStorefrontPage;

    public function __construct(private readonly CartService $cart) {}

    public function index(Request $request): Response
    {
        $cart = $this->cart->current();
        $totals = $this->cart->totals($cart);
        // Retain unavailable rows in the presentation so customers can remove
        // them. Checkout totals and stock validation continue to use CartService.
        $unavailable = $cart?->items()
            ->with(['variant.product.category', 'variant.product.images', 'variant.inventory'])
            ->get()
            ->reject(fn ($item) => $this->cart->isPurchasable($item->variant))
            ->values() ?? collect();

        return $this->renderStorefront('cart', 'cart', $request, [
            'cartTotals' => $totals + ['unavailable_items' => $unavailable],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        $variant = ProductVariant::query()->with(['product.category', 'inventory'])->findOrFail($data['variant_id']);

        try {
            $this->cart->add($variant, $data['quantity']);
        } catch (\DomainException $exception) {
            return back()->withErrors(['cart' => $exception->getMessage()])->withInput();
        }

        return redirect()->route('cart')->with('success', $variant->product->name.' ditambahkan ke keranjang.');
    }

    public function update(Request $request, int $item): RedirectResponse
    {
        $cart = $this->cart->current();
        $cartItem = $cart?->items()->whereKey($item)->first();

        abort_unless($cartItem, 404);

        $data = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:99']]);

        try {
            $this->cart->update($cartItem, $data['quantity']);
        } catch (\DomainException $exception) {
            return back()->withErrors(['cart' => $exception->getMessage()]);
        }

        return redirect()->route('cart')->with('success', 'Jumlah produk diperbarui.');
    }

    public function destroy(int $item): RedirectResponse
    {
        $cart = $this->cart->current();
        $cartItem = $cart?->items()->whereKey($item)->first();

        abort_unless($cartItem, 404);
        $cartItem->delete();

        return redirect()->route('cart')->with('success', 'Produk dihapus dari keranjang.');
    }

    public function clear(): RedirectResponse
    {
        $this->cart->clear();

        return redirect()->route('cart')->with('success', 'Keranjang dikosongkan.');
    }
}
