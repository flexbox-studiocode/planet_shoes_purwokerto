<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminBulkArchiveTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = User::ROLE_ADMIN): User
    {
        return User::create([
            'name' => 'QA '.ucfirst($role),
            'email' => $role.'-bulk-'.bin2hex(random_bytes(4)).'@qa.test',
            'password' => 'password',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function category(string $name = 'Sepatu Running', bool $active = true): Category
    {
        return Category::create([
            'name' => $name,
            'slug' => str($name)->slug()->value(),
            'is_active' => $active,
        ]);
    }

    private function product(Category $category, string $name = 'Sepatu Uji', string $status = 'active'): Product
    {
        return Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => str($name)->slug()->value(),
            'status' => $status,
        ]);
    }

    private function variant(Product $product, string $sku, string $size = '42', int $stock = 5): ProductVariant
    {
        $variant = $product->variants()->create([
            'sku' => $sku,
            'size' => $size,
            'color' => 'Hitam',
            'price' => '500000.00',
            'is_active' => true,
        ]);

        app(InventoryService::class)->adjust($variant, $stock, InventoryMovementType::InitialStock);

        return $variant;
    }

    public function test_single_product_is_archived_using_inactive_status_and_never_deleted(): void
    {
        $product = $this->product($this->category());

        $this->actingAs($this->admin())
            ->delete(route('admin.products.destroy', $product))
            ->assertRedirect(route('admin.products.index'));

        $this->assertDatabaseHas('products', ['id' => $product->id, 'status' => 'inactive']);
    }

    public function test_bulk_archive_archives_multiple_products_but_leaves_the_rest_alone(): void
    {
        $category = $this->category();
        $targets = collect(['Sepatu A', 'Sepatu B', 'Sepatu C'])->map(fn ($name) => $this->product($category, $name));
        $untouched = $this->product($category, 'Sepatu D');

        $this->actingAs($this->admin())
            ->post(route('admin.products.bulk-archive'), ['ids' => $targets->pluck('id')->all()])
            ->assertRedirect();

        foreach ($targets as $product) {
            $this->assertSame('inactive', $product->fresh()->status->value);
        }
        $this->assertSame('active', $untouched->fresh()->status->value);
    }

    public function test_bulk_archive_rejects_invalid_and_empty_id_payloads(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.products.bulk-archive'), ['ids' => []])
            ->assertSessionHas('error');

        $this->actingAs($admin)
            ->post(route('admin.products.bulk-archive'), ['ids' => ['abc', -5, 0]])
            ->assertSessionHas('error');

        $this->actingAs($admin)
            ->postJson(route('admin.products.bulk-archive'), ['ids' => [999999]])
            ->assertOk()
            ->assertJsonPath('archived', 0);
    }

    public function test_bulk_archive_requires_permission(): void
    {
        $product = $this->product($this->category());

        $this->actingAs($this->admin(User::ROLE_ORDER))
            ->post(route('admin.products.bulk-archive'), ['ids' => [$product->id]])
            ->assertForbidden();

        $this->assertSame('active', $product->fresh()->status->value);
    }

    public function test_category_with_active_products_is_skipped_with_a_reason(): void
    {
        $category = $this->category('Sepatu Futsal');
        $this->product($category, 'Sepatu Futsal Uji');
        $empty = $this->category('Kategori Kosong');

        $this->actingAs($this->admin())
            ->post(route('admin.categories.bulk-archive'), ['ids' => [$category->id, $empty->id]])
            ->assertRedirect();

        $this->assertTrue($category->fresh()->is_active, 'Category with active products must stay active.');
        $this->assertFalse($empty->fresh()->is_active, 'Empty category must be archived.');
    }

    public function test_brand_with_active_products_is_skipped_while_others_archive(): void
    {
        $category = $this->category();
        $brand = Brand::create(['name' => 'Brand Uji', 'slug' => 'brand-uji', 'is_active' => true]);
        $other = Brand::create(['name' => 'Brand Lain', 'slug' => 'brand-lain', 'is_active' => true]);
        $product = $this->product($category, 'Sepatu Brand Uji');
        $product->update(['brand_id' => $brand->id]);

        $this->actingAs($this->admin())
            ->post(route('admin.brands.bulk-archive'), ['ids' => [$brand->id, $other->id]])
            ->assertRedirect();

        $this->assertTrue($brand->fresh()->is_active);
        $this->assertFalse($other->fresh()->is_active);
    }

    public function test_variant_archive_keeps_inventory_and_movements_intact(): void
    {
        $product = $this->product($this->category());
        $variant = $this->variant($product, 'ARCH-42', '42', 7);
        $other = $this->variant($product, 'ARCH-43', '43', 3);

        $inventoryBefore = Inventory::where('product_variant_id', $variant->id)->first()->quantity_on_hand;
        $movementsBefore = InventoryMovement::where('product_variant_id', $variant->id)->count();

        $this->actingAs($this->admin())
            ->post(route('admin.inventory.bulk-archive'), ['ids' => [$variant->id]])
            ->assertRedirect();

        $this->assertFalse($variant->fresh()->is_active);
        $this->assertTrue($other->fresh()->is_active);
        $this->assertSame($inventoryBefore, Inventory::where('product_variant_id', $variant->id)->first()->quantity_on_hand);
        $this->assertSame($movementsBefore, InventoryMovement::where('product_variant_id', $variant->id)->count());
        $this->assertDatabaseHas('product_variants', ['id' => $variant->id]);
    }

    public function test_archived_variant_cannot_be_purchased(): void
    {
        $product = $this->product($this->category());
        $variant = $this->variant($product, 'NOPURCHASE-42', '42', 5);
        $variant->update(['is_active' => false]);

        $this->postJson(route('cart.items.store'), ['variant_id' => $variant->id, 'quantity' => 1])
            ->assertStatus(422);
    }

    public function test_banner_and_featured_bulk_operations(): void
    {
        $bannerA = Banner::create(['title' => 'Banner A', 'image_path' => 'banners/a.jpg', 'is_active' => true]);
        $bannerB = Banner::create(['title' => 'Banner B', 'image_path' => 'banners/b.jpg', 'is_active' => true]);
        $bannerC = Banner::create(['title' => 'Banner C', 'image_path' => 'banners/c.jpg', 'is_active' => true]);

        $category = $this->category();
        $featuredA = $this->product($category, 'Unggulan A');
        $featuredB = $this->product($category, 'Unggulan B');
        $featuredA->update(['is_featured' => true]);
        $featuredB->update(['is_featured' => true]);

        $this->actingAs($this->admin())
            ->post(route('admin.banners.bulk-archive'), ['ids' => [$bannerA->id, $bannerB->id]])
            ->assertRedirect();
        $this->assertFalse($bannerA->fresh()->is_active);
        $this->assertFalse($bannerB->fresh()->is_active);
        $this->assertTrue($bannerC->fresh()->is_active);
        // Banner file path is preserved for audit/rollback.
        $this->assertSame('banners/a.jpg', $bannerA->fresh()->image_path);

        $this->actingAs($this->admin())
            ->post(route('admin.content.featured.bulk-destroy'), ['ids' => [$featuredA->id, $featuredB->id]])
            ->assertRedirect();
        $this->assertFalse($featuredA->fresh()->is_featured);
        $this->assertFalse($featuredB->fresh()->is_featured);
    }

    public function test_promotion_bulk_archive_keeps_usage_history(): void
    {
        $promotion = Promotion::create([
            'code' => 'BULK10', 'name' => 'Voucher bulk', 'type' => 'percent',
            'value' => 10, 'minimum_purchase' => 0, 'is_active' => true,
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.promotions.bulk-archive'), ['ids' => [$promotion->id]])
            ->assertRedirect();

        $this->assertFalse($promotion->fresh()->is_active);
        $this->assertDatabaseHas('promotions', ['id' => $promotion->id]);
    }

    public function test_bulk_archive_json_response_reports_count_and_message(): void
    {
        $category = $this->category();
        $products = collect(['A', 'B'])->map(fn ($n) => $this->product($category, 'Produk '.$n));

        $this->actingAs($this->admin())
            ->postJson(route('admin.products.bulk-archive'), ['ids' => $products->pluck('id')->all()])
            ->assertOk()
            ->assertJsonPath('archived', 2)
            ->assertJsonFragment(['message' => '2 produk diarsipkan.']);
    }

    public function test_bulk_archive_limits_payload_size(): void
    {
        $ids = range(1, 300);

        $this->actingAs($this->admin())
            ->postJson(route('admin.products.bulk-archive'), ['ids' => $ids])
            ->assertStatus(422);
    }

    public function test_guests_cannot_reach_bulk_archive_endpoints(): void
    {
        foreach ([
            'admin.products.bulk-archive',
            'admin.categories.bulk-archive',
            'admin.brands.bulk-archive',
            'admin.inventory.bulk-archive',
            'admin.banners.bulk-archive',
            'admin.promotions.bulk-archive',
            'admin.content.featured.bulk-destroy',
        ] as $route) {
            $this->post(route($route), ['ids' => [1]])
                ->assertRedirect(route('admin.login'));
        }
    }

    public function test_admin_index_pages_render_with_bulk_controls(): void
    {
        $this->actingAs($this->admin());

        $category = $this->category('Kategori QA');
        Brand::create(['name' => 'Brand QA', 'slug' => 'brand-qa', 'is_active' => true]);
        $product = $this->product($category, 'Produk QA');
        $product->update(['is_featured' => true]);
        $product->variants()->create([
            'sku' => 'QA-42', 'size' => '42', 'color' => 'Hitam',
            'price' => '500000.00', 'is_active' => true,
        ]);
        Banner::create(['title' => 'Banner QA', 'image_path' => 'banners/qa.jpg', 'is_active' => true]);
        Promotion::create([
            'code' => 'QA10', 'name' => 'Voucher QA', 'type' => 'percent',
            'value' => 10, 'minimum_purchase' => 0, 'is_active' => true,
        ]);
        foreach ([
            'admin.products.index',
            'admin.categories.index',
            'admin.brands.index',
            'admin.inventory.index',
            'admin.banners.index',
            'admin.promotions.index',
            'admin.content.index',
        ] as $route) {
            $this->get(route($route))
                ->assertOk()
                ->assertSee('data-bulk-item', false)
                ->assertSee('data-bulk-all', false);
        }
    }
}
