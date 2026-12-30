<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Regression coverage for the homepage 500 (SQLSTATE[42S22] Unknown column
 * 'products.deleted_at'): the Product model uses SoftDeletes, so the schema
 * must carry products.deleted_at and every storefront query must survive
 * soft-deleted rows, active rows, missing images and review-less products.
 */
class HomepageSoftDeletesRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_returns_200_with_schema_now_carrying_soft_deletes(): void
    {
        $this->withoutVite();

        $this->get('/')
            ->assertOk()
            ->assertSee('Temukan langkahmu.');

        $this->assertTrue(
            Schema::hasColumn('products', 'deleted_at'),
            'products.deleted_at must exist: the Product model uses SoftDeletes.'
        );
        $this->assertTrue(
            Schema::hasColumn('reviews', 'deleted_at'),
            'reviews.deleted_at must exist: the Review model uses SoftDeletes.'
        );
    }

    public function test_soft_deleted_product_is_hidden_and_active_product_shows(): void
    {
        $category = Category::create(['name' => 'QA kategori', 'slug' => 'qa-kategori', 'is_active' => true]);

        $visible = Product::create(['name' => 'QA Tampil', 'slug' => 'qa-tampil', 'category_id' => $category->id, 'status' => 'active']);
        $visible->variants()->create(['sku' => 'QA-VIS-40', 'size' => '40', 'price' => 150000, 'is_active' => true]);

        $hidden = Product::create(['name' => 'QA Terhapus', 'slug' => 'qa-terhapus', 'category_id' => $category->id, 'status' => 'active']);
        $hidden->variants()->create(['sku' => 'QA-HID-40', 'size' => '40', 'price' => 150000, 'is_active' => true]);
        $hidden->delete(); // soft delete

        $this->withoutVite();

        $response = $this->get('/')->assertOk();
        $response->assertSee('QA Tampil');
        $response->assertDontSee('QA Terhapus');

        // Soft-deleted row still exists in DB — deletion must never destroy data.
        $this->assertNotNull(Product::withTrashed()->find($hidden->id));
        $this->assertNotNull($hidden->deleted_at);
    }

    public function test_product_without_reviews_renders_normally(): void
    {
        $category = Category::create(['name' => 'QA norating', 'slug' => 'qa-norating', 'is_active' => true]);
        $product = Product::create(['name' => 'QA Tanpa Review', 'slug' => 'qa-tanpa-review', 'category_id' => $category->id, 'status' => 'active']);
        $product->variants()->create(['sku' => 'QA-NOR-40', 'size' => '40', 'price' => 200000, 'is_active' => true]);

        $this->withoutVite();
        $this->get('/')->assertOk()->assertSee('QA Tanpa Review');
        $this->get('/katalog')->assertOk()->assertSee('QA Tanpa Review');
        $this->get('/produk/qa-tanpa-review')->assertOk()->assertSee('QA Tanpa Review');
    }

    public function test_deleted_reviews_do_not_count_into_rating(): void
    {
        $category = Category::create(['name' => 'QA rating', 'slug' => 'qa-rating', 'is_active' => true]);
        $product = Product::create(['name' => 'QA Rating', 'slug' => 'qa-rating-product', 'category_id' => $category->id, 'status' => 'active']);
        $product->variants()->create(['sku' => 'QA-RAT-40', 'size' => '40', 'price' => 250000, 'is_active' => true]);

        $kept = $product->reviews()->create(['author_name' => 'Keep', 'rating' => 5, 'is_approved' => true]);
        $removed = $product->reviews()->create(['author_name' => 'Remove', 'rating' => 1, 'is_approved' => true]);
        $removed->delete(); // soft delete the 1-star review

        $this->withoutVite();

        // Average must come from the remaining approved review only: 5.0, not 3.0.
        $this->get('/')->assertOk()->assertSee('Rating 5.0 / 5');
        $this->get('/produk/qa-rating-product')->assertOk()->assertSee('5.0');

        $this->assertNotNull($removed->deleted_at);
    }

    public function test_product_with_missing_image_file_does_not_break_homepage(): void
    {
        $category = Category::create(['name' => 'QA img', 'slug' => 'qa-img', 'is_active' => true]);
        $product = Product::create(['name' => 'QA Rusak Gambar', 'slug' => 'qa-rusak-gambar', 'category_id' => $category->id, 'status' => 'active']);
        $product->variants()->create(['sku' => 'QA-IMG-40', 'size' => '40', 'price' => 300000, 'is_active' => true]);
        // Image row points at a path that does not exist on disk.
        $product->images()->create(['path' => 'produk/tidak-ada-999.jpg', 'is_primary' => true, 'is_active' => true]);

        $this->withoutVite();

        $this->get('/')->assertOk()->assertSee('QA Rusak Gambar');
        $this->get('/produk/qa-rusak-gambar')->assertOk();
    }

    public function test_catalog_and_product_routes_stay_branch_consistent(): void
    {
        $category = Category::create(['name' => 'QA branch', 'slug' => 'qa-branch', 'is_active' => true]);
        $product = Product::create(['name' => 'QA Branch Product', 'slug' => 'qa-branch-product', 'category_id' => $category->id, 'status' => 'active']);
        $product->variants()->create(['sku' => 'QA-BRN-40', 'size' => '40', 'price' => 175000, 'is_active' => true]);

        $this->withoutVite();

        foreach (['/', '/katalog', '/produk/qa-branch-product'] as $url) {
            $this->get($url)->assertOk();
        }

        // Soft-deleting a product removes it from all public pages.
        $product->delete();
        $this->get('/produk/qa-branch-product')->assertNotFound();
        $this->get('/katalog')->assertOk()->assertDontSee('QA Branch Product');
    }
}
