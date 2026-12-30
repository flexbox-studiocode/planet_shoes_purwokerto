<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\Shipping\InstantDeliveryProvider;
use App\Services\Shipping\InstantDeliveryShipmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Instant Planet Shoes Purwokerto operational CMS.
 * Strictly accessible only to Super Admin and Purwokerto admins — NEVER Purbalingga.
 */
class InstantDeliveryController extends Controller
{
    public function __construct(private readonly InstantDeliveryShipmentService $instantService) {}

    private function guardPurwokertoAccess(Request $request): Branch
    {
        $user = $request->user();
        abort_unless($user && $user->canManage('view-instant-delivery'), 403, 'Anda tidak memiliki akses ke layanan Instant Planet Shoes.');
        abort_if($user->isPurbalinggaAdmin(), 403, 'Admin Purbalingga tidak dapat mengakses layanan Instant Planet Shoes.');

        $purwokerto = Branch::query()->where('slug', Branch::PURWOKERTO)->firstOrFail();
        if (! $user->isSuperAdmin() && (int) $user->branch_id !== (int) $purwokerto->id) {
            abort(403, 'Layanan Instant hanya tersedia untuk cabang Purwokerto.');
        }

        return $purwokerto;
    }

    public function index(Request $request): View
    {
        $purwokerto = $this->guardPurwokertoAccess($request);

        $orders = Order::query()
            ->with(['shipment', 'branch'])
            ->where('branch_id', $purwokerto->id)
            ->where(function ($q) {
                $q->where('shipping_service', InstantDeliveryProvider::SERVICE)
                    ->orWhere('shipping_provider', 'planet-shoes-instant');
            })
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q')->trim().'%';
                $query->where(fn ($q) => $q->where('order_number', 'like', $term)
                    ->orWhere('recipient_name', 'like', $term)
                    ->orWhereHas('shipment', fn ($s) => $s->where('assigned_courier_name', 'like', $term)));
            })
            ->when($request->filled('instant_status'), function ($query) use ($request) {
                $st = (string) $request->string('instant_status');
                if ($st === Shipment::INSTANT_PENDING) {
                    $query->where(fn ($q) => $q->whereDoesntHave('shipment')
                        ->orWhereHas('shipment', fn ($s) => $s->whereNull('shipping_status')->orWhere('shipping_status', Shipment::INSTANT_PENDING)));
                } else {
                    $query->whereHas('shipment', fn ($s) => $s->where('shipping_status', $st));
                }
            })
            ->latest('placed_at')
            ->paginate(20)
            ->withQueryString();

        return view('admin.instant.index', [
            'branch' => $purwokerto,
            'orders' => $orders,
            'statusLabels' => Shipment::INSTANT_STATUS_LABELS,
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $purwokerto = $this->guardPurwokertoAccess($request);
        abort_unless($request->user()->canManage('manage-instant-delivery'), 403);

        $data = $request->validate([
            'instant_delivery_enabled' => ['nullable', 'boolean'],
            'instant_delivery_radius_km' => ['required', 'integer', 'min:1', 'max:50'],
            'instant_open_time' => ['nullable', 'date_format:H:i'],
            'instant_close_time' => ['nullable', 'date_format:H:i'],
            'instant_cutoff_time' => ['nullable', 'date_format:H:i'],
            'instant_eta_text' => ['nullable', 'string', 'max:120'],
        ], [
            'instant_delivery_radius_km.min' => 'Radius minimal 1 km.',
            'instant_delivery_radius_km.max' => 'Radius maksimal 50 km.',
            'instant_open_time.date_format' => 'Jam buka harus berformat JJ:MM (contoh 09:00).',
            'instant_close_time.date_format' => 'Jam tutup harus berformat JJ:MM (contoh 20:00).',
            'instant_cutoff_time.date_format' => 'Batas pesan harus berformat JJ:MM (contoh 19:30).',
        ]);

        // Never allow Purbalingga to be enabled; only Purwokerto settings are updated
        // and instant_config_version is incremented so all rate caches immediately invalidate.
        $purwokerto->update([
            'instant_delivery_enabled' => $request->boolean('instant_delivery_enabled'),
            'instant_delivery_radius_km' => (int) $data['instant_delivery_radius_km'],
            'instant_open_time' => filled($data['instant_open_time'] ?? null) ? $data['instant_open_time'] : null,
            'instant_close_time' => filled($data['instant_close_time'] ?? null) ? $data['instant_close_time'] : null,
            'instant_cutoff_time' => filled($data['instant_cutoff_time'] ?? null) ? $data['instant_cutoff_time'] : null,
            'instant_eta_text' => filled($data['instant_eta_text'] ?? null) ? trim((string) $data['instant_eta_text']) : null,
            'instant_config_version' => ((int) ($purwokerto->instant_config_version ?: 1)) + 1,
        ]);

        return back()->with('success', 'Pengaturan Instant Planet Shoes Purwokerto diperbarui dan cache tarif telah disegarkan.');
    }

    public function show(Request $request, Order $order): View
    {
        $purwokerto = $this->guardPurwokertoAccess($request);
        abort_unless((int) $order->branch_id === (int) $purwokerto->id && $this->instantService->isInstantOrder($order), 404);

        $order->load(['items', 'shipment.trackingHistories.actor', 'branch']);
        $currentStatus = $order->shipment?->shipping_status ?: Shipment::INSTANT_PENDING;
        $allowedTransitions = $this->instantService->allowedTransitions($currentStatus);

        return view('admin.instant.show', [
            'branch' => $purwokerto,
            'order' => $order,
            'shipment' => $order->shipment,
            'currentStatus' => $currentStatus,
            'allowedTransitions' => $allowedTransitions,
            'statusLabels' => Shipment::INSTANT_STATUS_LABELS,
        ]);
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $purwokerto = $this->guardPurwokertoAccess($request);
        abort_unless($request->user()->canManage('manage-instant-delivery'), 403);
        abort_unless((int) $order->branch_id === (int) $purwokerto->id && $this->instantService->isInstantOrder($order), 404);

        $data = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', array_keys(Shipment::INSTANT_STATUS_LABELS))],
            'assigned_courier_name' => ['nullable', 'string', 'max:120'],
            'assigned_courier_phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{0,32}$/'],
            'note' => ['nullable', 'string', 'max:500'],
            'handover_proof' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.InstantDeliveryShipmentService::PROOF_MAX_KB],
        ]);

        try {
            $this->instantService->transition($order, $request->user(), $data, $request->file('handover_proof'));
        } catch (\DomainException $exception) {
            return back()->withInput()->withErrors(['instant' => $exception->getMessage()]);
        }

        return redirect()->route('admin.instant.show', $order)->with('success', 'Status pengantaran Instant berhasil diperbarui.');
    }

    public function handoverProof(Request $request, Order $order): StreamedResponse
    {
        $purwokerto = $this->guardPurwokertoAccess($request);
        abort_unless((int) $order->branch_id === (int) $purwokerto->id && $this->instantService->isInstantOrder($order), 404);

        $shipment = $order->shipment;
        abort_unless($shipment && $shipment->handover_proof_path, 404);

        $disk = Storage::disk(InstantDeliveryShipmentService::PROOF_DISK);
        abort_unless($disk->exists($shipment->handover_proof_path), 404);

        return $disk->response(
            $shipment->handover_proof_path,
            $shipment->handover_proof_original_name ?: basename($shipment->handover_proof_path),
            [
                'Content-Type' => $shipment->handover_proof_mime ?: 'image/jpeg',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
