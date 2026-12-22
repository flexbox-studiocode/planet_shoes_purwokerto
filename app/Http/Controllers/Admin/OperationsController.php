<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesBulkArchive;
use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Event;
use App\Models\InventoryMovement;
use App\Models\OrderStatusHistory;
use App\Models\PaymentNotification;
use App\Models\Product;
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

    public function memberDiscount(): View
    {
        return view('admin.operations.member-discount');
    }

    public function memberAccessories(): View
    {
        return view('admin.operations.member-accessories');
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
