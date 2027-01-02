<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\Banner;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\PromotionUsage;
use App\Models\SystemActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ControlCenterTest extends TestCase
{
    private Branch $purwokerto;

    private Branch $purbalingga;

    private User $superAdmin;

    private User $purAdmin;

    private User $pbgAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $this->purwokerto = Branch::create([
            'code' => 'PUR',
            'slug' => Branch::PURWOKERTO,
            'name' => 'Planet Shoes Purwokerto',
            'address' => 'Purwokerto',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->purbalingga = Branch::create([
            'code' => 'PBG',
            'slug' => Branch::PURBALINGGA,
            'name' => 'Planet Shoes Purbalingga',
            'address' => 'Purbalingga',
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@cc.test',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'branch_id' => null,
            'is_active' => true,
        ]);

        $this->purAdmin = User::create([
            'name' => 'Admin PUR',
            'email' => 'pur@cc.test',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'branch_id' => $this->purwokerto->id,
            'is_active' => true,
        ]);

        $this->pbgAdmin = User::create([
            'name' => 'Admin PBG',
            'email' => 'pbg@cc.test',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'branch_id' => $this->purbalingga->id,
            'is_active' => true,
        ]);
    }

    public function test_non_super_admins_are_denied_access_and_bulk_actions(): void
    {
        $orderAdmin = User::create([
            'name' => 'Order Admin',
            'email' => 'order@cc.test',
            'password' => 'password123',
            'role' => User::ROLE_ORDER,
            'branch_id' => $this->purwokerto->id,
            'is_active' => true,
        ]);

        foreach ([$this->purAdmin, $this->pbgAdmin, $orderAdmin] as $user) {
            $this->actingAs($user)
                ->get(route('admin.control-center'))
                ->assertForbidden();

            $this->actingAs($user)
                ->post(route('admin.control-center.bulk-action'), [
                    'module' => 'products',
                    'action' => 'archive',
                    'ids' => [1],
                ])
                ->assertForbidden();
        }
    }

    public function test_overview_and_tabs_render_with_branch_filter(): void
    {
        $category = Category::create(['name' => 'Sepatu Lari', 'slug' => 'sepatu-lari', 'is_active' => true]);
        Product::create(['branch_id' => $this->purwokerto->id, 'category_id' => $category->id, 'name' => 'Produk PUR Only', 'slug' => 'produk-pur-only', 'status' => ProductStatus::Active]);
        Product::create(['branch_id' => $this->purbalingga->id, 'category_id' => $category->id, 'name' => 'Produk PBG Only', 'slug' => 'produk-pbg-only', 'status' => ProductStatus::Active]);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.control-center', ['tab' => 'products', 'cabang' => 'purwokerto']))
            ->assertOk()
            ->assertSee('Produk PUR Only')
            ->assertDontSee('Produk PBG Only');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.control-center', ['tab' => 'products', 'cabang' => 'all']))
            ->assertOk()
            ->assertSee('Produk PUR Only')
            ->assertSee('Produk PBG Only');
    }

    public function test_bulk_product_lifecycle_respects_confirmation_branch_scope_and_order_history(): void
    {
        $category = Category::create(['name' => 'Futsal', 'slug' => 'futsal', 'is_active' => true]);

        $orderedProduct = Product::create(['branch_id' => $this->purwokerto->id, 'category_id' => $category->id, 'name' => 'Ordered Shoe', 'slug' => 'ordered-shoe', 'status' => ProductStatus::Active]);
        $orderedVariant = $orderedProduct->variants()->create(['branch_id' => $this->purwokerto->id, 'sku' => 'ORD-40', 'size' => '40', 'price' => 250000, 'is_active' => true]);
        $order = Order::create([
            'branch_id' => $this->purwokerto->id,
            'order_number' => 'CC-ORD-001',
            'access_token' => str_repeat('a', 64),
            'recipient_name' => 'Budi',
            'recipient_phone' => '08123456789',
            'address' => 'Jl. Jenderal Sudirman',
            'province' => 'Jawa Tengah',
            'city' => 'Banyumas',
            'district' => 'Purwokerto Timur',
            'subtotal' => 250000,
            'grand_total' => 250000,
            'payment_status' => 'paid',
            'order_status' => 'completed',
            'placed_at' => now(),
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_variant_id' => $orderedVariant->id,
            'product_name' => $orderedProduct->name,
            'sku' => 'ORD-40',
            'variant_size' => '40',
            'unit_price' => 250000,
            'quantity' => 1,
            'line_total' => 250000,
        ]);

        Storage::disk('public')->put('products/deletable.png', 'png-data');
        $deletableProduct = Product::create(['branch_id' => $this->purwokerto->id, 'category_id' => $category->id, 'name' => 'Deletable Shoe', 'slug' => 'deletable-shoe', 'status' => ProductStatus::Active]);
        $deletableProduct->images()->create(['path' => 'products/deletable.png', 'is_primary' => true, 'is_active' => true]);

        $pbgProduct = Product::create(['branch_id' => $this->purbalingga->id, 'category_id' => $category->id, 'name' => 'PBG Untouched', 'slug' => 'pbg-untouched', 'status' => ProductStatus::Active]);

        $this->actingAs($this->superAdmin);

        // Destructive action without confirmation must be rejected.
        $this->postJson(route('admin.control-center.bulk-action'), [
            'module' => 'products',
            'action' => 'force_delete',
            'ids' => [$deletableProduct->id],
        ])->assertStatus(422);
        $this->assertDatabaseHas('products', ['id' => $deletableProduct->id]);

        // Set active branch scope to Purwokerto.
        $this->get(route('admin.control-center', ['cabang' => 'purwokerto']))->assertOk();

        // Force delete attempts all 3: deletable succeeds, ordered & PBG are safely skipped.
        $response = $this->postJson(route('admin.control-center.bulk-action'), [
            'module' => 'products',
            'action' => 'force_delete',
            'ids' => [$orderedProduct->id, $deletableProduct->id, $pbgProduct->id],
            'confirmed' => true,
        ])->assertOk();

        $this->assertSame(1, $response->json('succeeded'));
        $this->assertArrayHasKey($orderedProduct->id, $response->json('skipped'));
        $this->assertArrayHasKey($pbgProduct->id, $response->json('skipped'));

        $this->assertDatabaseMissing('products', ['id' => $deletableProduct->id]);
        Storage::disk('public')->assertMissing('products/deletable.png');
        $this->assertDatabaseHas('products', ['id' => $orderedProduct->id]);
        $this->assertDatabaseHas('products', ['id' => $pbgProduct->id]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'control_center.product.force_delete', 'source' => 'control_center']);
        $this->assertDatabaseHas('system_activity_logs', ['event' => 'control_center.bulk_action', 'component' => 'admin.control_center']);
    }

    public function test_dependency_guards_and_protected_modules_are_enforced(): void
    {
        $usedCategory = Category::create(['name' => 'Dipakai', 'slug' => 'dipakai', 'is_active' => true]);
        $unusedCategory = Category::create(['name' => 'Kosong', 'slug' => 'kosong', 'is_active' => true]);
        $usedBrand = Brand::create(['name' => 'Brand Dipakai', 'slug' => 'brand-dipakai', 'is_active' => true]);
        $unusedBrand = Brand::create(['name' => 'Brand Kosong', 'slug' => 'brand-kosong', 'is_active' => true]);

        Product::create(['branch_id' => $this->purwokerto->id, 'category_id' => $usedCategory->id, 'brand_id' => $usedBrand->id, 'name' => 'Anchored', 'slug' => 'anchored', 'status' => ProductStatus::Active]);

        $order = Order::create([
            'branch_id' => $this->purwokerto->id,
            'order_number' => 'CC-PROMO-001',
            'access_token' => str_repeat('b', 64),
            'recipient_name' => 'Siti',
            'recipient_phone' => '08123456780',
            'address' => 'Jl. Merdeka',
            'province' => 'Jawa Tengah',
            'city' => 'Banyumas',
            'district' => 'Purwokerto Barat',
            'subtotal' => 100000,
            'grand_total' => 90000,
            'payment_status' => 'paid',
            'order_status' => 'completed',
            'placed_at' => now(),
        ]);

        $usedPromo = Promotion::create(['branch_id' => $this->purwokerto->id, 'code' => 'USED10', 'name' => 'Used', 'type' => 'percent', 'value' => 10, 'is_active' => true]);
        PromotionUsage::create(['promotion_id' => $usedPromo->id, 'order_id' => $order->id, 'amount' => 10000]);
        $unusedPromo = Promotion::create(['branch_id' => $this->purwokerto->id, 'code' => 'FREE10', 'name' => 'Free', 'type' => 'percent', 'value' => 10, 'is_active' => true]);

        $customer = Customer::create(['name' => 'Ani', 'email' => 'ani@cc.test', 'password' => 'password123', 'is_active' => true]);

        Storage::disk('public')->put('banners/cc-banner.png', 'img');
        $banner = Banner::create(['branch_id' => $this->purwokerto->id, 'title' => 'Banner CC', 'image_path' => 'banners/cc-banner.png', 'is_active' => true]);

        $event = Event::create(['branch_id' => $this->purwokerto->id, 'slug' => 'event-cc', 'title_id' => 'Event CC', 'status' => Event::STATUS_DRAFT, 'is_published' => false, 'is_active' => true]);

        Storage::disk('local')->put('backups/cc-test.zip', 'zip-bytes');
        $backup = Backup::create([
            'backup_uid' => 'PS-BKP-CCTEST',
            'type' => Backup::TYPE_EXPORT,
            'filename' => 'cc-test.zip',
            'storage_disk' => 'local',
            'storage_path' => 'backups/cc-test.zip',
            'created_by' => $this->superAdmin->id,
            'actor_name' => $this->superAdmin->name,
            'actor_role' => $this->superAdmin->role,
            'branch_id' => $this->purwokerto->id,
            'scope_label' => 'Planet Shoes Purwokerto',
            'modules' => ['products'],
            'status' => Backup::STATUS_COMPLETED,
            'progress' => 100,
            'archive_size' => 9,
        ]);

        $this->actingAs($this->superAdmin);

        // Protected modules cannot be submitted to bulk-action.
        foreach (['orders', 'payments', 'shipments', 'audit_logs'] as $protected) {
            $this->postJson(route('admin.control-center.bulk-action'), [
                'module' => $protected,
                'action' => 'delete',
                'ids' => [1],
                'confirmed' => true,
            ])->assertStatus(422);
        }

        // Customers cannot be deleted, only suspended/activated.
        $this->postJson(route('admin.control-center.bulk-action'), [
            'module' => 'customers',
            'action' => 'delete',
            'ids' => [$customer->id],
            'confirmed' => true,
        ])->assertStatus(422);

        $this->postJson(route('admin.control-center.bulk-action'), [
            'module' => 'customers',
            'action' => 'suspend',
            'ids' => [$customer->id],
        ])->assertOk()->assertJsonPath('succeeded', 1);
        $this->assertFalse((bool) $customer->fresh()->is_active);

        // Categories / Brands / Promotions respect foreign-key dependencies.
        $this->postJson(route('admin.control-center.bulk-action'), ['module' => 'categories', 'action' => 'delete', 'ids' => [$usedCategory->id, $unusedCategory->id], 'confirmed' => true])->assertOk()->assertJsonPath('succeeded', 1);
        $this->assertDatabaseHas('categories', ['id' => $usedCategory->id]);
        $this->assertDatabaseMissing('categories', ['id' => $unusedCategory->id]);

        $this->postJson(route('admin.control-center.bulk-action'), ['module' => 'brands', 'action' => 'delete', 'ids' => [$usedBrand->id, $unusedBrand->id], 'confirmed' => true])->assertOk()->assertJsonPath('succeeded', 1);
        $this->assertDatabaseHas('brands', ['id' => $usedBrand->id]);
        $this->assertDatabaseMissing('brands', ['id' => $unusedBrand->id]);

        $this->postJson(route('admin.control-center.bulk-action'), ['module' => 'promotions', 'action' => 'delete', 'ids' => [$usedPromo->id, $unusedPromo->id], 'confirmed' => true])->assertOk()->assertJsonPath('succeeded', 1);
        $this->assertDatabaseHas('promotions', ['id' => $usedPromo->id]);
        $this->assertDatabaseMissing('promotions', ['id' => $unusedPromo->id]);

        // Event publish + Banner delete + Backup archive delete.
        $this->postJson(route('admin.control-center.bulk-action'), ['module' => 'events', 'action' => 'publish', 'ids' => [$event->id]])->assertOk()->assertJsonPath('succeeded', 1);
        $this->assertTrue((bool) $event->fresh()->is_published);

        $this->postJson(route('admin.control-center.bulk-action'), ['module' => 'banners', 'action' => 'delete', 'ids' => [$banner->id], 'confirmed' => true])->assertOk()->assertJsonPath('succeeded', 1);
        Storage::disk('public')->assertMissing('banners/cc-banner.png');

        $this->postJson(route('admin.control-center.bulk-action'), ['module' => 'backups', 'action' => 'delete_archive', 'ids' => [$backup->id], 'confirmed' => true])->assertOk()->assertJsonPath('succeeded', 1);
        Storage::disk('local')->assertMissing('backups/cc-test.zip');
        $this->assertNotNull($backup->fresh()->deleted_archive_at);
        $this->assertGreaterThan(0, AuditLog::query()->count());
        $this->assertGreaterThan(0, SystemActivityLog::query()->count());
    }
}
