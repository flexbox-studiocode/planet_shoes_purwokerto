<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\Concerns\RendersStorefrontPage;
use App\Models\ProductVariant;
use App\Services\Cart\CartService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CartController extends Controller
{
    use RendersStorefrontPage;

    public function __construct(private readonly CartService $cart) {}

    public function index(Request $request): Response|JsonResponse
    {
        $cart = $this->cart->current();
        $totals = $this->cart->totals($cart);
        $selectedIds = $this->cart->selectedItemIds($cart);
        $selectedTotals = $this->cart->totals($cart, $selectedIds);
        // Retain unavailable rows in the presentation so customers can remove
        // them. Checkout totals and stock validation continue to use CartService.
        $unavailable = $cart?->items()
            ->with(['variant.product.category', 'variant.product.images', 'variant.inventory'])
            ->get()
            ->reject(fn ($item) => $this->cart->isPurchasable($item->variant))
            ->values() ?? collect();

        if ($request->expectsJson()) {
            return response()->json($this->cartPayload());
        }

        $products = new EloquentCollection($totals['lines']->pluck('variant.product')->filter()->all());
        $products->loadMissing('images');
        $totals['lines'] = $totals['lines']->map(function (array $line) {
            $line['thumbnail'] = $line['variant']->product->thumbnailForColor($line['color']);

            return $line;
        });

        return $this->renderStorefront('cart', 'cart', $request, [
            'cartTotals' => $totals + [
                'unavailable_items' => $unavailable,
                'selected_ids' => $selectedIds,
                'selected' => $selectedTotals,
            ],
        ]);
    }

    /**
     * Add a variant to the cart.
     *
     * AJAX callers (Accept: application/json) receive a JSON payload with the
     * cart quantity and line details, while classic form posts keep the
     * redirect + flash behaviour.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'buy_now' => ['nullable', 'boolean'],
        ]);

        $variant = ProductVariant::query()->with(['product.category', 'inventory'])->findOrFail($data['variant_id']);

        try {
            $item = $request->boolean('buy_now')
                ? $this->cart->buyNow($variant, $data['quantity'])
                : $this->cart->add($variant, $data['quantity']);
        } catch (\DomainException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            return back()->withErrors(['cart' => $exception->getMessage()])->withInput();
        }

        if (! $item) {
            return $request->expectsJson()
                ? response()->json(['login_required' => true])
                : redirect()->route('checkout.login');
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $variant->product->name.' ditambahkan ke keranjang.',
                'item' => [
                    'id' => $item->id,
                    'variant_id' => $variant->id,
                    'quantity' => $item->quantity,
                ],
                'quantity' => $this->cart->totals()['quantity'],
                'selected_ids' => $this->cart->selectedItemIds(),
                'totals' => $this->cartPayload(),
            ]);
        }

        if ($request->boolean('buy_now')) {
            return redirect()->route('checkout.show');
        }

        return redirect()->route('cart')->with('success', $variant->product->name.' ditambahkan ke keranjang.');
    }

    public function update(Request $request, int $item): RedirectResponse|JsonResponse
    {
        $cart = $this->cart->current();
        $cartItem = $cart?->items()->whereKey($item)->first();

        abort_unless($cartItem, 404);

        $data = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:99']]);

        try {
            $this->cart->update($cartItem, $data['quantity']);
        } catch (\DomainException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            return back()->withErrors(['cart' => $exception->getMessage()]);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Jumlah produk diperbarui.',
                'quantity' => $this->cart->totals()['quantity'],
                'totals' => $this->cartPayload(),
            ]);
        }

        return redirect()->route('cart')->with('success', 'Jumlah produk diperbarui.');
    }

    public function destroy(Request $request, int $item): RedirectResponse|JsonResponse
    {
        $cart = $this->cart->current();
        $cartItem = $cart?->items()->whereKey($item)->first();

        abort_unless($cartItem, 404);
        $cartItem->delete();
        $this->cart->pruneSelection($cartItem->id, $cart);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Produk dihapus dari keranjang.',
                'quantity' => $this->cart->totals()['quantity'],
                'totals' => $this->cartPayload(),
            ]);
        }

        return redirect()->route('cart')->with('success', 'Produk dihapus dari keranjang.');
    }

    public function select(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['items' => ['array'], 'items.*' => ['integer']]);
        $this->cart->setSelection($data['items'] ?? []);
        $payload = ['message' => 'Pilihan produk diperbarui.', 'items' => $this->cart->selectedItemIds()];

        return $request->expectsJson() ? response()->json($payload) : back();
    }

    public function clear(Request $request): RedirectResponse|JsonResponse
    {
        $this->cart->clear();
        $this->cart->clearSelection();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Keranjang dikosongkan.',
                'quantity' => 0,
                'totals' => $this->cartPayload(),
            ]);
        }

        return redirect()->route('cart')->with('success', 'Keranjang dikosongkan.');
    }

    /**
     * Snapshot of the server-side cart used by the storefront AJAX layer.
     *
     * @return array{items: array<int, array<string, mixed>>, quantity: int, subtotal_cents: int, retail_cents: int, discount_cents: int, discount_percent: int}
     */
    private function cartPayload(): array
    {
        $totals = $this->cart->totals();

        return [
            'items' => $totals['lines']->map(fn (array $line) => [
                'id' => $line['item']->id,
                'variant_id' => $line['variant']->id,
                'product_name' => $line['product_name'],
                'sku' => $line['sku'],
                'size' => $line['size'],
                'color' => $line['color'],
                'quantity' => $line['item']->quantity,
                'unit_price_cents' => $line['unit_price_cents'],
                'line_total_cents' => $line['line_total_cents'],
            ])->values()->all(),
            'quantity' => $totals['quantity'],
            'subtotal_cents' => $totals['subtotal_cents'],
            'retail_cents' => $totals['retail_cents'],
            'discount_cents' => $totals['discount_cents'],
            'discount_percent' => $totals['discount_percent'],
        ];
    }
}
