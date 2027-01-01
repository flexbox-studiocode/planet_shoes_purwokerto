<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminSellerProductTest extends TestCase
{
    private function payload(): array
    {
        $this->actingAs(User::create(['name' => 'Seller QA', 'email' => 'seller-qa@example.test', 'password' => 'test-password', 'role' => User::ROLE_ADMIN, 'is_active' => true]));
        $category = Category::create(['name' => 'Running', 'slug' => 'running', 'is_active' => true]);

        return ['name' => 'Sepatu QA Seller', 'category_id' => $category->id, 'status' => 'draft', 'variants' => [
            ['size' => '40', 'color' => 'Hitam', 'price' => 350000, 'quantity' => 7, 'sku' => 'QA-BLK-40'],
            ['size' => '41', 'color' => 'Hitam', 'price' => 360000, 'quantity' => 3, 'sku' => ''],
        ]];
    }

    public function test_multiple_sizes_are_added_to_the_same_product_and_duplicates_roll_back(): void
    {
        $data = $this->payload();
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::firstOrFail();
        $data['name'] = 'Produk dengan kelompok warna';
        $data['variants'] = [
            ['size' => '42', 'color' => 'Hitam', 'price' => 350000, 'quantity' => 4],
            ['size' => '40', 'color' => 'Putih', 'price' => 360000, 'quantity' => 6],
            ['size' => '41', 'color' => 'Putih', 'price' => 360000, 'quantity' => 8],
        ];
        $this->putJson(route('admin.products.update', $product), $data)->assertOk();
        $this->assertDatabaseCount('products', 1);
        $this->assertSame(5, $product->variants()->count());
        $this->assertSame(6, $product->variants()->where('color', 'Putih')->where('size', '40')->firstOrFail()->inventory->quantity_on_hand);
        $this->get(route('admin.products.edit', $product))->assertOk()->assertSee('data-add-to-color="Putih"', false);
        $data['name'] = 'Do not save duplicate';
        $data['variants'] = [
            ['size' => '43', 'color' => 'Hitam', 'price' => 350000, 'quantity' => 4],
            ['size' => ' 40 ', 'color' => ' putih ', 'price' => 360000, 'quantity' => 8],
        ];
        $this->putJson(route('admin.products.update', $product), $data)->assertUnprocessable()->assertJsonValidationErrors('variants.1.size');
        $this->assertSame(5, $product->variants()->count());
        $this->assertSame('Produk dengan kelompok warna', $product->fresh()->name);
    }

    public function test_product_detail_groups_sizes_and_excludes_reserved_and_inactive_stock(): void
    {
        $data = $this->payload();
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::firstOrFail();
        $variant = $product->variants()->firstOrFail();
        $variant->inventory()->update(['quantity_reserved' => 2]);
        $variant->update(['compare_at_price' => 400000]);
        $product->variants()->create(['sku' => 'QA-BLUE-42', 'size' => '42', 'color' => 'Biru', 'price' => 350000, 'is_active' => true]);
        $inactive = $product->variants()->create(['sku' => 'QA-OFF-43', 'size' => '43', 'color' => 'Hitam', 'price' => 1000, 'is_active' => false]);
        $inactive->inventory()->create(['quantity_on_hand' => 99, 'quantity_reserved' => 0]);

        $this->get(route('admin.products.show', $product))->assertOk()->assertViewIs('admin.products.detail')
            ->assertSee('Warna Hitam')->assertSee('Warna Biru')->assertSee('QA-BLK-40')->assertSee('QA-BLUE-42')
            ->assertSee('<dd>8 <small>pcs</small></dd>', false)->assertSee('2 pcs sedang dipesan')
            ->assertSee('Stok habis')->assertSee('Nonaktif')->assertSee('Rp400.000')->assertSee('−12%')
            ->assertSee('Ubah produk')->assertDontSee('id="product-form"', false);
        foreach (['grid', 'table'] as $view) {
            $this->get(route('admin.products.index', ['view' => $view]))->assertOk()
                ->assertSee('href="'.route('admin.products.show', $product).'"', false);
        }
    }

    public function test_product_detail_handles_empty_sizes_and_catalog_viewers_cannot_edit(): void
    {
        $data = $this->payload();
        $product = Product::create(['name' => 'Tanpa ukuran', 'slug' => 'tanpa-ukuran', 'category_id' => $data['category_id'], 'status' => 'draft']);
        $this->get(route('admin.products.show', $product))->assertOk()->assertSee('Belum ada ukuran')->assertSee('Tambah ukuran');
        $viewer = User::create(['name' => 'Order Viewer', 'email' => 'order-viewer@example.test', 'password' => 'test-password', 'role' => User::ROLE_ORDER, 'is_active' => true]);
        $this->actingAs($viewer)->get(route('admin.products.show', $product))->assertOk()->assertViewIs('admin.products.detail')
            ->assertSee('Belum ada ukuran')->assertDontSee('Ubah produk')->assertDontSee('Tambah ukuran');
        $this->get(route('admin.products.edit', $product))->assertForbidden();
    }

    public function test_draft_sync_keeps_photos_private_and_prevents_stale_writes(): void
    {
        $data = $this->payload();
        $admin = auth()->user();
        $key = $admin->id.':all:new';
        $fileKey = str_repeat('a', 32);
        $photo = UploadedFile::fake()->image('crop.jpg', 240, 240);
        $bytes = $photo->get();
        $draft = [
            'initial' => '{}',
            'fields' => ['name' => 'Sepatu baru', 'status' => 'active'],
            'gallery' => ['main' => 0, 'photos' => [['file' => $fileKey, 'color' => 'Biru']]],
        ];
        $request = ['key' => $key, 'payload' => json_encode($draft)];
        $headers = ['Accept' => 'application/json'];
        $version = $this->post(route('admin.products.draft.store'), $request + ['files' => [$fileKey => $photo]], $headers)
            ->assertOk()->json('version');
        $this->assertDatabaseCount('products', 0);
        $this->get(route('admin.products.index'))->assertSee('Lanjutkan draf');
        $this->getJson(route('admin.products.draft'))->assertJsonPath('draft.fields.name', 'Sepatu baru');
        $url = route('admin.products.draft.file', ['key' => $fileKey]);
        $this->assertSame($bytes, $this->get($url)->assertOk()->getContent());
        $draft['fields']['name'] = 'Sepatu baru 2';
        $request['payload'] = json_encode($draft);
        $updated = $this->post(route('admin.products.draft.store'), $request + ['version' => $version], $headers)
            ->assertOk()->json('version');
        $this->post(route('admin.products.draft.store'), $request + ['version' => $version], $headers)->assertConflict();
        $this->deleteJson(route('admin.products.draft.destroy'), ['key' => $key, 'version' => $version])->assertConflict();

        $other = User::create(['name' => 'QA 2', 'email' => 'qa-2@example.test', 'password' => 'test-password', 'role' => User::ROLE_ADMIN, 'is_active' => true]);
        $this->actingAs($other)->getJson(route('admin.products.draft'))->assertJsonPath('draft', null);
        $this->get($url)->assertNotFound();
        $this->actingAs($admin)->post(route('admin.products.store'), $data + ['draft_version' => $version], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('draft_version');
        $this->assertDatabaseCount('products', 0);
        $this->post(route('admin.products.store'), $data + ['draft_version' => $updated], $headers)->assertOk();
        $this->assertDatabaseCount('product_editor_drafts', 0);
        $this->assertDatabaseCount('product_editor_draft_files', 0);
    }

    public function test_product_editor_can_retry_a_failed_photo_submission_without_redirecting(): void
    {
        Storage::fake('public');
        $data = $this->payload();
        $data['images'] = [UploadedFile::fake()->image('crop.jpg', 200, 250)];
        $data['primary_photo'] = 'new:0';
        $data['photo_colors'] = ['new:0' => 'Hitam'];
        $data['name'] = '';
        $headers = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
        $this->post(route('admin.products.store'), $data, $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertDatabaseCount('products', 0);
        $data['name'] = 'Sepatu baru';
        $response = $this->post(route('admin.products.store'), $data, $headers);
        $product = Product::firstOrFail();
        $response->assertOk()->assertJsonPath('redirect', route('admin.products.edit', $product, false));
        $this->assertSame('Hitam', $product->images->first()->color);
        $this->assertTrue($product->images->first()->is_primary);
        unset($data['images'], $data['primary_photo'], $data['photo_colors'], $data['variants']);
        $this->put(route('admin.products.update', $product), $data, $headers)
            ->assertOk()->assertJsonPath('redirect', route('admin.products.edit', $product, false));
    }

    public function test_product_validation_returns_to_editor_even_after_notification_polling(): void
    {
        $data = $this->payload();
        $data['status'] = 'active';
        $data['sort_order'] = 0;
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::firstOrFail();
        $this->get(route('admin.products.create'))->assertSee('value="" step="1" placeholder="Otomatis"', false);
        $this->getJson(route('admin.notifications'))->assertOk();
        $this->post(route('admin.products.store'), $data)
            ->assertRedirect(route('admin.products.create'))
            ->assertSessionHasErrors(['slug' => 'Alamat produk sudah dipakai. Ubah alamat di Pengaturan tambahan.']);
        $data['name'] = 'Sepatu baru';
        $data['variants'] = [];
        $this->post(route('admin.products.store'), $data)
            ->assertRedirect(route('admin.products.create'))->assertSessionHasErrors('sort_order')
            ->assertSessionHasInput('name', 'Sepatu baru');
        $data['sort_order'] = null;
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $this->assertNotSame($product->sort_order, Product::where('name', $data['name'])->firstOrFail()->sort_order);

        $this->getJson(route('admin.notifications'))->assertOk();
        $this->put(route('admin.products.update', $product), ['name' => ''])
            ->assertRedirect(route('admin.products.edit', $product))->assertSessionHasErrors('name');
    }

    public function test_admin_product_lifecycle_updates_public_seo(): void
    {
        config(['app.env' => 'production', 'seo.canonical_url' => 'https://planetshoes.id', 'seo.indexable' => true]);
        $data = $this->payload();
        $data['status'] = 'active';
        $data['description'] = 'Sepatu lari untuk fixture pengujian.';
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors()->assertRedirect();

        $origin = 'https://planetshoes.id';
        $product = Product::where('name', $data['name'])->firstOrFail();
        $originalUrl = $origin.'/produk/'.$product->slug;
        $this->get($origin.'/sitemap.xml')->assertOk()->assertSee($originalUrl, false);
        $this->get($originalUrl)->assertOk()
            ->assertSee('<link rel="canonical" href="'.$originalUrl.'">', false)
            ->assertSee('<title>Sepatu QA Seller', false)
            ->assertSee('https://schema.org/InStock', false);

        $updates = $product->variants->mapWithKeys(fn ($variant) => [
            $variant->id => ['quantity' => 0, 'original_quantity' => $variant->inventory->quantity_on_hand, 'price' => 400000],
        ])->all();
        $this->put(route('admin.products.update', $product), [
            'name' => 'Sepatu QA Seller Baru',
            'category_id' => $product->category_id,
            'status' => 'active',
            'variant_updates' => $updates,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $updatedUrl = $origin.'/produk/sepatu-qa-seller-baru';
        $this->get($originalUrl)->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get($updatedUrl)->assertOk()
            ->assertSee('<link rel="canonical" href="'.$updatedUrl.'">', false)
            ->assertSee('https://schema.org/OutOfStock', false);
        $this->get($origin.'/sitemap.xml')->assertOk()
            ->assertSee('<loc>'.$updatedUrl.'</loc>', false)
            ->assertDontSee('<loc>'.$originalUrl.'</loc>', false);

        $this->delete(route('admin.products.destroy', $product))->assertRedirect();
        $this->get($updatedUrl)->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get($origin.'/sitemap.xml')->assertOk()->assertDontSee($updatedUrl, false);
    }

    public function test_product_photos_variants_and_audited_stock_are_created_in_one_save(): void
    {
        Storage::fake('public');
        $data = $this->payload();
        $data['images'] = [UploadedFile::fake()->image('shoe.jpg'), UploadedFile::fake()->image('side.png')];
        $data['photo_colors'] = ['new:0' => 'Hitam'];
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
        $product = Product::where('name', $data['name'])->firstOrFail();
        $this->assertCount(2, $product->variants);
        $this->assertCount(2, $product->images);
        $this->assertEquals(10, $product->total_stock);
        $this->assertTrue($product->images->first()->is_primary);
        $this->assertSame('Hitam', $product->storefront_images[0]['color']);
        $this->assertNotEmpty($product->variants->last()->sku);
        $this->assertDatabaseCount('inventory_movements', 2);
        Storage::disk('public')->assertExists($product->images->pluck('path')->all());
        $this->getJson(route('admin.notifications'))->assertOk()->assertExactJson([]);
        InventoryMovement::create([
            'product_variant_id' => $product->variants->first()->id,
            'movement_type' => 'stock_adjustment', 'quantity_delta' => -4,
            'quantity_before' => 7, 'quantity_after' => 3,
        ]);
        $this->getJson(route('admin.notifications'))->assertOk()->assertJsonCount(1)
            ->assertJsonFragment(['title' => 'Stok menipis', 'detail' => 'QA-BLK-40 · Sisa 3']);
    }

    public function test_product_delete_is_available_in_both_views_and_preserves_shared_photos(): void
    {
        Storage::fake('public');
        $data = $this->payload();
        $data['images'] = [UploadedFile::fake()->image('shoe.jpg'), UploadedFile::fake()->image('side.png')];
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::firstOrFail();
        [$shared, $unused] = $product->images->pluck('path')->all();
        $other = Product::create(['name' => 'Other', 'slug' => 'other', 'category_id' => $data['category_id'], 'status' => 'draft']);
        $other->images()->create(['path' => $shared]);
        $delete = route('admin.products.trash', $product);
        foreach (['grid', 'table'] as $view) {
            $this->get(route('admin.products.index', ['view' => $view]))->assertOk()
                ->assertSee('action="'.$delete.'"', false)
                ->assertSee('Hapus produk '.$product->name)
                ->assertSee('Ya, hapus');
        }
        $this->post($delete)->assertRedirect(route('admin.products.index'))->assertSessionHas('success');
        $this->assertSoftDeleted('products', ['id' => $product->id]);
        $this->assertNull(Product::find($product->id));
        $this->get(route('admin.products.index', ['status' => 'trash', 'view' => 'table']))
            ->assertOk()->assertSee('Pulihkan produk '.$product->name);
        $this->post(route('admin.products.recover', $product))->assertSessionHas('success');
        $restored = Product::findOrFail($product->id);
        $this->assertSame('draft', $restored->status->value);
        $this->assertEquals(10, $restored->total_stock);
        $this->assertCount(2, $restored->images);
        Storage::disk('public')->assertExists($unused);

        $this->post(route('admin.products.force-destroy', $product))->assertSessionHas('success');
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('product_variants', ['product_id' => $product->id]);
        Storage::disk('public')->assertMissing($unused);
        Storage::disk('public')->assertExists($shared);
    }

    public function test_order_history_blocks_deletion_even_for_an_inactive_variant(): void
    {
        $this->post(route('admin.products.store'), $this->payload())->assertSessionHasNoErrors();
        $product = Product::firstOrFail();
        $variant = $product->variants->first();
        $variant->update(['is_active' => false]);
        $order = Order::create([
            'order_number' => 'QA-DELETE', 'access_token' => str_repeat('b', 64),
            'recipient_name' => 'QA', 'recipient_phone' => '0800000000',
            'address' => 'QA', 'province' => 'QA', 'city' => 'QA', 'district' => 'QA',
            'subtotal' => 350000, 'grand_total' => 350000, 'order_status' => 'completed',
            'payment_status' => 'paid', 'placed_at' => now(),
        ]);
        $order->items()->create([
            'product_variant_id' => $variant->id, 'product_name' => $product->name,
            'sku' => $variant->sku, 'variant_size' => '40', 'quantity' => 1,
            'unit_price' => 350000, 'line_total' => 350000,
        ]);
        $this->get(route('admin.products.index'))->assertOk()->assertSee('Produk pernah dipesan. Gunakan Arsipkan.');
        $this->post(route('admin.products.force-destroy', $product))->assertSessionHas('error');
        $this->post(route('admin.products.trash', $product))->assertSessionHas('error');
        $this->assertNotNull(Product::find($product->id));
        $this->assertDatabaseHas('order_items', ['product_variant_id' => $variant->id]);
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_nine_photos_and_discount_survive_edit_and_duplicate_rejections(): void
    {
        Storage::fake('public');
        $data = $this->payload();
        $data['images'] = array_map(fn ($i) => UploadedFile::fake()->image("photo-$i.jpg", 100 + $i, 120), range(1, 9));
        $data['primary_photo'] = 'new:3';
        $data['variants'][0]['compare_at_price'] = 500000;
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::firstOrFail();
        $photos = $product->activeImages()->get();
        $this->assertCount(9, $photos);
        $this->assertTrue($photos[3]->is_primary);
        $this->get(route('admin.products.edit', $product))->assertOk()->assertSee('9 / 9');
        $this->get(route('admin.products.index'))->assertSee('−30%')->assertSee('Rp500.000');
        $variant = $product->variants()->firstOrFail();
        $this->put(route('admin.products.variants.update', [$product, $variant]), [
            'sku' => $variant->sku, 'size' => '42', 'color' => 'Hitam', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('350000.00', $variant->fresh()->price);
        $this->assertSame('500000.00', $variant->fresh()->compare_at_price);
        unset($data['variants'], $data['images'], $data['primary_photo']);
        $edit = route('admin.products.update', $product);
        $this->put($edit, $data + ['images' => [UploadedFile::fake()->image('extra.jpg')]])->assertSessionHasErrors('images');
        $this->put($edit, $data + [
            'remove_images' => [$photos[3]->id],
            'images' => [UploadedFile::fake()->image('duplicate.jpg', 101, 120)],
        ])->assertSessionHasErrors('images');
        $this->assertTrue($photos[3]->fresh()->is_primary);
        $this->put($edit, $data + [
            'remove_images' => [$photos[3]->id],
            'images' => [UploadedFile::fake()->image('replacement.jpg', 225, 120)],
            'primary_photo' => 'saved:'.$photos[1]->id,
            'variant_updates' => [$product->variants()->first()->id => ['compare_at_price' => null]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(9, $product->activeImages()->count());
        $this->assertSame(1, $product->activeImages()->where('is_primary', true)->count());
        $this->assertSame($photos[1]->id, $product->activeImages()->where('is_primary', true)->firstOrFail()->id);
        $this->assertFalse($photos[3]->fresh()->is_active);
        $this->assertNull($product->variants()->first()->compare_at_price);
        $this->get(route('admin.products.index'))->assertDontSee('−30%');
    }

    public function test_duplicate_size_color_and_invalid_stock_do_not_create_partial_products(): void
    {
        $data = $this->payload();
        $data['variants'][1]['size'] = '40';
        $this->post(route('admin.products.store'), $data)->assertSessionHasErrors('variants.1.size');
        $this->assertDatabaseCount('products', 0);
        $data['variants'][1]['size'] = '41';
        $data['variants'][1]['quantity'] = -1;
        $this->post(route('admin.products.store'), $data)->assertSessionHasErrors('variants.1.quantity');
        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_filters_return_the_matching_stock_and_category(): void
    {
        $data = $this->payload();
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $this->get(route('admin.products.index', ['stock' => 'available', 'category_id' => $data['category_id']]))->assertOk()->assertSee('Sepatu QA Seller')->assertSee('seller-product-grid', false)->assertSee('data-bulk-label="Arsipkan item terpilih"', false);
        $this->get(route('admin.products.index', ['stock' => 'sold_out']))->assertOk()->assertDontSee('Sepatu QA Seller');
        $this->get(route('admin.products.index', ['view' => 'table']))->assertOk()->assertSee('seller-products-table', false)->assertSee('QA-BLK-40');
        $this->get(route('admin.products.create'))->assertOk()
            ->assertSee('Tambah warna &amp; ukuran', false)->assertSee('Terapkan ke semua')
            ->assertDontSee('Buat daftar variasi');
        $this->get(route('admin.products.edit', Product::first()))->assertOk()->assertSee('QA-BLK-40');
    }

    public function test_catalog_counts_and_prices_respect_filters_and_inactive_variants(): void
    {
        $data = $this->payload();
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::firstOrFail();
        $product->variants()->where('size', '40')->update(['is_active' => false]);
        Product::create(['name' => 'Produk lain', 'slug' => 'produk-lain', 'category_id' => $data['category_id'], 'status' => 'active']);

        $filters = ['status' => 'draft', 'q' => 'Sepatu QA', 'category_id' => $data['category_id']];
        foreach (['grid', 'table'] as $view) {
            $this->get(route('admin.products.index', $filters + ['view' => $view]))
                ->assertOk()->assertSee('Rp360.000')->assertDontSee('Rp350.000')
                ->assertViewHas('soldOutCount', 0)
                ->assertViewHas('counts', fn ($counts) => $counts->sum() === 1);
        }
        $product->variants()->update(['is_active' => false]);
        $this->get(route('admin.products.index', $filters))->assertOk()->assertViewHas('soldOutCount', 1)
            ->assertSee('Semua variasi nonaktif')
            ->assertSee(route('admin.products.index', $filters + ['stock' => 'sold_out']));
    }

    public function test_inventory_failure_rolls_back_product_and_variants(): void
    {
        $data = $this->payload();
        $service = $this->createMock(InventoryService::class);
        $service->expects($this->once())->method('adjust')->willThrowException(new \RuntimeException('Simulated inventory failure'));
        $this->app->instance(InventoryService::class, $service);
        $this->post(route('admin.products.store'), $data)->assertStatus(500);
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_variants', 0);
        $this->assertDatabaseCount('inventories', 0);
    }

    public function test_malformed_variants_are_rejected_and_create_form_can_render_old_input(): void
    {
        $data = $this->payload();
        $data['variants'] = 'not-an-array';
        $this->from(route('admin.products.create'))->post(route('admin.products.store'), $data)->assertSessionHasErrors('variants');
        $this->get(route('admin.products.create'))->assertOk();
        $this->assertDatabaseCount('products', 0);
        $data['variants'] = [['size' => '40', 'color' => [], 'price' => 350000, 'quantity' => 1]];
        $this->post(route('admin.products.store'), $data)->assertSessionHasErrors('variants.0.color');
        $this->assertDatabaseCount('products', 0);
    }

    public function test_draft_can_be_saved_before_variants_are_filled(): void
    {
        $data = $this->payload();
        $data['variants'] = [['color' => '', 'size' => '', 'price' => '', 'quantity' => 0, 'sku' => '']];
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('product_variants', 0);
    }

    public function test_inline_price_stock_updates_are_audited_and_reject_stale_inventory(): void
    {
        $data = $this->payload();
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::firstOrFail();
        $variant = $product->variants()->firstOrFail();
        unset($data['variants']);
        $data['variant_updates'] = [$variant->id => ['price' => 375000, 'quantity' => 12, 'original_quantity' => 7]];
        $this->put(route('admin.products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertEquals('375000.00', $variant->fresh()->price);
        $this->assertEquals(12, $variant->inventory()->first()->quantity_on_hand);
        $this->assertDatabaseHas('inventory_movements', ['product_variant_id' => $variant->id, 'quantity_delta' => 5, 'movement_type' => 'stock_adjustment']);
        $data['name'] = 'Must roll back';
        $data['variant_updates'][$variant->id]['quantity'] = 15;
        $edit = route('admin.products.edit', $product);
        $this->from($edit)->put(route('admin.products.update', $product), $data)->assertSessionHasErrors('variant_updates');
        $this->get($edit)->assertOk()->assertSee('Stok terbaru 12')
            ->assertSee('data-original-stock value="7"', false);
        $this->assertSame('Sepatu QA Seller', $product->fresh()->name);
        $this->assertEquals(12, $variant->inventory()->first()->quantity_on_hand);
    }

    public function test_a_variant_from_another_product_cannot_be_changed(): void
    {
        $data = $this->payload();
        $this->post(route('admin.products.store'), $data)->assertSessionHasNoErrors();
        $product = Product::firstOrFail();
        $other = Product::create(['name' => 'Other product', 'slug' => 'other-product', 'category_id' => $data['category_id'], 'status' => 'draft']);
        $foreign = $other->variants()->create(['sku' => 'FOREIGN-40', 'size' => '40', 'price' => 450000, 'is_active' => true]);
        unset($data['variants']);
        $data['variant_updates'] = [$foreign->id => ['price' => 1]];
        $this->put(route('admin.products.update', $product), $data)->assertSessionHasErrors('variant_updates');
        $this->assertEquals('350000.00', $product->variants()->first()->price);
        $this->assertEquals('450000.00', $foreign->fresh()->price);
    }
}
