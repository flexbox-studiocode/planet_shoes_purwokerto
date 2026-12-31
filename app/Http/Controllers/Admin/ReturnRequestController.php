<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Category;
use App\Models\ReturnPolicy;
use App\Models\ReturnRequest;
use App\Models\StoreSetting;
use App\Services\Audit\AuditLogService;
use App\Services\Branch\BranchScope;
use App\Services\Support\ReturnExchangeService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReturnRequestController extends Controller
{
    public function __construct(
        private readonly ReturnExchangeService $service,
        private readonly BranchScope $scope,
    ) {}

    public function index(Request $request): View
    {
        $branchId = $this->scope->activeBranchId($request, $request->user());

        $requests = ReturnRequest::query()
            ->with(['customer:id,name,email', 'order:id,order_number', 'branch:id,name', 'items'])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.returns.index', [
            'requests' => $requests,
            'whatsappNumber' => StoreSetting::getValue('support_whatsapp_number', ''),
        ]);
    }

    public function show(Request $request, ReturnRequest $returnRequest): View
    {
        $this->scope->authorize($request->user(), $returnRequest->branch_id);

        $returnRequest->load([
            'customer',
            'order.items',
            'complaint',
            'policy',
            'branch',
            'reviewer',
            'items.orderItem.variant',
            'items.replacementVariant',
            'items.replacementReservation',
            'inspections.inspector',
        ]);

        return view('admin.returns.show', ['returnRequest' => $returnRequest]);
    }

    public function approve(Request $request, ReturnRequest $returnRequest): RedirectResponse
    {
        $this->scope->authorize($request->user(), $returnRequest->branch_id);

        $data = $request->validate(['return_instructions' => ['required', 'string', 'max:2000']]);

        try {
            $this->service->approve($returnRequest, $request->user(), $data['return_instructions']);
        } catch (DomainException $e) {
            return back()->withErrors(['return' => $e->getMessage()]);
        }

        return back()->with('success', 'Pengajuan disetujui dan instruksi pengembalian disimpan.');
    }

    public function reject(Request $request, ReturnRequest $returnRequest): RedirectResponse
    {
        $this->scope->authorize($request->user(), $returnRequest->branch_id);

        $data = $request->validate(['rejection_reason' => ['required', 'string', 'max:500']]);

        try {
            $this->service->reject($returnRequest, $request->user(), $data['rejection_reason']);
        } catch (DomainException $e) {
            return back()->withErrors(['return' => $e->getMessage()]);
        }

        return back()->with('success', 'Pengajuan ditolak dan reservasi stok pengganti (jika ada) telah dilepas.');
    }

    public function receive(Request $request, ReturnRequest $returnRequest): RedirectResponse
    {
        $this->scope->authorize($request->user(), $returnRequest->branch_id);

        $data = $request->validate(['return_tracking_number' => ['nullable', 'string', 'max:100']]);

        try {
            $this->service->markReceived($returnRequest, $request->user(), $data['return_tracking_number'] ?? null);
        } catch (DomainException $e) {
            return back()->withErrors(['return' => $e->getMessage()]);
        }

        return back()->with('success', 'Barang ditandai diterima cabang. Lakukan inspeksi fisik sebelum restock.');
    }

    public function inspect(Request $request, ReturnRequest $returnRequest): RedirectResponse
    {
        $this->scope->authorize($request->user(), $returnRequest->branch_id);

        $data = $request->validate([
            'item_condition' => ['required', 'in:good_resellable,damaged,defective,incomplete'],
            'packaging_condition' => ['required', 'in:intact,opened_good,damaged,missing'],
            'is_resellable' => ['nullable', 'boolean'],
            'restock_approved' => ['nullable', 'boolean'],
            'decision' => ['required', 'in:approve_return,approve_exchange,manual_refund,reject'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->service->inspect($returnRequest, $request->user(), [
                'item_condition' => $data['item_condition'],
                'packaging_condition' => $data['packaging_condition'],
                'is_resellable' => $request->boolean('is_resellable'),
                'restock_approved' => $request->boolean('restock_approved'),
                'decision' => $data['decision'],
                'notes' => $data['notes'] ?? null,
            ]);
        } catch (DomainException $e) {
            return back()->withErrors(['return' => $e->getMessage()]);
        }

        return back()->with('success', 'Hasil inspeksi fisik disimpan.');
    }

    public function complete(Request $request, ReturnRequest $returnRequest): RedirectResponse
    {
        $this->scope->authorize($request->user(), $returnRequest->branch_id);

        $data = $request->validate([
            'exchange_courier' => ['nullable', 'string', 'max:80'],
            'exchange_tracking_number' => ['nullable', 'string', 'max:100'],
            'manual_refund_amount' => ['nullable', 'numeric', 'min:0'],
            'manual_refund_reference' => ['nullable', 'string', 'max:100'],
            'manual_refund_note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->service->complete($returnRequest, $request->user(), $data);
        } catch (DomainException $e) {
            return back()->withErrors(['return' => $e->getMessage()]);
        }

        return back()->with('success', 'Pengajuan retur/penukaran diselesaikan.');
    }

    public function policies(): View
    {
        return view('admin.returns.policies', [
            'policies' => ReturnPolicy::query()->with(['category', 'branch'])->orderBy('scope')->orderBy('id')->get(),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::query()->ordered()->get(['id', 'name']),
            'whatsappNumber' => StoreSetting::getValue('support_whatsapp_number', ''),
        ]);
    }

    public function storePolicy(Request $request, AuditLogService $audit): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'scope' => ['required', 'in:central,category,branch'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'return_window_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'condition_notes' => ['nullable', 'string', 'max:2000'],
            'legal_floor_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $policy = ReturnPolicy::create([
            'name' => $data['name'],
            'scope' => $data['scope'],
            'category_id' => $data['scope'] === 'category' ? ($data['category_id'] ?? null) : null,
            'branch_id' => $data['scope'] === 'branch' ? ($data['branch_id'] ?? null) : null,
            'allow_return' => $request->boolean('allow_return', true),
            'allow_exchange' => $request->boolean('allow_exchange', true),
            'return_window_days' => $data['return_window_days'] ?? null,
            'require_original_packaging' => $request->boolean('require_original_packaging'),
            'require_purchase_proof' => $request->boolean('require_purchase_proof', true),
            'require_damage_evidence' => $request->boolean('require_damage_evidence', true),
            'condition_notes' => $data['condition_notes'] ?? null,
            'legal_floor_note' => $data['legal_floor_note'] ?? null,
            'is_active' => $request->boolean('is_active', true),
            'updated_by' => $request->user()->id,
        ]);

        $audit->record(
            action: 'return_policy.created',
            auditable: $policy,
            actor: $request->user(),
            branchId: $policy->branch_id,
            source: 'admin',
            newValues: $policy->only(['name', 'scope', 'return_window_days', 'allow_return', 'allow_exchange']),
        );

        return back()->with('success', 'Kebijakan retur disimpan.');
    }

    public function updateSupportWhatsapp(Request $request, AuditLogService $audit): RedirectResponse
    {
        $data = $request->validate(['support_whatsapp_number' => ['nullable', 'string', 'max:32']]);
        $old = StoreSetting::getValue('support_whatsapp_number');
        $setting = StoreSetting::setValue(
            'support_whatsapp_number',
            $data['support_whatsapp_number'] ?? '',
            $request->user()->id,
            'support',
            'Nomor WhatsApp Customer Service pusat untuk konsultasi pengaduan & retur.',
        );

        $audit->record(
            action: 'store_setting.updated',
            auditable: $setting,
            actor: $request->user(),
            branchId: null,
            source: 'admin',
            oldValues: ['support_whatsapp_number' => $old],
            newValues: ['support_whatsapp_number' => $data['support_whatsapp_number'] ?? ''],
        );

        return back()->with('success', 'Nomor WhatsApp CS pusat diperbarui.');
    }
}
