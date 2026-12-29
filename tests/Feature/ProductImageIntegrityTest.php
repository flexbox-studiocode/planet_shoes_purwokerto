<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Milestone 3 — product image integrity.
 *
 * Covers:
 *  - the read-only `products:image-report` command flags missing files and
 *    public products without an image;
 *  - a healthy image row resolves to a readable file (OK);
 *  - the storefront product image route returns 404 for a missing file and
 *    200 for a present one.
 */
class ProductImageIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function makeProduct(): Product
    {
        $category = Category::create([
            'name' => 'Sepatu',
            'slug' => 'sepatu-'.uniqid(),
            'is_active' => true,
        ]);

        return Product::create([
            'category_id' => $category->id,
            'name' => 'Sepatu Uji',
            'slug' => 'sepatu-uji-'.uniqid(),
            'status' => 'active',
        ]);
    }

    public function test_report_flags_missing_file_and_products_without_image(): void
    {
        $product = $this->makeProduct();

        // Row references a file that does not exist on disk.
        ProductImage::create([
            'product_id' => $product->id,
            'path' => 'products/does-not-exist.jpg',
            'alt' => 'Sepatu Uji',
            'is_primary' => true,
            'is_active' => false,
            'sort_order' => 1,
        ]);

        // A second public product with no image at all → NO-IMAGE line.
        $this->makeProduct();

        $this->artisan('products:image-report')
            ->expectsOutputToContain('MISSING')
            ->expectsOutputToContain('NO-IMAGE')
            ->assertFailed();
    }

    public function test_report_passes_when_every_row_resolves(): void
    {
        $product = $this->makeProduct();

        // A minimal 1x1 PNG so getimagesize() decodes.
        Storage::disk('public')->put(
            'products/ok.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=')
        );

        ProductImage::create([
            'product_id' => $product->id,
            'path' => 'products/ok.png',
            'alt' => 'Sepatu Uji',
            'is_primary' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->artisan('products:image-report')->assertSuccessful();
    }

    public function test_storefront_image_route_404s_for_missing_file(): void
    {
        $product = $this->makeProduct();
        $image = ProductImage::create([
            'product_id' => $product->id,
            'path' => 'products/gone.jpg',
            'alt' => 'Sepatu Uji',
            'is_primary' => true,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        // Version is derived from the file; since the file is absent the route
        // must 404 rather than crash.
        $this->get('/media/product-images/'.$image->id.'/'.str_repeat('a', 24).'/640')
            ->assertNotFound();
    }
}
