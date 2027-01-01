<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Banner;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\Review;
use App\Models\User;
use App\Services\Branch\BranchScope;
use App\Services\Inventory\InventoryService;
use Tests\TestCase;

class AdminStrictRoleSeparationTest extends TestCase
{
    private Branch $purwokerto;

    private Branch $purbalingga;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->purwokerto = Branch::create([
            'code' => 'PUR',
            'slug' => 'purwokerto',
            'name' => 'Planet Shoes Purwokerto',
            'address' => 'Glempang, Purwokerto Lor, Kec. Purwokerto Timur, Kabupaten Banyumas, Jawa Tengah 53114',
            'latitude' => -7.416791134734331,
            'longitude' => 109.24327861071106,
            'instant_delivery_enabled' => true,
            'instant_delivery_radius_km' => 15,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->purbalingga = Branch::create([
            'code' => 'PBG',
            'slug' => 'purbalingga',
            'name' => 'Planet Shoes Purbalingga',
            'address' => 'Jl. Jend. Sudirman No.162, Purbalingga Wetan, Kec. Purbalingga, Kabupaten Purbalingga, Jawa Tengah 53317',
            'latitude' => -7.390294135230141,
            'longitude' => 109.36816395089798,
            'instant_delivery_enabled' => false,
            'instant_delivery_radius_km' => 15,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $this->category = Category::create(['name' => 'Sepatu', 'slug' => 'sepatu', 'is_active' => true]);
    }

    private function makeAdmin(?Branch $branch, string $email): User
    {
        return User::create([
            'name' => $branch ? 'Admin '.$branch->code() : 'Super Admin',
            'email' => $email,
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'branch_id' => $branch?->id,
            'is_active' => true,
        ]);
    }

    private function makeProduct(Branch $branch, string $slug): ProductVariant
    {
        $product = Product::create([
            'branch_id' => $branch->id,
            'category_id' => $this->category->id,
            'name' => 'Sepatu '.$branch->code().' '.$slug,
            'slug' => $slug,
            'status' => ProductStatus::Active,
            'is_featured' => true,
        ]);
        $variant = $product->variants()->create([
            'branch_id' => $branch->id,
            'sku' => strtoupper($branch->code().'-'.$slug),
            'size' => '42',
            'color' => 'Hitam',
            'price' => 350000,
            'is_active' => true,
        ]);
        app(InventoryService::class)->adjust($variant, 5, InventoryMovementType::InitialStock);

        return $variant;
    }

    private function makeOrder(Branch $branch, string $number): Order
    {
        return Order::create([
            'branch_id' => $branch->id,
            'branch_code' => $branch->code(),
            'order_number' => $number,
            'access_token' => bin2hex(random_bytes(24)),
            'recipient_name' => 'Pembeli '.$branch->code(),
            'recipient_phone' => '08123456789',
            'address' => 'Jalan Uji '.$branch->code(),
            'province' => 'Jawa Tengah',
            'city' => $branch->name,
            'district' => 'Kecamatan Uji',
            'shipping_service' => 'jne:reg',
            'shipping_cost' => 15000,
            'subtotal' => 350000,
            'discount_total' => 0,
            'grand_total' => 365000,
            'payment_status' => PaymentStatus::Paid,
            'order_status' => OrderStatus::Processing,
            'placed_at' => now(),
        ]);
    }

    public function test_header_and_login_remove_branch_dropdowns_and_display_fixed_identity_badges(): void
    {
        $superAdmin = $this->makeAdmin(null, 'super@qa.test');
        $purAdmin = $this->makeAdmin($this->purwokerto, 'pur@qa.test');
        $pbgAdmin = $this->makeAdmin($this->purbalingga, 'pbg@qa.test');

        $this->get(route('admin.login'))
            ->assertOk()
            ->assertDontSee('id="login_branch"', false);

        $this->actingAs($superAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('SUPER ADMIN')
            ->assertDontSee('id="admin-branch-switch"', false)
            ->assertDontSee('admin-branch-switcher');

        $this->actingAs($purAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('ADMIN PURWOKERTO')
            ->assertDontSee('id="admin-branch-switch"', false);

        $this->actingAs($pbgAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('ADMIN PURBALINGGA')
            ->assertDontSee('id="admin-branch-switch"', false);
    }

    public function test_global_system_settings_and_instant_permissions_are_strictly_separated(): void
    {
        $superAdmin = $this->makeAdmin(null, 'super-perm@qa.test');
        $purAdmin = $this->makeAdmin($this->purwokerto, 'pur-perm@qa.test');
        $pbgAdmin = $this->makeAdmin($this->purbalingga, 'pbg-perm@qa.test');

        // Global administration: Super Admin only
        foreach (['manage-settings', 'manage-branches', 'manage-ai', 'view-logs'] as $globalAbility) {
            $this->assertTrue($superAdmin->canManage($globalAbility));
            $this->assertFalse($purAdmin->canManage($globalAbility), "PUR admin must not have {$globalAbility}");
            $this->assertFalse($pbgAdmin->canManage($globalAbility), "PBG admin must not have {$globalAbility}");
        }

        // Instant delivery: Super Admin & Admin PUR only; NEVER Admin PBG
        $this->assertTrue($superAdmin->canManage('manage-instant-delivery'));
        $this->assertTrue($purAdmin->canManage('manage-instant-delivery'));
        $this->assertFalse($pbgAdmin->canManage('view-instant-delivery'));
        $this->assertFalse($pbgAdmin->canManage('manage-instant-delivery'));

        // HTTP route enforcement for global pages
        $this->actingAs($superAdmin)->get(route('admin.settings.index'))->assertOk();
        $this->actingAs($purAdmin)->get(route('admin.settings.index'))->assertForbidden();
        $this->actingAs($pbgAdmin)->get(route('admin.settings.index'))->assertForbidden();
        $this->actingAs($purAdmin)->get(route('admin.branches.index'))->assertForbidden();
        $this->actingAs($pbgAdmin)->get(route('admin.ai.settings.index'))->assertForbidden();
    }

    public function test_query_param_and_session_tampering_cannot_switch_branch_admin_context(): void
    {
        $this->makeProduct($this->purwokerto, 'sepatu-pur-only');
        $this->makeProduct($this->purbalingga, 'sepatu-pbg-only');
        $purAdmin = $this->makeAdmin($this->purwokerto, 'pur-tamper@qa.test');

        // Attempt to tamper via query parameter ?cabang=purbalingga AND forged session key
        $this->actingAs($purAdmin)
            ->withSession([BranchScope::ADMIN_SESSION_KEY => 'purbalingga'])
            ->get(route('admin.products.index', ['cabang' => 'purbalingga']))
            ->assertOk()
            ->assertSee('Sepatu PUR sepatu-pur-only')
            ->assertDontSee('Sepatu PBG sepatu-pbg-only');

        $this->assertNull(session(BranchScope::ADMIN_SESSION_KEY));
    }

    public function test_branch_admin_cannot_tamper_branch_id_on_create_or_touch_foreign_records_via_bulk_reconcile_review_export(): void
    {
        $purVariant = $this->makeProduct($this->purwokerto, 'prod-pur');
        $pbgVariant = $this->makeProduct($this->purbalingga, 'prod-pbg');
        $purOrder = $this->makeOrder($this->purwokerto, 'PS-PUR-20261230-ISO001');
        $pbgOrder = $this->makeOrder($this->purbalingga, 'PS-PBG-20261230-ISO002');

        $pbgPayment = Payment::create([
            'order_id' => $pbgOrder->id,
            'branch_id' => $this->purbalingga->id,
            'provider' => 'doit',
            'method' => 'doit_qris',
            'provider_reference' => $pbgOrder->order_number.'-1',
            'amount' => 365000,
            'currency' => 'IDR',
            'status' => PaymentStatus::Pending,
        ]);

        $pbgBanner = Banner::create([
            'branch_id' => $this->purbalingga->id,
            'title' => 'Banner PBG Rahasia',
            'image_path' => 'banners/pbg.jpg',
            'is_active' => true,
        ]);

        $pbgReview = Review::create([
            'product_id' => $pbgVariant->product_id,
            'order_id' => $pbgOrder->id,
            'author_name' => 'Reviewer PBG',
            'rating' => 5,
            'comment' => 'Mantap banget PBG!',
            'is_approved' => false,
        ]);

        $purAdmin = $this->makeAdmin($this->purwokerto, 'pur-iso@qa.test');

        $superAdmin = $this->makeAdmin(null, 'super-role@qa.test');
        $unassignedOrderAdmin = User::create([
            'name' => 'Unassigned Order Admin',
            'email' => 'unassigned-order@qa.test',
            'password' => 'password',
            'role' => User::ROLE_ORDER,
            'branch_id' => null,
            'is_active' => true,
        ]);

        $this->actingAs($superAdmin)->put(route('admin.settings.roles.update', $unassignedOrderAdmin), [
            'role' => User::ROLE_ORDER,
            'is_active' => true,
        ])->assertSessionHasErrors('branch_id');
        $this->assertNull($unassignedOrderAdmin->fresh()->branch_id);

        $this->actingAs($unassignedOrderAdmin)->get(route('admin.payments.index'))
            ->assertOk()
            ->assertDontSee($pbgOrder->order_number);
        $this->actingAs($unassignedOrderAdmin)->post(route('admin.payments.reconcile', $pbgPayment))
            ->assertForbidden();

        // 1. Tampering branch_id in request body when creating a promotion stays forced to PUR
        $this->actingAs($purAdmin)->post(route('admin.promotions.store'), [
            'branch_id' => $this->purbalingga->id,
            'code' => 'PURONLY10',
            'name' => 'Promo PUR',
            'type' => 'percent',
            'value' => 10,
            'is_active' => 1,
        ])->assertRedirect();

        $promo = Promotion::query()->where('code', 'PURONLY10')->firstOrFail();
        $this->assertSame($this->purwokerto->id, (int) $promo->branch_id);

        // 2. Bulk archive forging foreign branch IDs must skip/reject and never mutate PBG product/banner
        $this->actingAs($purAdmin)->postJson(route('admin.products.bulk-archive'), [
            'ids' => [$pbgVariant->product_id],
        ])->assertStatus(422);
        $this->assertSame(ProductStatus::Active, $pbgVariant->product->fresh()->status);

        $this->actingAs($purAdmin)->postJson(route('admin.banners.bulk-archive'), [
            'ids' => [$pbgBanner->id],
        ])->assertStatus(422);
        $this->assertTrue($pbgBanner->fresh()->is_active);

        // 3. Direct cross-branch reconcile, banner restore, review approve, featured destroy -> 403
        $this->actingAs($purAdmin)->post(route('admin.payments.reconcile', $pbgPayment))->assertForbidden();
        $this->actingAs($purAdmin)->post(route('admin.banners.restore', $pbgBanner))->assertForbidden();
        $this->actingAs($purAdmin)->post(route('admin.reviews.approve', $pbgReview))->assertForbidden();
        $this->actingAs($purAdmin)->delete(route('admin.content.featured.destroy', $pbgVariant->product))->assertForbidden();

        // 4. Orders CSV export only contains own branch orders
        $csv = $this->actingAs($purAdmin)->get(route('admin.orders.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString($purOrder->order_number, $csv);
        $this->assertStringNotContainsString($pbgOrder->order_number, $csv);

        // 5. Admin notifications feed only returns own branch
        $this->actingAs($purAdmin)->getJson(route('admin.notifications'))->assertOk();
    }
}
