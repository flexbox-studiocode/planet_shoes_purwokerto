<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\MasterCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression coverage for the catalog master-data import and the admin
 * product/variant saving flow (see Daftar_Brand_&_kategori.xlsx).
 */
class MasterCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'QA Catalog Admin',
            'email' => 'catalog-'.bin2hex(random_bytes(3)).'@qa.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    public function test_master_catalog_seeder_imports_brands_and_categories(): void
    {
        $this->seed(MasterCatalogSeeder::class);

        // 49 brands and 23 master categories (plus the pre-existing category
        // row from the catalogue seed) from Daftar_Brand_&_kategori.xlsx.
        $this->assertSame(49, Brand::count());
        $this->assertTrue(Brand::where('name', 'Adidas')->where('is_active', true)->exists());
        $this->assertTrue(Brand::where('name', 'Nike')->exists());
        $this->assertTrue(Brand::where('name', 'Puma')->exists());

        $this->assertGreaterThanOrEqual(23, Category::count());
        $this->assertTrue(Category::where('name', 'SEPATU BOLA')->exists());
        $this->assertTrue(Category::where('name', 'SEPATU RUNNING')->exists());
        $this->assertTrue(Category::where('name', 'TAS')->exists());

        // Every seeded master brand/category is active and has a unique slug.
        $this->assertSame(49, Brand::where('is_active', true)->count());
        $this->assertSame(Brand::count(), Brand::distinct('slug')->count('slug'));
        $this->assertSame(Category::count(), Category::distinct('slug')->count('slug'));
    }

    public function test_master_catalog_seeder_is_idempotent(): void
    {
        $this->seed(MasterCatalogSeeder::class);
        $brands = Brand::count();
        $categories = Category::count();
        $firstBrand = Brand::orderBy('id')->firstOrFail();

        // Running the seeder again must not duplicate anything and must not
        // overwrite data that an admin has since changed.
        $firstBrand->update(['name' => 'Renamed by admin', 'is_active' => false]);

        $this->seed(MasterCatalogSeeder::class);

        $this->assertSame($brands, Brand::count());
        $this->assertSame($categories, Category::count());
        $this->assertDatabaseHas('brands', [
            'id' => $firstBrand->id,
            'name' => 'Renamed by admin',
            'is_active' => false,
        ]);
    }

    public function test_admin_product_form_offers_master_brand_and_category(): void
    {
        $this->seed(MasterCatalogSeeder::class);
        $this->actingAs($this->admin());

        $this->get(route('admin.products.create'))
            ->assertOk()
            ->assertSee('Adidas')
            ->assertSee('Nike')
            ->assertSee('SEPATU RUNNING');
    }

    public function test_variant_can_store_compare_at_price_below_selling_price_and_persist(): void
    {
        $this->seed(MasterCatalogSeeder::class);
        $this->actingAs($this->admin());

        $category = Category::where('name', 'SEPATU BOLA')->firstOrFail();
        $brand = Brand::where('name', 'Puma')->firstOrFail();

        $this->post(route('admin.products.store'), [
            'name' => 'Sepatu Puma',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'status' => 'draft',
        ])->assertRedirect();

        $product = Product::where('name', 'Sepatu Puma')->firstOrFail();

        // Task example: price 150000 with compare_at_price 100000 (below price).
        $this->post(route('admin.products.variants.store', $product), [
            'sku' => 'PUMA-BLK-44',
            'size' => '44',
            'color' => 'Hitam',
            'price' => '150000',
            'compare_at_price' => '100000',
            'quantity' => '12',
        ])->assertRedirect();

        $this->assertDatabaseHas('product_variants', [
            'sku' => 'PUMA-BLK-44',
            'size' => '44',
            'color' => 'Hitam',
            'price' => '150000.00',
            'compare_at_price' => '100000.00',
        ]);

        // Data survives a page refresh: the edit page shows the saved variant.
        $this->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee('PUMA-BLK-44')
            ->assertSee('Hitam');

        // Stock was recorded for the new variant.
        $variant = $product->variants()->firstOrFail();
        $this->assertSame(12, $variant->inventory()->firstOrFail()->quantity_on_hand);
    }

    public function test_duplicate_variant_combination_is_rejected_without_creating_rows(): void
    {
        $this->seed(MasterCatalogSeeder::class);
        $this->actingAs($this->admin());

        $category = Category::where('name', 'SEPATU BOLA')->firstOrFail();
        $this->post(route('admin.products.store'), [
            'name' => 'Sepatu Duplikat',
            'category_id' => $category->id,
            'status' => 'draft',
        ])->assertRedirect();
        $product = Product::where('name', 'Sepatu Duplikat')->firstOrFail();

        $payload = [
            'sku' => 'DUP-42',
            'size' => '42',
            'color' => 'Merah',
            'price' => '200000',
            'quantity' => '5',
        ];
        $this->post(route('admin.products.variants.store', $product), $payload)->assertRedirect();

        // Same size+color with a different SKU must be rejected as a duplicate.
        $this->post(route('admin.products.variants.store', $product), [
            ...$payload,
            'sku' => 'DUP-42-B',
        ])->assertSessionHasErrors('size');

        $this->assertSame(1, $product->variants()->count());
    }

    public function test_inactive_master_data_cannot_be_newly_selected_for_a_product(): void
    {
        $this->seed(MasterCatalogSeeder::class);
        $this->actingAs($this->admin());

        $category = Category::where('name', 'SEPATU BOLA')->firstOrFail();
        $brand = Brand::where('name', 'Puma')->firstOrFail();
        $brand->update(['is_active' => false]);

        $this->post(route('admin.products.store'), [
            'name' => 'Produk Brand Nonaktif',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'status' => 'draft',
        ])->assertSessionHasErrors('brand_id');

        $this->assertDatabaseMissing('products', ['name' => 'Produk Brand Nonaktif']);
    }

    public function test_storefront_brand_directory_uses_database_master_data(): void
    {
        $this->seed(MasterCatalogSeeder::class);

        $this->get('/brand')
            ->assertOk()
            ->assertSee('brand-directory', false)
            ->assertSee('Adidas')
            ->assertSee('Nike');
    }

    public function test_storefront_category_directory_uses_database_master_data(): void
    {
        $this->seed(MasterCatalogSeeder::class);

        $this->get('/kategori')
            ->assertOk()
            ->assertSee('SEPATU RUNNING');
    }
}
