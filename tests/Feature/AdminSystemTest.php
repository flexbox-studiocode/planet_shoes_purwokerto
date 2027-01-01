<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminSystemTest extends TestCase
{
    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'code' => 'PUR',
            'slug' => Branch::PURWOKERTO,
            'name' => 'Planet Shoes Purwokerto',
            'address' => 'Purwokerto',
            'is_active' => true,
        ]);
    }

    public function test_catalog_and_inventory_persist_with_audited_adjustments(): void
    {
        $this->actingAs($this->admin(User::ROLE_PRODUCT));
        $this->post(route('admin.categories.store'), ['name' => 'QA category', 'is_active' => 1])->assertRedirect();
        $category = Category::firstOrFail();
        $this->post(route('admin.brands.store'), ['name' => 'QA brand', 'is_active' => 1])->assertRedirect();
        $brand = Brand::firstOrFail();
        $this->post(route('admin.products.store'), [
            'name' => 'QA product', 'category_id' => $category->id, 'brand_id' => $brand->id, 'status' => 'draft',
        ])->assertRedirect();
        $product = Product::firstOrFail();
        $this->get(route('admin.products.edit', $product))->assertOk();
        // Retail (compare-at) price may be below the selling price, per the
        // client's product sample (price 150000, compare_at_price 100000).
        $this->post(route('admin.products.variants.store', $product), [
            'sku' => 'QA-40', 'size' => '40', 'price' => 100000, 'compare_at_price' => 90000, 'quantity' => 4,
        ])->assertRedirect();
        $this->assertDatabaseHas('product_variants', ['sku' => 'QA-40', 'price' => '100000.00', 'compare_at_price' => '90000.00']);
        $this->post(route('admin.products.variants.store', $product), [
            'sku' => 'QA-40', 'size' => '40', 'price' => 100000, 'compare_at_price' => 120000, 'quantity' => 4,
        ])->assertRedirect();
        $variant = $product->variants()->firstOrFail();
        $this->get(route('admin.inventory.adjust.form', $variant))->assertOk();
        $this->post(route('admin.inventory.adjust', $variant), ['quantity' => 2, 'reason' => 'QA stock in'])->assertRedirect();
        $this->assertDatabaseHas('inventories', ['product_variant_id' => $variant->id, 'quantity_on_hand' => 6]);
        $this->assertDatabaseHas('inventory_movements', ['product_variant_id' => $variant->id, 'quantity_delta' => 2, 'quantity_after' => 6]);
        $this->post(route('admin.inventory.adjust', $variant), ['quantity' => -7, 'reason' => 'QA negative'])->assertSessionHasErrors('quantity');
        $this->assertSame(6, $variant->inventory()->firstOrFail()->quantity_on_hand);
    }

    public function test_order_updates_obey_payment_and_transition_rules(): void
    {
        $this->actingAs($this->admin(User::ROLE_ORDER));
        $order = $this->order();
        $this->post(route('admin.orders.status', $order), ['status' => 'processing'])->assertSessionHasErrors('status');
        $shipment = ['provider' => 'QA courier', 'service' => 'QA service', 'tracking_number' => 'QA-TRACK'];
        $this->post(route('admin.orders.shipment', $order), $shipment)->assertSessionHasErrors('tracking_number');
        $this->assertDatabaseMissing('shipments', ['order_id' => $order->id]);

        // Existing paid state fixture in the isolated test database only.
        $order->update(['payment_status' => 'paid', 'order_status' => 'processing']);
        $this->post(route('admin.orders.status', $order), ['status' => 'ready_to_ship'])->assertRedirect();
        $this->post(route('admin.orders.shipment', $order), $shipment)->assertRedirect();
        $this->assertDatabaseHas('shipments', ['order_id' => $order->id, 'tracking_number' => 'QA-TRACK']);
        $this->assertSame('shipped', $order->fresh()->order_status->value);
        $this->assertDatabaseHas('order_status_histories', ['order_id' => $order->id, 'to_status' => 'shipped']);
        $this->get(route('admin.orders.export'))->assertOk()->assertDownload('pesanan.csv');
    }

    public function test_role_permissions_are_enforced_for_direct_requests(): void
    {
        $order = $this->order();
        $this->actingAs($this->admin(User::ROLE_PRODUCT));
        $this->get(route('admin.products.index'))->assertOk();
        $this->get(route('admin.settings.roles'))->assertForbidden()->assertSee('Kamu tidak memiliki akses');
        $this->get(route('admin.customers.index'))->assertForbidden();
        $this->post(route('admin.orders.status', $order), ['status' => 'processing'])->assertForbidden();
        $this->actingAs($this->admin(User::ROLE_ORDER));
        $this->get(route('admin.products.index'))->assertOk();
        $this->post(route('admin.categories.store'), ['name' => 'Unauthorized'])->assertForbidden();
        $this->get(route('admin.payments.index'))->assertOk();
        $this->get(route('admin.members.index'))->assertForbidden();
        $this->actingAs($this->admin(User::ROLE_SERVICE));
        $this->get(route('admin.complaints.index'))->assertOk();
        $this->get(route('admin.orders.show', $order))->assertForbidden();
        $this->get(route('admin.payments.index'))->assertForbidden();
        $this->get(route('admin.settings.activity'))->assertForbidden();
    }

    public function test_member_list_uses_existing_membership_status_and_search(): void
    {
        $this->actingAs($this->admin(User::ROLE_ADMIN));
        $active = Customer::create(['name' => 'Active QA Member', 'email' => 'active-member@qa.test', 'password' => 'qa-password', 'email_verified_at' => now(), 'membership_status' => 'active', 'membership_starts_at' => now()->subDay()]);
        Customer::create(['name' => 'Expired QA Member', 'email' => 'expired-member@qa.test', 'password' => 'qa-password', 'email_verified_at' => now(), 'membership_status' => 'active', 'membership_ends_at' => now()->subDay()]);
        Customer::create(['name' => 'Regular QA Customer', 'email' => 'regular@qa.test', 'password' => 'qa-password', 'email_verified_at' => now()]);

        $this->get(route('admin.members.index'))->assertOk()->assertSee('Active QA Member')->assertDontSee('Expired QA Member');
        $this->get(route('admin.members.index', ['status' => 'inactive']))->assertOk()->assertSee('Expired QA Member')->assertDontSee('Active QA Member');
        $this->get(route('admin.members.index', ['status' => 'all', 'q' => '#'.$active->id]))->assertOk()->assertSee('Active QA Member')->assertDontSee('Expired QA Member')->assertDontSee('Regular QA Customer');
    }

    public function test_voucher_and_banner_use_existing_storage_and_validation(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin(User::ROLE_ADMIN));
        $this->post(route('admin.promotions.store'), [
            'code' => 'qa10', 'name' => 'QA voucher', 'type' => 'percent', 'value' => 101, 'is_active' => 1,
        ])->assertSessionHasErrors('value');
        $this->post(route('admin.promotions.store'), [
            'code' => 'qa10', 'name' => 'QA voucher', 'type' => 'percent', 'value' => 10, 'minimum_purchase' => 1000, 'usage_limit' => 10, 'is_active' => 1,
        ])->assertRedirect();
        $promotion = Promotion::firstOrFail();
        $this->assertSame('QA10', $promotion->code);
        $this->get(route('admin.promotions.edit', $promotion))->assertOk();
        $this->post(route('admin.banners.store'), [
            'title' => 'QA approved banner', 'subtitle' => 'QA test', 'link_url' => '/katalog', 'image' => UploadedFile::fake()->image('qa.png'), 'is_active' => 1,
        ])->assertRedirect();
        $banner = Banner::firstOrFail();
        Storage::disk('public')->assertExists($banner->image_path);
        $this->get(route('home'))->assertOk()->assertSee('QA approved banner');
        $banner->update(['is_active' => false]);
        $this->get(route('home'))->assertOk()->assertDontSee('QA approved banner');
    }

    public function test_missing_payment_proof_and_gateway_mutations_are_rejected(): void
    {
        $this->actingAs($this->admin(User::ROLE_ADMIN));
        $order = $this->order();
        $manual = $order->payments()->create(['provider' => 'manual', 'method' => 'manual', 'amount' => 100000, 'status' => 'pending']);
        $this->post(route('admin.payments.approve', $manual))->assertSessionHasErrors('payment');
        $this->assertSame('pending', $manual->fresh()->status->value);
        $gateway = $order->payments()->create(['provider' => 'doit', 'method' => 'doit_qris', 'amount' => 100000, 'status' => 'pending']);
        $this->post(route('admin.payments.reject', $gateway), ['reason' => 'QA'])->assertSessionHasErrors('payment');
        $this->assertSame('pending', $gateway->fresh()->status->value);
        $this->assertSame('pending', $order->fresh()->payment_status->value);
    }

    private function admin(string $role): User
    {
        return User::create(['name' => 'QA '.$role, 'email' => $role.'@qa.test', 'password' => 'password', 'role' => $role, 'branch_id' => $role === User::ROLE_ADMIN ? null : $this->branch->id, 'is_active' => true]);
    }

    private function order(): Order
    {
        return Order::create([
            'branch_id' => $this->branch->id,
            'order_number' => 'QA-001', 'access_token' => str_repeat('q', 64), 'recipient_name' => 'QA Recipient',
            'recipient_phone' => '0800000000', 'address' => 'QA address', 'province' => 'QA', 'city' => 'QA', 'district' => 'QA',
            'subtotal' => 100000, 'grand_total' => 100000, 'payment_status' => 'pending', 'order_status' => 'pending_payment', 'placed_at' => now(),
        ]);
    }
}
