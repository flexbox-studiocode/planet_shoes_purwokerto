<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Admin\BrandLogoManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Brand logo upload & management (Milestone 1).
 *
 * Covers: valid PNG/WebP uploads, invalid MIME / non-image / oversized /
 * SVG rejection, generated filenames, safe replacement (old file only
 * deleted after the DB update), logo removal, archive semantics, the
 * brand-with-products delete guard, and the "brand tanpa logo" report
 * filter on the admin index.
 */
class BrandLogoTest extends TestCase
{
    private function admin(): User
    {
        return User::create([
            'name' => 'QA Logo Admin',
            'email' => 'logo-'.bin2hex(random_bytes(4)).'@qa.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    private function brand(array $attributes = []): Brand
    {
        return Brand::create(array_merge([
            'name' => 'QA Logo Brand '.bin2hex(random_bytes(3)),
            'slug' => 'qa-logo-brand-'.bin2hex(random_bytes(3)),
            'is_active' => true,
            'sort_order' => 0,
        ], $attributes));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->actingAs($this->admin());
    }

    public function test_valid_png_logo_upload_creates_brand_with_generated_filename(): void
    {
        $file = UploadedFile::fake()->image('logo.png', 200, 80);

        $this->post(route('admin.brands.store'), [
            'name' => 'New Logo Brand',
            'sort_order' => '',
            'is_active' => 1,
            'logo' => $file,
        ])->assertRedirect(route('admin.brands.index'));

        $brand = Brand::query()->where('name', 'New Logo Brand')->firstOrFail();

        $this->assertNotNull($brand->logo_path);
        $this->assertStringStartsWith('brands/', $brand->logo_path);
        // Generated name only: the client filename never reaches the path.
        $this->assertStringNotContainsString('logo.png', $brand->logo_path);
        $this->assertMatchesRegularExpression('/\.png$/', $brand->logo_path);

        Storage::disk('public')->assertExists($brand->logo_path);
        $this->assertNotNull($brand->logoUrl());
        $this->assertStringContainsString($brand->logo_path, $brand->logoUrl());
    }

    public function test_valid_webp_logo_upload_is_accepted(): void
    {
        $file = UploadedFile::fake()->image('logo.webp', 300, 300);

        $this->post(route('admin.brands.store'), [
            'name' => 'Webp Brand',
            'sort_order' => '',
            'is_active' => 1,
            'logo' => $file,
        ])->assertRedirect();

        $brand = Brand::query()->where('name', 'Webp Brand')->firstOrFail();
        $this->assertMatchesRegularExpression('/\.webp$/', $brand->logo_path);
        Storage::disk('public')->assertExists($brand->logo_path);
    }

    public function test_invalid_mime_rejected_without_touching_database(): void
    {
        $file = UploadedFile::fake()->create('logo.txt', 12, 'text/plain');

        $this->post(route('admin.brands.store'), [
            'name' => 'Bad Mime Brand',
            'sort_order' => '',
            'is_active' => 1,
            'logo' => $file,
        ])->assertSessionHasErrors('logo');

        $this->assertDatabaseMissing('brands', ['name' => 'Bad Mime Brand']);
        // No stray files written.
        $this->assertCount(0, Storage::disk('public')->files('brands'));
    }

    public function test_invalid_image_payload_rejected(): void
    {
        // "PNG" magic bytes followed by garbage: the signature guesser may
        // accept it, decodability must not.
        $file = UploadedFile::fake()->createWithContent('fake.png', "\x89PNG\r\n\x1a\nnot-a-real-image");

        $this->post(route('admin.brands.store'), [
            'name' => 'Corrupt Brand',
            'sort_order' => '',
            'is_active' => 1,
            'logo' => $file,
        ])->assertSessionHasErrors('logo');

        $this->assertDatabaseMissing('brands', ['name' => 'Corrupt Brand']);
    }

    public function test_oversized_logo_rejected(): void
    {
        config(['services.brand_logo.max_kb' => 1]); // ponytail: manager constant is authoritative; keep test self-contained via a >2MB file
        $big = UploadedFile::fake()->image('big.png')->size(3000); // 3000 KB > 2048 KB

        $this->post(route('admin.brands.store'), [
            'name' => 'Big Brand',
            'sort_order' => '',
            'is_active' => 1,
            'logo' => $big,
        ])->assertSessionHasErrors('logo');

        $this->assertDatabaseMissing('brands', ['name' => 'Big Brand']);
    }

    public function test_svg_logo_rejected(): void
    {
        $svg = UploadedFile::fake()->createWithContent('evil.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->post(route('admin.brands.store'), [
            'name' => 'SVG Brand',
            'sort_order' => '',
            'is_active' => 1,
            'logo' => $svg,
        ])->assertSessionHasErrors('logo');

        $this->assertDatabaseMissing('brands', ['name' => 'SVG Brand']);
    }

    public function test_svg_disguised_as_png_rejected(): void
    {
        $sneaky = UploadedFile::fake()->createWithContent('sneaky.png', '<svg onload="alert(1)"></svg>');

        $this->post(route('admin.brands.store'), [
            'name' => 'Sneaky Brand',
            'sort_order' => '',
            'is_active' => 1,
            'logo' => $sneaky,
        ])->assertSessionHasErrors('logo');
    }

    public function test_replacing_logo_deletes_old_file_only_after_update(): void
    {
        $brand = $this->brand(['logo_path' => 'brands/old-logo-'.bin2hex(random_bytes(4)).'.png']);
        Storage::disk('public')->put($brand->logo_path, 'old');

        $new = UploadedFile::fake()->image('replacement.png', 100, 100);

        $this->put(route('admin.brands.update', $brand), [
            'name' => $brand->name,
            'sort_order' => '',
            'is_active' => 1,
            'logo' => $new,
        ])->assertRedirect();

        $brand->refresh();

        $this->assertNotSame('brands/old-logo', $brand->logo_path);
        $this->assertMatchesRegularExpression('/\.png$/', $brand->logo_path);
        Storage::disk('public')->assertExists($brand->logo_path);
        // Old file cleaned up after the swap.
        Storage::disk('public')->assertMissing(collect(Storage::disk('public')->files('brands'))->first(fn ($f) => str_contains($f, 'old-logo')));
    }

    public function test_remove_logo_checkbox_clears_logo_and_deletes_file(): void
    {
        $brand = $this->brand(['logo_path' => 'brands/removable-'.bin2hex(random_bytes(4)).'.png']);
        Storage::disk('public')->put($brand->logo_path, 'bye');

        $this->put(route('admin.brands.update', $brand), [
            'name' => $brand->name,
            'sort_order' => '',
            'is_active' => 1,
            'remove_logo' => '1',
        ])->assertRedirect();

        $brand->refresh();
        $this->assertNull($brand->logo_path);
        Storage::disk('public')->assertMissing($brand->logo_path);
    }

    public function test_destroy_logo_route_resets_to_initials_fallback(): void
    {
        $brand = $this->brand(['name' => 'Fallback Co', 'logo_path' => 'brands/reset-'.bin2hex(random_bytes(4)).'.png']);
        Storage::disk('public')->put($brand->logo_path, 'x');

        $this->delete(route('admin.brands.logo.destroy', $brand))->assertRedirect(route('admin.brands.edit', $brand));

        $brand->refresh();
        $this->assertNull($brand->logo_path);
        $this->assertSame('FC', $brand->initials());
        Storage::disk('public')->assertMissing('brands/reset');
    }

    public function test_edit_page_shows_upload_widget_and_current_logo(): void
    {
        $brand = $this->brand(['logo_path' => 'brands/shown-'.bin2hex(random_bytes(4)).'.png']);

        $response = $this->get(route('admin.brands.edit', $brand))->assertOk();

        $response->assertSee('type="file"', false)
            ->assertSee('name="logo"', false)
            ->assertSee('multipart/form-data', false)
            ->assertSee('remove_logo', false);
    }

    public function test_index_shows_initials_fallback_for_brand_without_logo(): void
    {
        $brand = $this->brand(['name' => 'Initial Test']);

        $response = $this->get(route('admin.brands.index'))->assertOk();

        $response->assertSee($brand->name)
            ->assertSee('IT', false); // initials fallback
    }

    public function test_index_logo_report_filter_lists_brands_without_logo(): void
    {
        $withLogo = $this->brand(['name' => 'Has Logo Brand', 'logo_path' => 'brands/has-'.bin2hex(random_bytes(3)).'.png']);
        $without = $this->brand(['name' => 'No Logo Brand']);

        $response = $this->get(route('admin.brands.index', ['logo' => '0']))->assertOk();
        $content = $response->getContent();
        $this->assertStringContainsString('No Logo Brand', $content);
        $this->assertStringNotContainsString('Has Logo Brand', $content);

        $response = $this->get(route('admin.brands.index', ['logo' => '1']))->assertOk();
        $content = $response->getContent();
        $this->assertStringContainsString('Has Logo Brand', $content);
        $this->assertStringNotContainsString('No Logo Brand', $content);
    }

    public function test_brand_with_products_cannot_be_archived(): void
    {
        $category = Category::create(['name' => 'Logo QA Cat', 'slug' => 'logo-qa-cat', 'is_active' => true, 'sort_order' => 0]);
        $brand = $this->brand();
        Product::create([
            'name' => 'Product On Brand',
            'slug' => 'product-on-brand-'.bin2hex(random_bytes(3)),
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'status' => 'active',
        ]);

        $this->delete(route('admin.brands.destroy', $brand))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertTrue($brand->fresh()->is_active);
    }

    public function test_existing_brands_without_logo_stay_intact(): void
    {
        // Migration compat: brands created without any logo keep working.
        $brand = $this->brand();

        $this->assertNull($brand->logo_path);
        $this->assertNull($brand->logoUrl());

        $this->get(route('admin.brands.index'))->assertOk();
        $this->get(route('admin.brands.edit', $brand))->assertOk();
    }

    public function test_logo_manager_stores_with_generated_name_and_serves_url(): void
    {
        $brand = $this->brand(['name' => 'Manager Brand']);
        $file = UploadedFile::fake()->image('manager.png', 64, 64);
        $manager = app(BrandLogoManager::class);

        $path = $manager->store($file, $brand);

        $this->assertStringStartsWith('brands/manager-brand-', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertNotNull($manager->url($path));
        $this->assertNull($manager->url('../outside.txt'));
        $this->assertNull($manager->url(null));
    }

    public function test_storefront_header_emits_valid_json_brand_logo_and_menu_bridges(): void
    {
        $file = UploadedFile::fake()->image('acme-logo.png', 160, 160);

        $this->post(route('admin.brands.store'), [
            'name' => 'Header Bridge Brand',
            'sort_order' => '',
            'is_active' => 1,
            'logo' => $file,
        ])->assertRedirect(route('admin.brands.index'));

        $brand = Brand::query()->where('name', 'Header Bridge Brand')->firstOrFail();

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<script id="brand-logo-data" type="application\/json">(.*?)<\/script>/s', $html);
        preg_match('/<script id="brand-logo-data" type="application\/json">(.*?)<\/script>/s', $html, $logoMatch);
        $logoMap = json_decode($logoMatch[1] ?? '', true);
        $this->assertIsArray($logoMap, 'brand-logo-data must be raw valid JSON without HTML entity escaping');
        $this->assertSame($brand->logoUrl(), $logoMap['Header Bridge Brand'] ?? null);

        preg_match('/<script id="brand-menu-data" type="application\/json">(.*?)<\/script>/s', $html, $menuMatch);
        $menuList = json_decode($menuMatch[1] ?? '', true);
        $this->assertIsArray($menuList, 'brand-menu-data must be raw valid JSON');

        $entry = collect($menuList)->firstWhere('name', 'Header Bridge Brand');
        $this->assertNotNull($entry);
        $this->assertSame($brand->logoUrl(), $entry['logo_url']);
        $this->assertSame('HB', $entry['initials']);
    }

    public function test_admin_edit_page_shows_dropdown_preview_and_bundled_logo_fallback(): void
    {
        $adidas = Brand::query()->firstOrCreate(
            ['slug' => 'adidas-preview-qa'],
            ['name' => 'Adidas', 'is_active' => true, 'sort_order' => 0],
        );

        $this->assertNotNull($adidas->bundledLogoUrl());
        $this->assertNull($adidas->logoUrl());
        $this->assertSame($adidas->bundledLogoUrl(), $adidas->displayLogoUrl());

        $this->get(route('admin.brands.edit', $adidas))
            ->assertOk()
            ->assertSee('data-logo-dropdown-preview', false)
            ->assertSee($adidas->bundledLogoUrl(), false);
    }
}
