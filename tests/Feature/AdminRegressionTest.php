<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Brand;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminRegressionTest extends TestCase
{
    public function test_blank_optional_numeric_fields_use_schema_defaults(): void
    {
        $this->actingAs($this->admin());
        Storage::fake('public');

        foreach (['brands' => Brand::class, 'categories' => Category::class, 'branches' => Branch::class] as $route => $model) {
            $this->post(route("admin.$route.store"), ['name' => 'QA '.$route, 'sort_order' => '', 'is_active' => 1])->assertRedirect();
            $record = $model::firstOrFail();
            $this->assertSame(0, (int) $record->sort_order);
            $this->put(route("admin.$route.update", $record), ['name' => $record->name, 'slug' => $record->slug, 'sort_order' => 8, 'is_active' => 1])->assertRedirect();
            $this->assertSame(8, (int) $record->fresh()->sort_order);
            $this->put(route("admin.$route.update", $record), ['name' => $record->name, 'sort_order' => '', 'is_active' => 1])->assertRedirect();
            $this->assertSame(0, (int) $record->fresh()->sort_order);
        }

        $this->post(route('admin.promotions.store'), ['name' => 'QA voucher', 'code' => 'QA', 'type' => 'percent', 'value' => 10, 'minimum_purchase' => '', 'is_active' => 1])->assertRedirect();
        $this->assertSame(0.0, (float) Promotion::firstOrFail()->minimum_purchase);
        $this->post(route('admin.banners.store'), ['title' => 'QA banner', 'sort_order' => '', 'image' => UploadedFile::fake()->image('banner.png'), 'is_active' => 1])->assertRedirect();
        $this->assertSame(0, (int) Banner::firstOrFail()->sort_order);
    }

    public function test_navigation_marks_only_one_exact_matching_link(): void
    {
        $this->actingAs($this->admin());
        foreach (['admin.settings.integrations', 'admin.settings.roles', 'admin.settings.activity', 'admin.inventory.movements'] as $route) {
            $response = $this->get(route($route))->assertOk();
            $document = new \DOMDocument;
            $previous = libxml_use_internal_errors(true);
            try {
                $document->loadHTML($response->getContent());
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
            $xpath = new \DOMXPath($document);
            $active = $xpath->query('//aside//a[@aria-current="page"]');
            $this->assertSame(1, $active->length);
            $this->assertSame(route($route), $active->item(0)->getAttribute('href'));
            $this->assertSame(1, $xpath->query('//aside//details[@class="admin-parent-nav" and @open]')->length);
        }
    }

    public function test_archive_keeps_catalog_relationships_and_hides_product(): void
    {
        $this->actingAs($this->admin());
        $category = Category::create(['name' => 'QA category', 'slug' => 'qa-category', 'is_active' => true]);
        $brand = Brand::create(['name' => 'QA brand', 'slug' => 'qa-brand', 'is_active' => true]);
        $product = Product::create(['name' => 'QA product', 'slug' => 'qa-product', 'category_id' => $category->id, 'brand_id' => $brand->id, 'status' => 'active']);
        $this->delete(route('admin.categories.destroy', $category))->assertSessionHas('error');
        $this->delete(route('admin.brands.destroy', $brand))->assertSessionHas('error');
        $this->assertTrue($category->fresh()->is_active);
        $this->assertTrue($brand->fresh()->is_active);

        $this->delete(route('admin.products.destroy', $product))->assertRedirect();
        $this->get(route('product', $product->slug))->assertNotFound();
        $this->delete(route('admin.categories.destroy', $category))->assertRedirect();
        $this->delete(route('admin.brands.destroy', $brand))->assertRedirect();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'category_id' => $category->id, 'brand_id' => $brand->id, 'status' => 'inactive']);
    }

    public function test_uploaded_primary_photo_is_serialized_and_archived_photo_is_hidden(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin());
        $category = Category::create(['name' => 'QA category', 'slug' => 'qa-category', 'is_active' => true]);
        $product = Product::create(['name' => 'QA product', 'slug' => 'qa-product', 'category_id' => $category->id, 'status' => 'active']);
        $this->post(route('admin.products.images.store', $product), [
            'image' => UploadedFile::fake()->image('photo.png'),
            'alt' => 'QA uploaded photograph',
            'is_primary' => 1,
        ])->assertRedirect();
        $image = $product->images()->firstOrFail();
        Storage::disk('public')->assertExists($image->path);
        $this->get(route('product', $product->slug))->assertOk()->assertViewHas('product', fn (Product $record) => $record->toArray()['primary_image'] === $image->path);
        $this->get(route('catalog'))->assertOk()->assertViewHas('catalogProducts', fn ($records) => $records->first()->toArray()['primary_image'] === $image->path);

        $this->delete(route('admin.products.images.destroy', [$product, $image]))->assertRedirect();
        $this->assertDatabaseHas('product_images', ['id' => $image->id, 'is_active' => false]);
        Storage::disk('public')->assertExists($image->path);
        $this->get(route('product', $product->slug))->assertOk()->assertViewHas('product', fn (Product $record) => $record->images->isEmpty() && $record->primary_image === null);
        $this->get(route('admin.products.edit', $product))->assertOk()->assertDontSee('QA uploaded photograph');
    }

    public function test_customer_session_cannot_authorize_admin_routes(): void
    {
        $customer = Customer::create(['name' => 'QA customer', 'email' => 'customer-guard@qa.test', 'password' => 'password', 'is_active' => true]);
        $this->actingAs($customer, 'customer');
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.categories.store'), ['name' => 'Forbidden category'])->assertRedirect(route('admin.login'));
        $this->assertDatabaseMissing('categories', ['name' => 'Forbidden category']);
        $this->assertAuthenticatedAs($customer, 'customer');
        $this->assertGuest('web');
    }

    private function admin(): User
    {
        return User::create(['name' => 'QA Admin', 'email' => 'browser-admin@qa.test', 'password' => 'password', 'role' => User::ROLE_ADMIN, 'is_active' => true]);
    }
}

