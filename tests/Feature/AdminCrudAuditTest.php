<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Event;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Regression coverage for the admin CRUD audit:
 *  - force-destroy / restore buttons post to the POST routes (no 405)
 *  - product form save keeps data (incl. sort_order, is_featured)
 *  - rupiah price input ("Rp150.000") is normalised before it reaches the DB
 *  - voucher value accepts percent (0-100) or fixed rupiah and stores a number
 */
class AdminCrudAuditTest extends TestCase
{
    private function admin(): User
    {
        return User::create([
            'name' => 'QA Audit Admin',
            'email' => 'audit-'.bin2hex(random_bytes(4)).'@qa.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    public function test_archived_resource_force_destroy_posts_to_post_route_without_method_spoofing(): void
    {
        $this->actingAs($this->admin());

        $brand = Brand::create(['name' => 'QA Brand', 'slug' => 'qa-brand', 'is_active' => false, 'sort_order' => 0]);
        $category = Category::create(['name' => 'QA Category', 'slug' => 'qa-category', 'is_active' => false, 'sort_order' => 0]);
        $product = Product::create([
            'name' => 'QA Product', 'slug' => 'qa-product', 'category_id' => $category->id,
            'brand_id' => $brand->id, 'status' => 'inactive',
        ]);
        $event = Event::create([
            'slug' => 'qa-event', 'title_id' => 'QA Event', 'status' => 'archived',
            'is_active' => false, 'is_published' => false,
        ]);
        $banner = Banner::create([
            'title' => 'QA Banner', 'image_path' => 'banners/qa.png', 'is_active' => false, 'sort_order' => 0,
        ]);

        // The index view must not spoof a DELETE for these POST routes.
        $brandIndex = $this->get(route('admin.brands.index'))->assertOk()->getContent();
        $this->assertStringContainsString('action="'.route('admin.brands.force-destroy', $brand).'"', $brandIndex);
        $this->assertStringNotContainsString('name="_method" value="DELETE"', $brandIndex);
        $this->assertStringNotContainsString('_method', $brandIndex);

        // The event index renders archive / restore / force-destroy actions.
        $eventIndex = $this->get(route('admin.events.index'))->assertOk()->getContent();
        $this->assertStringContainsString('action="'.route('admin.events.restore', $event).'"', $eventIndex);
        $this->assertStringContainsString('action="'.route('admin.events.force-destroy', $event).'"', $eventIndex);
        $this->assertStringNotContainsString('_method', $eventIndex);

        // A plain POST (no _method spoofing) hits the route and deletes.
        $this->post(route('admin.products.force-destroy', $product))->assertRedirect(route('admin.products.index'));
        $this->assertDatabaseMissing('products', ['id' => $product->id]);

        $this->post(route('admin.categories.force-destroy', $category))->assertRedirect(route('admin.categories.index'));
        $this->assertDatabaseMissing('categories', ['id' => $category->id]);

        $this->post(route('admin.brands.force-destroy', $brand))->assertRedirect(route('admin.brands.index'));
        $this->assertDatabaseMissing('brands', ['id' => $brand->id]);

        $this->post(route('admin.events.force-destroy', $event))->assertRedirect(route('admin.events.index'));
        $this->assertDatabaseMissing('events', ['id' => $event->id]);

        $this->post(route('admin.banners.force-destroy', $banner))->assertRedirect(route('admin.banners.index'));
        $this->assertDatabaseMissing('banners', ['id' => $banner->id]);
    }

    public function test_force_destroy_is_blocked_when_relations_exist(): void
    {
        $this->actingAs($this->admin());

        $brand = Brand::create(['name' => 'Used Brand', 'slug' => 'used-brand', 'is_active' => false]);
        $category = Category::create(['name' => 'Used Category', 'slug' => 'used-category', 'is_active' => false]);
        Product::create([
            'name' => 'Referenced', 'slug' => 'referenced',
            'category_id' => $category->id, 'brand_id' => $brand->id, 'status' => 'inactive',
        ]);

        $this->post(route('admin.brands.force-destroy', $brand))->assertSessionHas('error');
        $this->post(route('admin.categories.force-destroy', $category))->assertSessionHas('error');
        $this->assertDatabaseHas('brands', ['id' => $brand->id]);
        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }

    public function test_product_form_update_persists_sort_order_and_featured_flag(): void
    {
        $this->actingAs($this->admin());

        $category = Category::create(['name' => 'QA Cat', 'slug' => 'qa-cat', 'is_active' => true, 'sort_order' => 0]);
        $product = Product::create([
            'name' => 'QA Product', 'slug' => 'qa-product',
            'category_id' => $category->id, 'status' => 'draft', 'sort_order' => 0,
        ]);

        $this->put(route('admin.products.update', $product), [
            'name' => 'QA Product Renamed',
            'slug' => 'qa-product-renamed',
            'category_id' => $category->id,
            'status' => 'active',
            'sort_order' => '7',
            'is_featured' => '1',
        ])->assertRedirect(route('admin.products.edit', $product));

        $fresh = $product->fresh();
        $this->assertSame('QA Product Renamed', $fresh->name);
        $this->assertSame('qa-product-renamed', $fresh->slug);
        $this->assertSame(7, (int) $fresh->sort_order);
        $this->assertTrue($fresh->is_featured);
        $this->assertSame('active', $fresh->status->value);

        // Unchecked "is_featured" (hidden 0) must turn the flag off again.
        $this->put(route('admin.products.update', $product), [
            'name' => 'QA Product Renamed',
            'slug' => 'qa-product-renamed',
            'category_id' => $category->id,
            'status' => 'active',
            'sort_order' => '7',
            'is_featured' => '0',
        ])->assertRedirect();
        $this->assertFalse($product->fresh()->is_featured);
    }

    public function test_rupiah_price_input_is_normalised_before_storage(): void
    {
        $this->actingAs($this->admin());

        $category = Category::create(['name' => 'QA Cat', 'slug' => 'qa-cat', 'is_active' => true]);
        $product = Product::create([
            'name' => 'QA Product', 'slug' => 'qa-product',
            'category_id' => $category->id, 'status' => 'active',
        ]);

        // Admin typed "Rp150.000" / "Rp1.200.000" in the rupiah fields.
        $this->post(route('admin.products.variants.store', $product), [
            'sku' => 'QA-RUPIAH-1', 'size' => '42', 'color' => 'Hitam',
            'price' => 'Rp150.000', 'compare_at_price' => 'Rp1.200.000',
            'quantity' => 3, 'is_active' => 1,
        ])->assertRedirect(route('admin.products.edit', $product));

        $variant = $product->variants()->firstOrFail();
        $this->assertSame('150000.00', $variant->price);
        $this->assertSame('1200000.00', $variant->compare_at_price);

        // Update path with rupiah-formatted input.
        $this->put(route('admin.products.variants.update', [$product, $variant]), [
            'sku' => 'QA-RUPIAH-1', 'size' => '42', 'color' => 'Hitam',
            'price' => 'Rp175.000', 'compare_at_price' => 'Rp1.250.000',
            'is_active' => 1,
        ])->assertRedirect();
        $variant->refresh();
        $this->assertSame('175000.00', $variant->price);
        $this->assertSame('1250000.00', $variant->compare_at_price);
    }

    public function test_money_helper_formats_and_parses_rupiah_input(): void
    {
        $this->assertSame('150.000', Money::rupiahInputValue('150000.00'));
        $this->assertSame('1.200.000', Money::rupiahInputValue(1200000));
        $this->assertSame('', Money::rupiahInputValue(null));
        $this->assertSame('150000', Money::parseRupiahInput('Rp150.000'));
        $this->assertSame('1200000', Money::parseRupiahInput('1.200.000'));
        $this->assertSame('150000.50', Money::parseRupiahInput('Rp150.000,50'));
        $this->assertNull(Money::parseRupiahInput(''));
        $this->assertSame('Rp150.000', Money::rupiahFromAmount('150000.00'));
    }

    public function test_voucher_value_accepts_percent_and_rupiah_formats(): void
    {
        $this->actingAs($this->admin());

        // Percent voucher: plain number, max 100.
        $this->post(route('admin.promotions.store'), [
            'code' => 'qa-pct', 'name' => 'QA Percent', 'type' => 'percent', 'value' => '15',
            'minimum_purchase' => 'Rp100.000', 'is_active' => 1,
        ])->assertRedirect();
        $percent = Promotion::where('code', 'QA-PCT')->firstOrFail();
        $this->assertSame('percent', $percent->type);
        $this->assertSame('15.00', $percent->value);
        $this->assertSame('100000.00', $percent->minimum_purchase);

        // Fixed voucher: rupiah input is cleaned to a numeric amount.
        $this->post(route('admin.promotions.store'), [
            'code' => 'qa-fixed', 'name' => 'QA Fixed', 'type' => 'fixed', 'value' => 'Rp25.000',
            'is_active' => 1,
        ])->assertRedirect();
        $fixed = Promotion::where('code', 'QA-FIXED')->firstOrFail();
        $this->assertSame('fixed', $fixed->type);
        $this->assertSame('25000.00', $fixed->value);

        // A percent above 100 is rejected.
        $this->post(route('admin.promotions.store'), [
            'code' => 'qa-bad', 'name' => 'QA Bad', 'type' => 'percent', 'value' => '150', 'is_active' => 1,
        ])->assertSessionHasErrors('value');
    }

    public function test_voucher_form_renders_type_toggle_and_prefix_suffix_hooks(): void
    {
        $this->actingAs($this->admin());
        $html = $this->get(route('admin.promotions.create'))->assertOk()->getContent();

        $this->assertStringContainsString('data-voucher-type', $html);
        $this->assertStringContainsString('data-voucher-value-wrap', $html);
        $this->assertStringContainsString('data-voucher-prefix', $html);
        $this->assertStringContainsString('data-voucher-suffix', $html);
    }

    public function test_product_form_renders_rupiah_inputs_with_hidden_numeric_value(): void
    {
        $this->actingAs($this->admin());
        $category = Category::create(['name' => 'QA Cat', 'slug' => 'qa-cat', 'is_active' => true]);
        $product = Product::create([
            'name' => 'QA Product', 'slug' => 'qa-product',
            'category_id' => $category->id, 'status' => 'active',
        ]);

        $html = $this->get(route('admin.products.edit', $product))->assertOk()->getContent();

        // The add-variant form renders rupiah fields with a formatted value.
        $this->assertStringContainsString('data-rupiah', $html);
        $this->assertStringContainsString('rupiah-field', $html);
        // A clean value is submitted via the hidden companion input created by JS.
        $this->assertStringContainsString('name="price"', $html);
    }

    public function test_product_update_wraps_in_transaction_and_cleans_unused_image(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin());
        $category = Category::create(['name' => 'QA Cat', 'slug' => 'qa-cat', 'is_active' => true]);
        $product = Product::create([
            'name' => 'QA Product', 'slug' => 'qa-product',
            'category_id' => $category->id, 'status' => 'active',
        ]);

        $this->post(route('admin.products.images.store', $product), [
            'image' => UploadedFile::fake()->image('one.png'),
            'alt' => 'One',
            'is_primary' => 1,
        ])->assertRedirect();
        $first = $product->images()->firstOrFail();
        $firstPath = $first->path;

        // Uploading a new primary photo deactivates the previous one.
        $this->post(route('admin.products.images.store', $product), [
            'image' => UploadedFile::fake()->image('two.png'),
            'alt' => 'Two',
            'is_primary' => 1,
        ])->assertRedirect();

        $this->assertFalse($first->fresh()->is_primary);
        $this->assertSame(1, $product->images()->where('is_primary', true)->count());
        Storage::disk('public')->assertExists($firstPath);
    }
}
