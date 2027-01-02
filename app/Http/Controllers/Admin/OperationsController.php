<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesBulkArchive;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Banner;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Event;
use App\Models\LoyaltyPointsEntry;
use App\Models\LoyaltySetting;
use App\Models\MemberBenefitClaim;
use App\Models\MemberBenefitProgram;
use App\Models\PaymentNotification;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SystemActivityLog;
use App\Models\User;
use App\Services\Admin\BulkArchiveService;
use App\Services\Audit\AuditLogService;
use App\Services\Branch\BranchScope;
use App\Services\Inventory\InventoryService;
use App\Services\Member\LoyaltyPointService;
use App\Services\Member\MemberBenefitService;
use App\Services\Payment\DoitPaymentGateway;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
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

    /**
     * Loyalty points configuration (Milestone 5). Singleton row; edits apply
     * to the next checkout immediately.
     */
    public function loyaltySettings(): View
    {
        return view('admin.operations.loyalty', [
            'settings' => LoyaltySetting::settings(),
            'recent' => LoyaltyPointsEntry::query()->with(['customer', 'order'])->latest('id')->limit(25)->get(),
        ]);
    }

    public function loyaltySettingsSave(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'is_enabled' => ['nullable', 'boolean'],
            'earn_points_per_10000' => ['required', 'integer', 'min:0', 'max:100000'],
            'redeem_rupiah_per_100_points' => ['required', 'integer', 'min:0', 'max:100000'],
            'min_redeem_points' => ['required', 'integer', 'min:1', 'max:1000000'],
            'max_redeem_percent' => ['required', 'integer', 'min:0', 'max:100'],
        ]);

        $settings = LoyaltySetting::settings();
        $settings->update([
            'is_enabled' => $request->boolean('is_enabled'),
            'earn_points_per_10000' => (int) $data['earn_points_per_10000'],
            'redeem_rupiah_per_100_points' => (int) $data['redeem_rupiah_per_100_points'],
            'min_redeem_points' => (int) $data['min_redeem_points'],
            'max_redeem_percent' => (int) $data['max_redeem_percent'],
            'updated_by' => $request->user()?->id,
        ]);

        return redirect()->route('admin.members.loyalty')->with('success', 'Pengaturan poin loyalitas disimpan.');
    }

    /** Manual points adjustment by an admin (audited ledger row). */
    public function loyaltyAdjust(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'points' => ['required', 'integer', 'not_in:0', 'between:-1000000,1000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            app(LoyaltyPointService::class)->adjust(
                Customer::query()->findOrFail($data['customer_id']),
                (int) $data['points'],
                $request->user(),
                $data['note'] ?? null,
            );
        } catch (\DomainException $exception) {
            return back()->withErrors(['points' => $exception->getMessage()])->withInput();
        }

        return back()->with('success', 'Poin pelanggan diperbarui.');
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

    public function content(Request $request, BranchScope $scope): View
    {
        $branchId = $scope->activeBranchId($request, $request->user());

        return view('admin.operations.content', [
            'banners' => Banner::query()->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->orderBy('sort_order')->get(),
            'featured' => Product::query()->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->where('is_featured', true)->orderBy('name')->get(),
            'branches' => $scope->allowedBranches($request->user()),
        ]);
    }

    public function destroyFeatured(Request $request, Product $product, BranchScope $scope): RedirectResponse
    {
        $scope->authorize($request->user(), $product->branch_id);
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

        $user = $request->user();
        $result = $archiver->archive(Product::class, $parsed['ids'], function (Product $product) use ($user) {
            if (! $user?->belongsToBranch($product->branch_id)) {
                return $product->name.' bukan milik cabang Anda.';
            }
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
        $doitWebhook = $this->doitWebhookStatus();
        $shippingBranches = Branch::query()
            ->whereIn('slug', [Branch::PURWOKERTO, Branch::PURBALINGGA])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('admin.operations.integrations', [
            'manualAvailable' => $payments->manualConfigured(),
            'shippingProvider' => $provider,
            'shippingBranches' => $shippingBranches,
            'origin' => config('shipping.origin'),
            'biteshipApiKeyConfigured' => filled(config('shipping.biteship.api_key')),
            'biteshipConfigured' => filled(config('shipping.biteship.api_key'))
                && $shippingBranches->contains(fn (Branch $b) => $b->latitude !== null && $b->longitude !== null),
            'instantEnabled' => (bool) config('shipping.instant.enabled'),
            'instantBranch' => $shippingBranches->first(
                fn (Branch $b) => $b->slug === Branch::PURWOKERTO
                    && $b->instant_delivery_enabled
                    && $b->latitude !== null
                    && $b->longitude !== null
            ),
            'doitConfigured' => $doit->isConfigured(),
            'doitWebhookSecret' => $doit->hasWebhookSecret(),
            'doitEnvironment' => DoitPaymentGateway::environmentFromKey((string) config('payment.doit.api_key')),
            'doitHealth' => $this->doitHealth(),
            'doitWebhook' => $doitWebhook,
        ]);
    }

    public function updateBranchShipping(Request $request, Branch $branch, AuditLogService $audit): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        abort_unless(in_array($branch->slug, [Branch::PURWOKERTO, Branch::PURBALINGGA], true), 404);

        $isPurwokerto = $branch->slug === Branch::PURWOKERTO;
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ];

        if ($isPurwokerto) {
            $rules['instant_delivery_enabled'] = ['nullable', 'boolean'];
            $rules['instant_delivery_radius_km'] = ['nullable', 'integer', 'min:1', 'max:15'];
        }

        $data = $request->validateWithBag('shipping_'.$branch->slug, $rules);

        $old = [
            'name' => $branch->name,
            'phone' => $branch->phone,
            'address' => $branch->address,
            'latitude' => $branch->latitude,
            'longitude' => $branch->longitude,
            'instant_delivery_enabled' => $branch->instant_delivery_enabled,
            'instant_delivery_radius_km' => $branch->instant_delivery_radius_km,
        ];

        $updates = [
            'name' => trim((string) $data['name']),
            'phone' => isset($data['phone']) && trim((string) $data['phone']) !== '' ? trim((string) $data['phone']) : null,
            'address' => isset($data['address']) && trim((string) $data['address']) !== '' ? trim((string) $data['address']) : null,
            'latitude' => isset($data['latitude']) && $data['latitude'] !== '' ? (float) $data['latitude'] : null,
            'longitude' => isset($data['longitude']) && $data['longitude'] !== '' ? (float) $data['longitude'] : null,
        ];

        if ($isPurwokerto) {
            $newInstantEnabled = $request->boolean('instant_delivery_enabled');
            $newRadius = isset($data['instant_delivery_radius_km']) && $data['instant_delivery_radius_km'] !== ''
                ? (int) $data['instant_delivery_radius_km']
                : ($branch->instant_delivery_radius_km ?: 15);
            $updates['instant_delivery_enabled'] = $newInstantEnabled;
            $updates['instant_delivery_radius_km'] = $newRadius;

            if ($newInstantEnabled !== (bool) $branch->instant_delivery_enabled
                || $newRadius !== (int) $branch->instant_delivery_radius_km) {
                $updates['instant_config_version'] = (int) ($branch->instant_config_version ?: 1) + 1;
            }
        }

        $branch->update($updates);
        $branch->refresh();

        $audit->record(
            action: 'settings.integrations.shipping.updated',
            auditable: $branch,
            actor: $request->user(),
            branchId: $branch->id,
            source: 'admin_integrations',
            oldValues: $old,
            newValues: [
                'name' => $branch->name,
                'phone' => $branch->phone,
                'address' => $branch->address,
                'latitude' => $branch->latitude,
                'longitude' => $branch->longitude,
                'instant_delivery_enabled' => $branch->instant_delivery_enabled,
                'instant_delivery_radius_km' => $branch->instant_delivery_radius_km,
            ],
        );

        return redirect()
            ->route('admin.settings.integrations')
            ->with('success', 'Pengaturan pengiriman '.$branch->name.' berhasil disimpan.');
    }

    /**
     * Webhook readiness/verification status for the CMS.
     *
     * `verified` only becomes true after a REAL signed webhook arrived from
     * DOIT (not from our own self-test), because we cannot prove the secret
     * configured here matches the one in the DOIT portal until DOIT sends an
     * event we accept.
     *
     * @return array{verified: bool, last_at: ?string, last_event: ?string, failures: list<array{status: string, at: string, reference: ?string}>}
     */
    private function doitWebhookStatus(): array
    {
        $rows = PaymentNotification::query()
            ->where('signature_valid', true)
            ->where(function ($query) {
                $query->whereNull('provider_event_id')
                    ->orWhere('provider_event_id', 'not like', 'evt_selftest_%');
            })
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $last = $rows->first();

        $failures = PaymentNotification::query()
            ->whereIn('processing_status', ['amount_mismatch', 'currency_mismatch', 'unmatched', 'late_paid_cancelled', 'unknown_event'])
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (PaymentNotification $n) => [
                'status' => $n->processing_status,
                'at' => $n->created_at?->toIso8601String() ?? '',
                'reference' => $n->provider_reference,
            ])->all();

        return [
            'verified' => $rows->contains(fn (PaymentNotification $n) => $n->event_type === 'webhook.test'
                || in_array($n->processing_status, ['processed', 'ignored', 'duplicate'], true)),
            'last_at' => $last?->created_at?->toIso8601String(),
            'last_event' => $last?->event_type,
            'failures' => $failures,
        ];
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

    /**
     * Verify that the POST webhook route is registered and that our own
     * signature/acknowledgement pipeline accepts a correctly signed
     * `webhook.test` event. This does NOT prove the configured secret matches
     * the DOIT portal — only a real webhook from DOIT proves that.
     */
    public function testDoitWebhook(): RedirectResponse
    {
        $gateway = app(DoitPaymentGateway::class);

        if (! $gateway->hasWebhookSecret()) {
            return back()->with('error', 'Webhook secret DOIT.id belum dikonfigurasi di environment server.');
        }

        $url = route('webhooks.payment', ['provider' => 'doit']);
        $testRequest = Request::create($url, 'POST');

        try {
            $route = Route::getRoutes()->match($testRequest);
        } catch (\Throwable) {
            return back()->with('error', 'Route webhook do-it tidak terdaftar. Periksa routes/web.php.');
        }

        if (! in_array('POST', $route->methods(), true)) {
            return back()->with('error', 'Route webhook do-it tidak menerima metode POST (HTTP 405).');
        }

        $eventId = 'evt_selftest_'.bin2hex(random_bytes(8));
        $payload = [
            'id' => $eventId,
            'type' => 'webhook.test',
            'data' => ['id' => 'pay_selftest', 'reference' => 'selftest', 'amount' => 0, 'currency' => 'IDR'],
        ];
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, trim((string) config('payment.doit.webhook_secret')));

        $request = Request::create(
            $url,
            'POST',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_PAYBRIDGE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            ],
            $body,
        );

        try {
            $gateway->verifyWebhook($request);
            app(PaymentService::class)->handleWebhook('doit', $request);
        } catch (\Throwable $exception) {
            $message = $exception instanceof \DomainException ? $exception->getMessage() : 'Self-test webhook gagal diproses.';
            Log::warning('DOIT webhook self-test gagal', ['error' => class_basename($exception)]);

            return back()->with('error', 'Webhook self-test gagal: '.$message);
        }

        cache()->put('doit.webhook_test', [
            'ok' => true,
            'event_id' => $eventId,
            'checked_at' => now()->toIso8601String(),
        ], now()->addHours(24));

        return back()->with('success', 'Route webhook POST aktif dan signature valid diterima. Ingat: status "terverifikasi" baru muncul setelah DOIT mengirim webhook asli atau Anda menekan tes di portal DOIT.');
    }

    public function verifyDoitWebhook(): RedirectResponse
    {
        $gateway = app(DoitPaymentGateway::class);

        if (! $gateway->hasWebhookSecret()) {
            return back()->with('error', 'Webhook secret DOIT.id belum dikonfigurasi di environment server.');
        }

        $status = $this->doitWebhookStatus();
        $url = route('webhooks.payment', ['provider' => 'doit']);

        if ($status['verified']) {
            return back()->with('success', 'Webhook DOIT.id sudah terverifikasi. URL: '.$url);
        }

        return back()->with('success', 'Webhook secret tersedia, tetapi belum ada webhook asli dari DOIT.id yang diterima. Pastikan URL webhook di portal DOIT.id mengarah ke '.$url);
    }

    public function roles(): View
    {
        return view('admin.operations.roles', [
            'admins' => User::with('branch')->whereIn('role', [User::ROLE_ADMIN, User::ROLE_PRODUCT, User::ROLE_ORDER, User::ROLE_SERVICE])->orderBy('name')->paginate(20),
            'branches' => Branch::query()->ordered()->get(['id', 'name', 'slug']),
        ]);
    }

    public function storeRole(Request $request, AuditLogService $audit): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10', 'max:255'],
            'role' => ['required', 'in:'.implode(',', [User::ROLE_ADMIN, User::ROLE_PRODUCT, User::ROLE_ORDER, User::ROLE_SERVICE])],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        // Non-admin operational roles must be pinned to a branch.
        if ($data['role'] !== User::ROLE_ADMIN && empty($data['branch_id'])) {
            return back()->withErrors(['branch_id' => 'Peran operasional cabang wajib ditugaskan ke salah satu cabang.'])->withInput();
        }

        $user = User::create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => $data['password'],
            'role' => $data['role'],
            'branch_id' => $data['branch_id'] ?? null,
            'is_active' => true,
        ]);

        $audit->record(
            action: 'admin.role_created',
            auditable: $user,
            actor: $request->user(),
            branchId: $user->branch_id,
            source: 'admin',
            newValues: $user->only(['name', 'email', 'role', 'branch_id', 'is_active']),
        );

        return back()->with('success', 'Akun admin '.$user->email.' berhasil dibuat.');
    }

    public function updateRole(Request $request, User $user, AuditLogService $audit): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', 'in:'.implode(',', [User::ROLE_ADMIN, User::ROLE_PRODUCT, User::ROLE_ORDER, User::ROLE_SERVICE])],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($data['role'] !== User::ROLE_ADMIN && empty($data['branch_id'])) {
            return back()->withErrors(['branch_id' => 'Peran operasional cabang wajib ditugaskan ke salah satu cabang.'])->withInput();
        }

        $old = $user->only(['role', 'branch_id', 'is_active']);

        // Prevent Super Admin from accidentally locking themselves out.
        if ((int) $user->id === (int) $request->user()->id && ! $request->boolean('is_active')) {
            return back()->withErrors(['is_active' => 'Anda tidak dapat menonaktifkan akun sendiri.']);
        }

        $user->update([
            'role' => $data['role'],
            'branch_id' => $data['branch_id'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        $audit->record(
            action: 'admin.role_updated',
            auditable: $user,
            actor: $request->user(),
            branchId: $user->branch_id,
            source: 'admin',
            oldValues: $old,
            newValues: $user->fresh()->only(['role', 'branch_id', 'is_active']),
        );

        return back()->with('success', 'Hak akses '.$user->email.' diperbarui.');
    }

    public function activity(Request $request, BranchScope $scope): View
    {
        $branchId = $scope->activeBranchId($request, $request->user());
        abort_unless($request->user()->canManage('view-order-logs'), 403);

        $tab = $request->string('tab')->toString() === 'system' ? 'system' : 'admin';

        $adminLogs = AuditLog::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->string('q')->trim().'%';
                $q->where(function ($inner) use ($term) {
                    $inner->where('actor_name', 'like', $term)
                        ->orWhere('action', 'like', $term)
                        ->orWhere('auditable_type', 'like', $term);
                });
            })
            ->when($request->filled('action'), fn ($q) => $q->where('action', 'like', '%'.$request->string('action').'%'))
            ->latest('created_at')
            ->paginate(25, ['*'], 'admin_page')
            ->withQueryString();

        $systemLogs = SystemActivityLog::query()
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->string('q')->trim().'%';
                $q->where(function ($inner) use ($term) {
                    $inner->where('component', 'like', $term)
                        ->orWhere('event', 'like', $term)
                        ->orWhere('message', 'like', $term);
                });
            })
            ->when($request->filled('severity'), fn ($q) => $q->where('severity', $request->string('severity')))
            ->latest('occurred_at')
            ->paginate(25, ['*'], 'system_page')
            ->withQueryString();

        return view('admin.operations.activity', [
            'tab' => $tab,
            'adminLogs' => $adminLogs,
            'systemLogs' => $systemLogs,
            'module' => 'Audit aktivitas aplikasi',
        ]);
    }
}
