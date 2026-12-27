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
use App\Services\Inventory\InventoryService;
use App\Services\Member\MemberBenefitService;
use App\Services\Payment\DoitPaymentGateway;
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

    public function memberDiscount(): View
    {
        return view('admin.operations.member-discount', [
            'programs' => MemberBenefitProgram::query()->latest('id')->get(),
        ]);
    }

    public function memberDiscountSave(Request $request): RedirectResponse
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
            : new MemberBenefitProgram;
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
            ->whereIn('member_benefit_program_id', $programs->pluck('id'))
            ->latest('id')
            ->limit(20)
            ->get();

        return view('admin.operations.member-accessories', compact('programs', 'variants', 'claims'));
    }

    public function memberGiftAllocate(Request $request): JsonResponse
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

        $variant = ProductVariant::query()->find($data['product_variant_id']);
        if (! $variant) {
            return response()->json(['message' => 'Varian tidak ditemukan.'], 404);
        }
        if ((int) $program->gift_product_variant_id !== $variant->id) {
            return response()->json(['message' => 'Varian tidak sesuai dengan program hadiah.'], 422);
        }

        $actor = $request->user(); // admin authenticated user

        $service = new MemberBenefitService(app(InventoryService::class));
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
        $doit = app(DoitPaymentGateway::class);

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
            'doitConfigured' => $doit->isConfigured(),
            'doitWebhookSecret' => $doit->hasWebhookSecret(),
            'doitEnvironment' => DoitPaymentGateway::environmentFromKey((string) config('payment.doit.api_key')),
            'doitHealth' => $this->doitHealth(),
        ]);
    }

    /**
     * Run (and cache) a safe DOIT health probe for the CMS. The probe only
     * calls GET /v1/status + /v1/methods — it never creates a payment.
     *
     * @return array{ok: bool, state: string, environment: string, message: string, methods: list<string>, rails_ok: ?bool, checked_at: string}|null
     */
    private function doitHealth(bool $refresh = false): ?array
    {
        $cacheKey = 'doit.health.'.md5((string) config('payment.doit.api_key'));

        if (! $refresh) {
            $cached = cache()->get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $result = app(DoitPaymentGateway::class)->healthCheck();
        cache()->put($cacheKey, $result, now()->addMinutes(10));

        return $result;
    }

    public function testDoitConnection(): RedirectResponse
    {
        $result = $this->doitHealth(true);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function verifyDoitWebhook(): RedirectResponse
    {
        $gateway = app(DoitPaymentGateway::class);

        if (! $gateway->hasWebhookSecret()) {
            return back()->with('error', 'Webhook secret DOIT.id belum dikonfigurasi di environment server.');
        }

        // We can only confirm the secret is present locally; actual signature
        // verification happens when DOIT sends real events. Point the URL out
        // so the admin can paste it into the DOIT developer portal.
        return back()->with('success', 'Webhook secret tersedia. Pastikan URL webhook di portal DOIT.id mengarah ke '.route('webhooks.payment', ['provider' => 'doit']));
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
