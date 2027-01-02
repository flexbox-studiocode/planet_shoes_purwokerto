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

    public function test_navigation_marks_only_one_matching_section_for_related_routes(): void
    {
        $this->actingAs($this->admin());
        foreach ([
            'admin.settings.integrations' => 'admin.settings.index',
            'admin.settings.roles' => 'admin.settings.index',
            'admin.settings.activity' => 'admin.settings.index',
            'admin.inventory.movements' => 'admin.inventory.index',
            'admin.reviews.index' => 'admin.complaints.index',
            'admin.banners.index' => 'admin.content.index',
            'admin.branches.index' => 'admin.content.index',
            'admin.members.discount' => 'admin.members.index',
        ] as $route => $parent) {
            $response = $this->get(route($route))->assertOk();
            $xpath = $this->sidebarXPath($response->getContent());
            $active = $xpath->query('//aside//a[@aria-current]');
            $this->assertSame(1, $active->length);
            $this->assertSame(route($parent), $active->item(0)->getAttribute('href'));
            $this->assertSame('location', $active->item(0)->getAttribute('aria-current'));
        }
    }

    public function test_figma_sidebar_order_badges_and_permissions(): void
    {
        foreach (['pending_payment', 'processing', 'ready_to_ship', 'shipped', 'completed', 'cancelled'] as $index => $status) {
            Order::create([
                'order_number' => 'QA-NAV-'.$index, 'access_token' => str_repeat((string) $index, 64),
                'recipient_name' => 'QA recipient', 'recipient_phone' => '0800000000',
                'address' => 'QA', 'province' => 'QA', 'city' => 'QA', 'district' => 'QA',
                'subtotal' => 100000, 'grand_total' => 100000, 'order_status' => $status,
                'payment_status' => $status === 'pending_payment' ? 'pending' : 'paid', 'placed_at' => now(),
            ]);
        }

        $this->actingAs($this->admin());
        $response = $this->get(route('admin.products.index'))->assertOk();
        $sidebar = $this->sidebarXPath($response->getContent());
        $labels = $sidebar->query('//aside//p[@class="admin-nav-label"]');
        $this->assertSame(['Operasional Toko', 'Pengiriman', 'Layanan & Konten', 'Menu AI', 'Pengelolaan'], array_map(fn ($node) => $node->textContent, iterator_to_array($labels, false)));
        // Menu AI hanya memuat "Pengaturan AI"; knowledge & conversations tidak tampil di sidebar.
        $this->assertSame(1, $sidebar->query('//aside//a[@data-admin-nav-route="admin.ai.settings.index"]')->length);
        $this->assertSame(0, $sidebar->query('//aside//a[@data-admin-nav-route="admin.ai.knowledge.index"]')->length);
        $this->assertSame(0, $sidebar->query('//aside//a[@data-admin-nav-route="admin.ai.conversations.index"]')->length);
        $this->assertSame(22, $sidebar->query('//aside//a[@data-admin-nav-route]')->length);
        // Super Admin Control Center tetap dapat diakses lewat URL langsung, tetapi tidak tampil di sidebar.
        $this->assertSame(0, $sidebar->query('//aside//a[@data-admin-nav-route="admin.control-center"]')->length);
        $this->assertSame('3', trim($sidebar->query('//aside//a[@data-admin-nav-route="admin.orders.index"]//span[@class="admin-nav-badge"]')->item(0)->textContent));
        $this->assertSame('—', trim($sidebar->query('//aside//a[@data-admin-nav-route="admin.complaints.index"]//span[@class="admin-nav-badge"]')->item(0)->textContent));
        $this->get(route('admin.customers.index'))->assertOk()->assertSee(route('admin.members.index'), false);
        $this->get(route('admin.settings.index'))->assertOk()->assertSee(route('admin.branches.index'), false);
        $this->get(route('admin.content.index'))->assertOk()->assertSee(route('admin.branches.index'), false);
        $member = $this->sidebarXPath($this->get(route('admin.members.index'))->assertOk()->getContent());
        $this->assertSame(22, $member->query('//aside//a[@data-admin-nav-route]')->length);

        foreach ([
            User::ROLE_PRODUCT => ['admin.dashboard', 'admin.products.index', 'admin.categories.index', 'admin.brands.index', 'admin.inventory.index'],
            User::ROLE_ORDER => ['admin.dashboard', 'admin.products.index', 'admin.categories.index', 'admin.brands.index', 'admin.inventory.index', 'admin.orders.index', 'admin.payments.index', 'admin.customers.index', 'admin.shipments.index', 'admin.shipments.history', 'admin.reports.index', 'admin.settings.activity'],
            User::ROLE_SERVICE => ['admin.dashboard', 'admin.complaints.index', 'admin.returns.index'],
        ] as $role => $expected) {
            $account = User::create(['name' => 'QA '.$role, 'email' => $role.'@sidebar.test', 'password' => 'password', 'role' => $role, 'is_active' => true]);
            $this->actingAs($account);
            $firstPage = $this->get(route('admin.dashboard'))->assertOk();
            $xpath = $this->sidebarXPath($firstPage->getContent());
            $links = $xpath->query('//aside//a[@data-admin-nav-route]');
            $actual = [];
            foreach ($links as $link) {
                $actual[] = $link->getAttribute('data-admin-nav-route');
            }
            $this->assertSame($expected, $actual);
            if ($role !== User::ROLE_ORDER) {
                $this->assertSame(0, $xpath->query('//aside//a[@data-admin-nav-route="admin.orders.index"]')->length);
            }
        }
    }

    private function sidebarXPath(string $html): \DOMXPath
    {
        $document = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return new \DOMXPath($document);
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
        $customer = Customer::create(['name' => 'QA customer', 'email' => 'customer-guard@qa.test', 'password' => 'password', 'is_active' => true, 'email_verified_at' => now()]);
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
