<?php

namespace App\Http\Controllers;

use App\Models\ReturnRequest;
use App\Services\Support\ReturnExchangeService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CustomerReturnController extends Controller
{
    public function __construct(private readonly ReturnExchangeService $service) {}

    public function index(Request $request): JsonResponse
    {
        $customer = $request->user('customer');

        $requests = ReturnRequest::query()
            ->with(['order:id,order_number', 'items.orderItem', 'items.replacementVariant', 'inspection'])
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->limit(50)
            ->get();

        return response()->json([
            'data' => $requests->map(fn (ReturnRequest $r) => $this->present($r))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'complaint_id' => ['nullable', 'integer', 'exists:complaints,id'],
            'type' => ['required', 'in:return,exchange'],
            'reason_category' => ['required', 'string', 'in:'.implode(',', array_keys(ReturnRequest::REASON_CATEGORIES))],
            'reason_detail' => ['required', 'string', 'min:10', 'max:2000'],
            'packaging_condition' => ['nullable', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.order_item_id' => ['required', 'integer', 'exists:order_items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'items.*.replacement_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
        ]);

        try {
            $returnRequest = $this->service->createRequest($request->user('customer'), $validated);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['return_request' => $exception->getMessage()]);
        }

        if (! $request->expectsJson()) {
            return redirect()
                ->route('customer.profile')
                ->withFragment('pengaduan')
                ->with('success', 'Pengajuan retur/penukaran '.$returnRequest->request_number.' berhasil dikirim.');
        }

        return response()->json([
            'message' => 'Pengajuan berhasil dibuat.',
            'data' => $this->present($returnRequest),
        ], 201);
    }

    public function show(Request $request, ReturnRequest $returnRequest): JsonResponse
    {
        abort_unless((int) $returnRequest->customer_id === (int) $request->user('customer')->id, 404);

        $returnRequest->load(['order:id,order_number', 'items.orderItem', 'items.replacementVariant', 'inspection', 'policy']);

        return response()->json(['data' => $this->present($returnRequest)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ReturnRequest $r): array
    {
        return [
            'id' => $r->id,
            'request_number' => $r->request_number,
            'type' => $r->type,
            'status' => $r->status,
            'status_label' => $r->statusLabel(),
            'order_number' => $r->order?->order_number,
            'reason_category' => $r->reason_category,
            'reason_detail' => $r->reason_detail,
            'price_difference' => (float) $r->price_difference,
            'return_instructions' => $r->return_instructions,
            'rejection_reason' => $r->rejection_reason,
            'exchange_courier' => $r->exchange_courier,
            'exchange_tracking_number' => $r->exchange_tracking_number,
            'manual_refund_amount' => $r->manual_refund_amount !== null ? (float) $r->manual_refund_amount : null,
            'created_at' => $r->created_at?->toIso8601String(),
            'items' => $r->items->map(fn ($item) => [
                'order_item_id' => $item->order_item_id,
                'product_name' => $item->orderItem?->product_name,
                'quantity' => $item->quantity,
                'replacement_sku' => $item->replacementVariant?->sku,
                'price_difference' => (float) $item->price_difference,
            ])->values()->all(),
        ];
    }
}
