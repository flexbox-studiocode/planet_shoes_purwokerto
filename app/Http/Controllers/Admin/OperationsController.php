<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesBulkArchive;
use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Event;
use App\Models\InventoryMovement;
use App\Models\MemberBenefitClaim;
use App\Models\MemberBenefitProgram;
use App\Models\OrderStatusHistory;
use App\Models\PaymentNotification;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Admin\BulkArchiveService;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OperationsController extends Controller
{
    use HandlesBulkArchive;

    public function customers(Request $request): View
    {
        $customers = Customer::query()
            ->withCount('orders')
            ->withSum('orders', 'grand_total')
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q')->trim().'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term));
            })
            ->latest()->paginate(20)->withQueryString();

        return view('admin.operations.customers', compact('customers'));
    }

    public function customer(Customer $customer): View
    {
        return view('admin.operations.customer', ['customer' => $customer->load('orders')]);
    }

    public function eventEditor(): View
    {
        return view('admin.operations.event-editor', [
            'event' => new Event(['status' => Event::STATUS_DRAFT, 'is_active' => true]),
        ]);
    }

    public function complaints(): View
    {
        return view('admin.operations.complaints');
    }

    public function ticketEditor(): View
    {
        return view('admin.operations.ticket-editor');
    }

    public function members(Request $request): View
    {
        $registered = Customer::query()->whereNotNull('membership_status')->whereNotIn('membership_status', ['', '0']);
        $active = (clone $registered)->where(fn ($query) => $query->whereNull('membership_ends_at')->orWhere('membership_ends_at', '>=', now()));
        $totalMembers = (clone $registered)->count();
        $activeMembers = (clone $active)->count();
        $status = $request->validate(['status' => ['nullable', 'in:active,inactive,all'], 'q' => ['nullable', 'string', 'max:100']])['status'] ?? 'active';
        $members = ($status === 'all' ? $registered : ($status === 'inactive'
            ? (clone $registered)->whereNotNull('membership_ends_at')->where('membership_ends_at', '<', now())
            : $active))->when($request->filled('q'), function ($query) use ($request) {
                $search = $request->string('q')->trim()->toString();
                $term = '%'.$search.'%';
                $id = ltrim($search, '#');
                $query->where(function ($q) use ($term, $id) {
                    $q->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term);
                    if (ctype_digit($id)) {
                        $q->orWhere('id', $id);
                    }
                });
            })->latest('membership_starts_at')->paginate(20)->withQueryString();

        return view('admin.operations.members', compact('members', 'totalMembers', 'activeMembers', 'status'));
    }

    public function memberMembershipUpdate(Request $request, Customer $customer): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate([
            'membership_status' => ['required', 'string', 'in:active,inactive'],
            'membership_starts_at' => ['nullable', 'date'],
            'membership_ends_at' => ['nullable', 'date'],
            'membership_points' => ['nullable', 'integer'],
        ]);

        $program = MemberBenefitProgram::query()->where('is_active', true)->orderByDesc('id')->first();

        $customer->update([
            'membership_status' => $data['membership_status'],
            'membership_starts_at' => $data['membership_starts_at'] ? \Carbon\Carbon::parse($data['membership_starts_at']) : null,
            'membership_ends_at' => $data['membership_status'] === 'active' && isset($data['membership_ends_at']) ? \Carbon\Carbon::parse($data['membership_ends_at']) : ($program?->ends_at ?? null),
            'membership_points' => $data['membership_points'] ?? $customer->membership_points,
        ]);

        return response()->json([
            'message' => 'Status member diperbarui.',
            'membership_status' => $customer->membership_status,
            'membership_starts_at' => $customer->membership_starts_at?->locale('id')->translatedFormat('j F Y'),
            'membership_ends_at' => $customer->membership_ends_at?->locale('id')->translatedFormat('j F Y'),
            'membership_points' => $customer->membership_points,
        ]);
    }

    public function memberDiscount(): View
    {
        return view('admin.operations.member-discount', [
            'programs' => MemberBenefitProgram::query()->latest('id')->get(),
        ]);
    }

    public function memberDiscountSave(Request $request): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validate([
            'program_id' => ['nullable', 'integer', 'exists:member_benefit_programs,id'],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', 'in:discount_percent,discount_fixed,gift'],
            'value' => ['required', 'numeric', 'min:0'],
            'max_discount' => ['nullable', 'numeric', 'min:0'],
            'minimum_purchase' => ['nullable', 'numeric', 'min:0'],
            'gift_product_variant_id' => ['required_if:type,gift', 'nullable', 'integer', 'exists:product_variants,id'],
            'gift_quantity' => ['required_if:type,gift', 'nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'usage_limit' => ['nullable', 'integer', 'min:0'],
            'per_member_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($data['type'] !== MemberBenefitProgram::TYPE_GIFT) {
            $data['gift_product_variant_id'] = null;
            $data['gift_quantity'] = null;
        }
        $data['is_active'] = $request->boolean('is_active', true);
        $program = isset($data['program_id'])
            ? MemberBenefitProgram::query()->findOrFail($data['program_id'])
            : new MemberBenefitProgram();
        unset($data['program_id']);
        $program->fill($data)->save();

        if ($request->input('redirect_to') === 'accessories') {
            return redirect()->route('admin.members.accessories')->with('success', 'Program hadiah disimpan.');
        }

        return redirect()->route('admin.members.discount')->with('success', 'Program benefit disimpan.');
    }

    public function memberAccessories(): View
    {
        $programs = MemberBenefitProgram::query()
            ->where('type', MemberBenefitProgram::TYPE_GIFT)
            ->withCount('claims')
            ->latest('id')
            ->get();
        $variants = ProductVariant::query()
            ->with(['product', 'inventory'])
            ->where('is_active', true)
            ->orderBy('id')
            ->limit(100)
            ->get();
        $claims = MemberBenefitClaim::query()
            ->with(['program', 'customer'])
            ->whereHas('program', fn ($query) => $query->where('type', MemberBenefitProgram::TYPE_GIFT))
            ->latest('id')
            ->limit(20)
            ->get();

        return view('admin.operations.member-accessories', compact('programs', 'variants', 'claims'));
    }

    public function memberGiftAllocate(Request $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string'],
        ]);

        $customer = Customer::query()->findOrFail($data['customer_id']);
        if (! $customer->isMember()) {
            return response()->json(['message' => 'Penerima bukan member aktif.'], 422);
        }

        $program = MemberBenefitProgram::query()->where('type', MemberBenefitProgram::TYPE_GIFT)->where('is_active', true)->orderByDesc('id')->first();
        if (! $program) {
            return response()->json(['message' => 'Program hadiah belum dibuat.'], 404);
        }

        $variant = \App\Models\ProductVariant::query()->find($data['product_variant_id']);
        if (! $variant) {
            return response()->json(['message' => 'Varian tidak ditemukan.'], 404);
        }
        if ((int) $program->gift_product_variant_id !== $variant->id) {
            return response()->json(['message' => 'Varian tidak sesuai dengan program hadiah.'], 422);
        }

        $actor = $request->user(); // admin authenticated user

        $service = new \App\Services\Member\MemberBenefitService(app(\App\Services\Inventory\InventoryService::class));
        try {
            $claim = $service->grantGift($program, $customer, $actor, $data['note'] ?? null);
        } catch (\DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Hadiah diberikan member.',
            'claim' => [
                'id' => $claim->id,
                'customer_name' => $customer->name,
                'program' => $program->name,
                'variant' => $variant->sku.' '.$variant->size.' '.$variant->color,
                'quantity' => $claim->quantity,
                'status' => $claim->status,
            ],
        ]);
    }

    public function memberProfileShowcase(Customer $customer): View
    {
        return view('admin.operations.member-profile-showcase', compact('customer'));
    }

    public function content(): View
    {
        return view('admin.operations.content', [
            'banners' => Banner::orderBy('sort_order')->get(),
            'featured' => Product::where('is_featured', true)->orderBy('name')->get(),
            'branches' => Branch::orderBy('sort_order')->get(),
        ]);
    }

    public function destroyFeatured(Product $product): RedirectResponse
    {
        $product->update(['is_featured' => false]);

        return redirect()->route('admin.content.index')->with('success', 'Produk dikeluarkan dari unggulan.');
    }

    /**
     * Remove several products from the featured list at once.
     */
    public function bulkDestroyFeatured(Request $request, BulkArchiveService $archiver): RedirectResponse|JsonResponse
    {
        $parsed = $archiver->parseIds($request);
        if ($parsed['ids'] === []) {
            return $this->bulkError($request, 'Pilih minimal satu produk unggulan untuk dikeluarkan.');
        }
        if (count($parsed['ids']) > BulkArchiveService::MAX_IDS) {
            return $this->bulkError($request, 'Maksimal '.BulkArchiveService::MAX_IDS.' produk per permintaan.');
        }

        $result = $archiver->archive(Product::class, $parsed['ids'], function (Product $product) {
            if (! $product->is_featured) {
                return $product->name.' tidak ada di daftar unggulan.';
            }
            $product->update(['is_featured' => false]);

            return null;
        });

        return $this->bulkSuccess($request, $archiver, $result, 'produk', 'produk');
    }

    public function settings(): View
    {
        return view('admin.operations.settings', ['branches' => Branch::orderBy('sort_order')->get()]);
    }

    public function integrations(PaymentService $payments): View
    {
        $provider = config('shipping.provider');

        return view('admin.operations.integrations', [
            'manualAvailable' => array_key_exists('manual', $payments->availableMethods()),
            'shippingProvider' => $provider,
            'origin' => config('shipping.origin'),
            'biteshipConfigured' => filled(config('shipping.biteship.api_key'))
                && filled(config('shipping.origin.latitude'))
                && filled(config('shipping.origin.longitude')),
            'instantEnabled' => (bool) config('shipping.instant.enabled'),
            'instantBranch' => Branch::query()
                ->where('slug', config('shipping.instant.branch_slug', 'purwokerto'))
                ->where('instant_delivery_enabled', true)
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->first(),
            'doitConfigured' => config('payment.doit.enabled') && collect(['api_key', 'merchant_id', 'base_url', 'webhook_secret'])->every(fn ($key) => filled(config('payment.doit.'.$key))),
        ]);
    }

    public function roles(): View
    {
        return view('admin.operations.roles', ['admins' => User::whereIn('role', [User::ROLE_ADMIN, User::ROLE_PRODUCT, User::ROLE_ORDER, User::ROLE_SERVICE])->orderBy('name')->paginate(20)]);
    }

    public function activity(Request $request): View
    {
        $rows = OrderStatusHistory::with(['actor', 'order'])->latest()->limit(100)->get()->map(fn ($row) => [
            'time' => $row->created_at, 'actor' => $row->actor?->name ?? 'Sistem', 'module' => 'Pesanan', 'action' => $row->to_status, 'object' => $row->order?->order_number,
        ]);
        if ($request->user()->canManage('view-logs')) {
            $rows = $rows->concat(InventoryMovement::with(['actor', 'variant'])->latest()->limit(100)->get()->map(fn ($row) => [
                'time' => $row->created_at, 'actor' => $row->actor?->name ?? 'Sistem', 'module' => 'Stok', 'action' => $row->movement_type.' ('.$row->quantity_delta.')', 'object' => $row->variant?->sku,
            ]))->concat(PaymentNotification::with('payment')->latest()->limit(100)->get()->map(fn ($row) => [
                'time' => $row->created_at, 'actor' => 'Sistem pembayaran', 'module' => 'Pembayaran', 'action' => $row->processing_status, 'object' => $row->payment?->provider_reference,
            ]));
        }

        return view('admin.operations.activity', ['rows' => $rows->sortByDesc('time')->take(100), 'module' => $request->user()->canManage('view-logs') ? 'Pesanan, stok, notifikasi pembayaran' : 'Pesanan']);
    }
}
