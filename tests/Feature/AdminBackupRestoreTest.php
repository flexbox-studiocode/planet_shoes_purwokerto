<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\BackupImportStaging;
use App\Models\Banner;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use App\Models\ComplaintMessage;
use App\Models\Customer;
use App\Models\District;
use App\Models\Event;
use App\Models\EventImage;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\MembershipApplication;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentProof;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\Province;
use App\Models\Regency;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Models\Shipment;
use App\Models\ShipmentTrackingHistory;
use App\Models\StoreSetting;
use App\Models\User;
use App\Models\Village;
use App\Services\Backup\BackupArchiveValidator;
use App\Services\Backup\BackupExportService;
use App\Services\Backup\BackupImportService;
use App\Services\Inventory\InventoryService;
use App\Services\Shipping\InstantDeliveryProvider;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;
use ZipArchive;

class AdminBackupRestoreTest extends TestCase
{
    private Branch $purwokerto;

    private Branch $purbalingga;

    private User $superAdmin;

    private User $purAdmin;

    private User $pbgAdmin;

    private User $productAdmin;

    private User $orderAdmin;

    private User $serviceAdmin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $this->purwokerto = Branch::create([
            'code' => 'PUR',
            'slug' => 'purwokerto',
            'name' => 'Planet Shoes Purwokerto',
            'address' => 'Purwokerto',
            'instant_delivery_enabled' => true,
            'instant_delivery_radius_km' => 15,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->purbalingga = Branch::create([
            'code' => 'PBG',
            'slug' => 'purbalingga',
            'name' => 'Planet Shoes Purbalingga',
            'address' => 'Purbalingga',
            'instant_delivery_enabled' => false,
            'instant_delivery_radius_km' => 15,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $this->superAdmin = $this->makeUser('super@bkp.test', User::ROLE_ADMIN, null);
        $this->purAdmin = $this->makeUser('pur@bkp.test', User::ROLE_ADMIN, $this->purwokerto->id);
        $this->pbgAdmin = $this->makeUser('pbg@bkp.test', User::ROLE_ADMIN, $this->purbalingga->id);
        $this->productAdmin = $this->makeUser('produk@bkp.test', User::ROLE_PRODUCT, $this->purwokerto->id);
        $this->orderAdmin = $this->makeUser('order@bkp.test', User::ROLE_ORDER, $this->purwokerto->id);
        $this->serviceAdmin = $this->makeUser('service@bkp.test', User::ROLE_SERVICE, $this->purwokerto->id);
        $this->staff = $this->makeUser('staff@bkp.test', User::ROLE_STAFF, $this->purwokerto->id);
    }

    private function makeUser(string $email, string $role, ?int $branchId): User
    {
        return User::create([
            'name' => strtoupper(explode('@', $email)[0]),
            'email' => $email,
            'password' => 'password123',
            'role' => $role,
            'branch_id' => $branchId,
            'is_active' => true,
        ]);
    }

    private function seedPng(string $disk, string $path): string
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        Storage::disk($disk)->put($path, $png);

        return $png;
    }

    /** @return array<string, mixed> */
    private function seedFullDataset(): array
    {
        $catImg = 'categories/running.png';
        $brandImg = 'brands/nike-logo.png';
        $prodImg = 'products/pegasus-1.png';
        $bannerImg = 'banners/promo-hero.png';
        $eventImg = 'events/fun-run.png';
        $payProofPath = 'payment-proofs/ord-1-proof.png';
        $compAttPath = 'complaints/ticket-1-att.png';
        $memProofPath = 'membership-proofs/app-1-proof.png';
        $instantProofPath = 'instant-proofs/handover-1.png';

        $this->seedPng('public', $catImg);
        $this->seedPng('public', $brandImg);
        $this->seedPng('public', $prodImg);
        $this->seedPng('public', $bannerImg);
        $this->seedPng('public', $eventImg);
        $this->seedPng('local', $payProofPath);
        $this->seedPng('local', $compAttPath);
        $this->seedPng('local', $memProofPath);
        $this->seedPng('local', $instantProofPath);

        $category = Category::create([
            'name' => 'Lari',
            'slug' => 'lari',
            'image_path' => $catImg,
            'is_active' => true,
        ]);
        $brand = Brand::create([
            'name' => 'Nike',
            'slug' => 'nike',
            'logo_path' => $brandImg,
            'is_active' => true,
        ]);

        $purProduct = Product::create([
            'branch_id' => $this->purwokerto->id,
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => 'Air Pegasus PUR',
            'slug' => 'air-pegasus-pur',
            'status' => ProductStatus::Active,
            'is_featured' => true,
        ]);
        $purVariant = ProductVariant::create([
            'branch_id' => $this->purwokerto->id,
            'product_id' => $purProduct->id,
            'sku' => 'PUR-PEG-42',
            'size' => '42',
            'color' => 'Hitam',
            'weight_grams' => 600,
            'price' => 1500000,
            'is_active' => true,
        ]);
        ProductImage::create([
            'product_id' => $purProduct->id,
            'path' => $prodImg,
            'alt' => 'Pegasus PUR',
            'is_primary' => true,
            'is_active' => true,
            'sort_order' => 0,
        ]);
        app(InventoryService::class)->adjust($purVariant, 12, InventoryMovementType::InitialStock);

        $pbgProduct = Product::create([
            'branch_id' => $this->purbalingga->id,
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => 'Air Pegasus PBG',
            'slug' => 'air-pegasus-pbg',
            'status' => ProductStatus::Active,
            'is_featured' => false,
        ]);
        $pbgVariant = ProductVariant::create([
            'branch_id' => $this->purbalingga->id,
            'product_id' => $pbgProduct->id,
            'sku' => 'PBG-PEG-43',
            'size' => '43',
            'color' => 'Putih',
            'weight_grams' => 620,
            'price' => 1550000,
            'is_active' => true,
        ]);
        app(InventoryService::class)->adjust($pbgVariant, 8, InventoryMovementType::InitialStock);

        $province = Province::create(['code' => '33', 'name' => 'Jawa Tengah']);
        $regency = Regency::create(['province_id' => $province->id, 'code' => '3302', 'name' => 'Kab. Banyumas']);
        $district = District::create(['regency_id' => $regency->id, 'code' => '330226', 'name' => 'Purwokerto Timur']);
        $village = Village::create(['district_id' => $district->id, 'code' => '3302261001', 'name' => 'Glempang', 'postal_code' => '53114']);

        $customer = Customer::create([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.test',
            'phone' => '081234567890',
            'password' => 'SuperSecretPassword!@#',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $customer->addresses()->create([
            'label' => 'Rumah',
            'recipient_name' => 'Budi Santoso',
            'recipient_phone' => '081234567890',
            'province_id' => $province->id,
            'regency_id' => $regency->id,
            'district_id' => $district->id,
            'village_id' => $village->id,
            'postal_code' => '53114',
            'address' => 'Jl. Jenderal Sudirman No. 10, Purwokerto',
            'is_primary' => true,
        ]);

        $promo = Promotion::create([
            'branch_id' => $this->purwokerto->id,
            'code' => 'HEMAT10',
            'name' => 'Diskon Hemat 10%',
            'type' => 'percent',
            'value' => 10,
            'minimum_purchase' => 100000,
            'is_active' => true,
        ]);

        $order = Order::create([
            'customer_id' => $customer->id,
            'branch_id' => $this->purwokerto->id,
            'order_number' => 'PS-PUR-20270102-TEST01',
            'branch_code' => 'PUR',
            'access_token' => bin2hex(random_bytes(24)),
            'recipient_name' => 'Budi Santoso',
            'recipient_phone' => '081234567890',
            'address' => 'Jl. Jenderal Sudirman No. 10',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Purwokerto Timur',
            'subtotal' => 1500000,
            'discount_total' => 150000,
            'shipping_cost' => 15000,
            'grand_total' => 1365000,
            'order_status' => OrderStatus::Shipped,
            'payment_status' => PaymentStatus::Paid,
            'promotion_id' => $promo->id,
            'promotion_code' => $promo->code,
            'placed_at' => now(),
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_variant_id' => $purVariant->id,
            'product_name' => $purProduct->name,
            'sku' => $purVariant->sku,
            'variant_size' => '42',
            'variant_color' => 'Hitam',
            'unit_price' => 1500000,
            'quantity' => 1,
            'line_total' => 1500000,
        ]);
        OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => 'pending_payment',
            'to_status' => 'shipped',
            'note' => 'Pesanan dikirim',
            'changed_by' => $this->superAdmin->id,
        ]);

        $pm = PaymentMethod::create([
            'code' => 'manual_qris',
            'type' => 'qris',
            'name' => 'QRIS Resmi',
            'merchant_name' => 'PLANET SHOES',
            'is_active' => true,
            'requires_proof' => true,
            'sort_order' => 1,
        ]);
        $payment = Payment::create([
            'branch_id' => $this->purwokerto->id,
            'order_id' => $order->id,
            'payment_method_id' => $pm->id,
            'provider' => 'manual',
            'method' => 'manual_qris',
            'provider_reference' => 'PAY-PUR-TEST01',
            'amount' => 1365000,
            'currency' => 'IDR',
            'status' => PaymentStatus::Paid,
            'proof_path' => $payProofPath,
            'paid_at' => now(),
            'approved_by' => $this->superAdmin->id,
            'approved_at' => now(),
        ]);
        PaymentProof::create([
            'payment_id' => $payment->id,
            'order_id' => $order->id,
            'branch_id' => $this->purwokerto->id,
            'uploaded_by_type' => 'customer',
            'storage_disk' => 'local',
            'storage_path' => $payProofPath,
            'original_filename' => 'bukti-tf.png',
            'mime_type' => 'image/png',
            'size' => 68,
            'status' => PaymentProof::STATUS_APPROVED,
            'payer_whatsapp' => '081234567890',
        ]);

        $shipment = Shipment::create([
            'order_id' => $order->id,
            'branch_id' => $this->purwokerto->id,
            'provider' => 'biteship',
            'service' => 'jne:reg',
            'tracking_number' => 'JNE123456',
            'shipping_status' => 'delivered',
            'creation_status' => Shipment::CREATION_CREATED,
        ]);
        ShipmentTrackingHistory::create([
            'shipment_id' => $shipment->id,
            'actor_name' => 'JNE',
            'status' => 'delivered',
            'note' => 'Diterima oleh Budi',
            'occurred_at' => now(),
        ]);

        $instantOrder = Order::create([
            'customer_id' => $customer->id,
            'branch_id' => $this->purwokerto->id,
            'order_number' => 'PS-PUR-20270102-INST01',
            'branch_code' => 'PUR',
            'access_token' => bin2hex(random_bytes(24)),
            'recipient_name' => 'Budi Santoso',
            'recipient_phone' => '081234567890',
            'address' => 'Glempang, Purwokerto',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Purwokerto Timur',
            'subtotal' => 500000,
            'discount_total' => 0,
            'shipping_cost' => 0,
            'grand_total' => 500000,
            'order_status' => OrderStatus::Shipped,
            'payment_status' => PaymentStatus::Paid,
            'placed_at' => now(),
        ]);
        Shipment::create([
            'order_id' => $instantOrder->id,
            'branch_id' => $this->purwokerto->id,
            'provider' => 'planet-shoes-instant',
            'service' => InstantDeliveryProvider::SERVICE,
            'shipping_status' => Shipment::INSTANT_DELIVERED,
            'handover_proof_path' => $instantProofPath,
            'creation_status' => Shipment::CREATION_MANUAL,
        ]);

        MembershipApplication::create([
            'customer_id' => $customer->id,
            'application_number' => 'MBR-20270102-001',
            'applicant_name' => 'Budi Santoso',
            'applicant_email' => $customer->email,
            'applicant_phone' => '081234567890',
            'full_name' => 'Budi Santoso',
            'address' => 'Purwokerto',
            'province' => 'Jawa Tengah',
            'regency' => 'Banyumas',
            'district' => 'Purwokerto Timur',
            'postal_code' => '53114',
            'registration_fee' => 50000,
            'payment_proof_path' => $memProofPath,
            'status' => MembershipApplication::STATUS_APPROVED,
            'submitted_at' => now(),
        ]);

        $event = Event::create([
            'branch_id' => $this->purwokerto->id,
            'slug' => 'fun-run-2027',
            'title_id' => 'Planet Shoes Fun Run 2027',
            'banner_path' => $eventImg,
            'status' => Event::STATUS_PUBLISHED,
            'is_published' => true,
            'is_active' => true,
        ]);
        EventImage::create([
            'event_id' => $event->id,
            'path' => $eventImg,
            'alt' => 'Fun Run',
            'sort_order' => 0,
        ]);

        $complaint = Complaint::create([
            'branch_id' => $this->purwokerto->id,
            'ticket_number' => 'PS-CS-20270102-00001',
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'category' => 'product_size',
            'subject' => 'Tanya ukuran sepatu',
            'message' => 'Apakah bisa tukar ke size 43?',
            'status' => 'open',
            'priority' => 'normal',
        ]);
        ComplaintMessage::create([
            'complaint_id' => $complaint->id,
            'sender_type' => 'customer',
            'sender_id' => $customer->id,
            'message' => 'Mohon bantuannya',
        ]);
        ComplaintAttachment::create([
            'complaint_id' => $complaint->id,
            'uploaded_by_type' => 'customer',
            'uploaded_by_id' => $customer->id,
            'original_filename' => 'foto.png',
            'stored_path' => $compAttPath,
            'mime_type' => 'image/png',
            'size' => 68,
        ]);

        ReturnRequest::create([
            'request_number' => 'PS-RET-20270102-00001',
            'branch_id' => $this->purwokerto->id,
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'type' => ReturnRequest::TYPE_EXCHANGE,
            'status' => ReturnRequest::STATUS_REQUESTED,
            'reason_category' => 'size_exchange',
            'reason_detail' => 'Terlalu sempit',
        ]);

        Banner::create([
            'branch_id' => $this->purwokerto->id,
            'title' => 'Hero Promo 2027',
            'image_path' => $bannerImg,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Review::create([
            'product_id' => $purProduct->id,
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'author_name' => 'Budi',
            'rating' => 5,
            'comment' => 'Nyaman dipakai lari!',
            'is_approved' => true,
        ]);

        // Add one safe setting and one secret setting (secret MUST never be exported!).
        StoreSetting::create(['key' => 'support_whatsapp', 'value' => '08123456789', 'group' => 'support']);
        StoreSetting::create(['key' => 'payment_webhook_secret', 'value' => 'TOP-SECRET-KEY', 'group' => 'security']);
        StoreSetting::create(['key' => 'doit_enabled', 'value' => 'true', 'group' => 'payment']);

        return compact(
            'category', 'brand', 'purProduct', 'purVariant', 'pbgProduct', 'pbgVariant',
            'customer', 'promo', 'order', 'payment', 'event', 'complaint',
            'catImg', 'brandImg', 'prodImg', 'bannerImg', 'eventImg',
            'payProofPath', 'compAttPath', 'memProofPath', 'instantProofPath',
        );
    }

    public function test_backup_permissions_enforce_role_separation(): void
    {
        $this->get(route('admin.backups.index'))->assertRedirect();

        foreach ([$this->productAdmin, $this->orderAdmin, $this->serviceAdmin, $this->staff] as $deniedUser) {
            $this->actingAs($deniedUser)->get(route('admin.backups.index'))->assertForbidden();
            $this->actingAs($deniedUser)->post(route('admin.backups.export'), ['modules' => ['products']])->assertForbidden();
        }

        $this->actingAs($this->superAdmin)->get(route('admin.backups.index'))
            ->assertOk()
            ->assertSee('Backup &amp; Restore', false);

        $this->actingAs($this->purAdmin)->get(route('admin.backups.index'))
            ->assertOk()
            ->assertSee('ADMIN PURWOKERTO');

        $this->actingAs($this->pbgAdmin)->get(route('admin.backups.index'))
            ->assertOk()
            ->assertDontSee('Instant Planet Shoes');
    }

    public function test_full_export_all_16_modules_produces_valid_zip_manifest_and_excludes_secrets(): void
    {
        $this->seedFullDataset();

        $allModules = [
            'products', 'categories', 'brands', 'stock', 'orders', 'payments',
            'customers', 'shipments', 'instant_delivery', 'shipment_history',
            'memberships', 'events', 'complaints', 'returns', 'promotions', 'website_content',
        ];

        $this->actingAs($this->superAdmin)
            ->post(route('admin.backups.export'), [
                'modules' => $allModules,
                'dependency_mode' => 'include',
                'filter_mode' => 'all',
            ])
            ->assertRedirect();

        $backup = Backup::query()->latest('id')->firstOrFail();
        $this->assertSame(Backup::STATUS_COMPLETED, $backup->status);
        $this->assertGreaterThan(0, $backup->total_records);
        $this->assertGreaterThanOrEqual(8, $backup->total_files);
        $this->assertNotEmpty($backup->checksum_sha256);
        $this->assertGreaterThan(0, $backup->report['performance']['total_ms']);
        $this->assertGreaterThan(0, $backup->report['performance']['database_query_count']);
        $this->assertArrayHasKey('database_query_ms', $backup->report['performance']);
        $this->assertArrayHasKey('zip_finalize_ms', $backup->report['performance']);
        $this->assertArrayHasKey('peak_memory_bytes', $backup->report['performance']);

        // Verify ZIP structure, checksums, media entries, and NO secret leakage.
        $zipPath = Storage::disk('local')->path($backup->storage_path);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath, ZipArchive::RDONLY) === true);

        $manifest = json_decode((string) $zip->getFromName('backup/manifest.json'), true);
        $this->assertIsArray($manifest);
        $this->assertSame('planet-shoes', $manifest['app_source']);
        $this->assertSame('1.0', $manifest['format_version']);
        $this->assertCount(16, $manifest['modules']);

        // Customers must NEVER contain password hash or remember_token!
        $customersJson = (string) $zip->getFromName('backup/customers/customers.json');
        $this->assertStringNotContainsString('password', strtolower($customersJson));
        $this->assertStringNotContainsString('remember_token', strtolower($customersJson));
        $this->assertStringNotContainsString('SuperSecretPassword', $customersJson);

        // Store settings must NEVER contain webhook secrets or doit_enabled!
        $pagesJson = (string) $zip->getFromName('backup/website-content/pages.json');
        $this->assertStringContainsString('support_whatsapp', $pagesJson);
        $this->assertStringNotContainsString('TOP-SECRET-KEY', $pagesJson);
        $this->assertStringNotContainsString('doit_enabled', $pagesJson);

        // Private proofs must sit under backup/media/private/local/
        $mediaEntries = array_column($manifest['media_files'], 'zip_path');
        $this->assertTrue(collect($mediaEntries)->contains(fn ($p) => str_starts_with($p, 'backup/media/private/local/') && str_contains($p, 'payment-proofs')));
        $this->assertTrue(collect($mediaEntries)->contains(fn ($p) => str_starts_with($p, 'backup/media/private/local/') && str_contains($p, 'complaints')));
        $this->assertTrue(collect($mediaEntries)->contains(fn ($p) => str_starts_with($p, 'backup/media/public/public/') && str_contains($p, 'products')));

        $zip->close();

        $this->assertTrue(AuditLog::query()->where('action', 'backup.exported')->exists());
    }

    public function test_branch_isolation_prevents_cross_branch_export_download_and_delete(): void
    {
        $this->seedFullDataset();

        // PUR admin tries to tamper branch_id to PBG during export.
        $this->actingAs($this->purAdmin)
            ->post(route('admin.backups.export'), [
                'modules' => ['categories', 'products'],
                'branch_id' => $this->purbalingga->id,
                'dependency_mode' => 'include',
            ])
            ->assertRedirect();

        $purBackup = Backup::query()->latest('id')->firstOrFail();
        $this->assertSame($this->purwokerto->id, (int) $purBackup->branch_id);

        $zip = new ZipArchive;
        $zip->open(Storage::disk('local')->path($purBackup->storage_path), ZipArchive::RDONLY);
        $productsJson = (string) $zip->getFromName('backup/products/products.json');
        $zip->close();

        $this->assertStringContainsString('air-pegasus-pur', $productsJson);
        $this->assertStringNotContainsString('air-pegasus-pbg', $productsJson);

        // PBG admin cannot view, download, or delete PUR's backup.
        $this->actingAs($this->pbgAdmin)->get(route('admin.backups.show', $purBackup))->assertForbidden();
        $this->actingAs($this->pbgAdmin)->get(route('admin.backups.download', $purBackup))->assertForbidden();
        $this->actingAs($this->pbgAdmin)->delete(route('admin.backups.destroy', $purBackup))->assertForbidden();

        // PUR admin cannot delete archive either (Super Admin only).
        $this->actingAs($this->purAdmin)->delete(route('admin.backups.destroy', $purBackup))->assertForbidden();
    }

    public function test_strict_dependency_mode_blocks_export_without_required_dependencies(): void
    {
        $this->seedFullDataset();

        $this->actingAs($this->superAdmin)
            ->post(route('admin.backups.export'), [
                'modules' => ['products'],
                'dependency_mode' => 'strict',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, Backup::query()->where('status', Backup::STATUS_COMPLETED)->count());
    }

    public function test_export_preview_endpoint_returns_live_database_breakdown(): void
    {
        $this->seedFullDataset();

        $response = $this->actingAs($this->superAdmin)
            ->postJson(route('admin.backups.preview-export'), [
                'modules' => ['products', 'stock', 'orders', 'payments'],
                'dependency_mode' => 'include',
            ])
            ->assertOk()
            ->assertJsonStructure([
                'scope_label', 'resolved_modules', 'total_records', 'total_files', 'estimated_archive_human', 'modules',
            ]);

        $data = $response->json();
        $this->assertSame(2, $data['modules']['products']['primary_count']);
        $this->assertSame(2, $data['modules']['stock']['primary_count']);
        $this->assertContains('categories', $data['resolved_modules']);
    }

    public function test_backup_export_is_processed_by_database_queue_worker(): void
    {
        config([
            'backup.use_queue' => true,
            'backup.queue_name' => 'backups',
            'queue.default' => 'database',
        ]);

        Category::create(['name' => 'Queued category', 'slug' => 'queued-category', 'is_active' => true]);

        $response = $this->actingAs($this->superAdmin)->post(route('admin.backups.export'), [
            'modules' => ['categories'],
            'dependency_mode' => 'include',
            'filter_mode' => 'all',
        ]);

        $backup = Backup::query()->latest('id')->firstOrFail();
        $this->assertSame(Backup::STATUS_PENDING, $backup->status);
        $this->assertDatabaseHas('jobs', ['queue' => 'backups']);

        Artisan::call('queue:work', [
            '--once' => true,
            '--queue' => 'backups',
            '--tries' => 1,
            '--timeout' => 120,
        ]);

        $this->assertSame(Backup::STATUS_COMPLETED, $backup->fresh()->status);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertTrue(Storage::disk('local')->exists($backup->fresh()->storage_path));
        $response->assertRedirect(route('admin.backups.show', $backup));
    }

    public function test_super_admin_control_center_is_visible_only_to_super_admin(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.control-center'))
            ->assertOk()
            ->assertSee('Super Admin Control Center')
            ->assertSee('Planet Shoes Purwokerto');

        $this->actingAs($this->purAdmin)
            ->get(route('admin.control-center'))
            ->assertForbidden();

        $this->actingAs($this->purAdmin)
            ->get(route('admin.dashboard'))
            ->assertDontSee('Super Admin Control Center');
    }

    public function test_round_trip_import_restores_records_media_and_prevents_duplicates_on_reimport(): void
    {
        $data = $this->seedFullDataset();
        $exporter = app(BackupExportService::class);
        $validator = app(BackupArchiveValidator::class);
        $importer = app(BackupImportService::class);

        $backup = $exporter->createExportRecord($this->superAdmin, [
            'categories', 'brands', 'products', 'stock', 'customers', 'promotions',
            'orders', 'payments', 'shipments', 'events', 'complaints', 'website_content',
        ]);
        $backup = $exporter->runExport($backup, $this->superAdmin);
        $zipBytes = Storage::disk('local')->get($backup->storage_path);
        $tmpUpload = tempnam(sys_get_temp_dir(), 'bkp_test_').'.zip';
        file_put_contents($tmpUpload, $zipBytes);

        // Simulate disaster: wipe media files & records from target environment.
        Storage::disk('public')->delete([$data['catImg'], $data['brandImg'], $data['prodImg'], $data['bannerImg'], $data['eventImg']]);
        Storage::disk('local')->delete([$data['payProofPath'], $data['compAttPath']]);
        $originalMovements = InventoryMovement::query()->count();

        $uploaded = new UploadedFile($tmpUpload, 'restore.zip', 'application/zip', null, true);
        $staging = $validator->stageUploadedArchive($uploaded, $this->superAdmin);
        $this->assertSame(BackupImportStaging::STATUS_VALIDATED, $staging->status);

        // Upload alone MUST NOT write any files or duplicate records!
        $this->assertFalse(Storage::disk('public')->exists($data['prodImg']));
        $this->assertFalse(Storage::disk('local')->exists($data['payProofPath']));

        // Run import with UPDATE policy to restore media & verify idempotency.
        $restored = $importer->runImport($staging, $this->superAdmin, $staging->manifest['modules'], BackupImportService::POLICY_UPDATE);
        $this->assertSame(Backup::STATUS_COMPLETED, $restored->status);

        // Public media restored to public disk; private media strictly restored to local disk!
        $this->assertTrue(Storage::disk('public')->exists($data['prodImg']));
        $this->assertTrue(Storage::disk('public')->exists($data['brandImg']));
        $this->assertTrue(Storage::disk('public')->exists($data['catImg']));
        $this->assertTrue(Storage::disk('public')->exists($data['eventImg']));
        $this->assertTrue(Storage::disk('public')->exists($data['bannerImg']));
        $this->assertTrue(Storage::disk('local')->exists($data['payProofPath']));
        $this->assertTrue(Storage::disk('local')->exists($data['compAttPath']));
        $this->assertFalse(Storage::disk('public')->exists($data['payProofPath']));
        $this->assertFalse(Storage::disk('public')->exists($data['compAttPath']));

        // Re-import exact same archive with SKIP policy -> zero duplicates & zero doubled stock!
        $uploaded2 = new UploadedFile($tmpUpload, 'restore-twice.zip', 'application/zip', null, true);
        $staging2 = $validator->stageUploadedArchive($uploaded2, $this->superAdmin);
        $reimport = $importer->runImport($staging2, $this->superAdmin, $staging2->manifest['modules'], BackupImportService::POLICY_SKIP);
        $this->assertSame(Backup::STATUS_COMPLETED, $reimport->status);

        $this->assertSame(2, Product::query()->count());
        $this->assertSame(2, Inventory::query()->count());
        $this->assertSame(12, Inventory::query()->where('product_variant_id', $data['purVariant']->id)->value('quantity_on_hand'));
        // Movements count may grow once during first restore if original movements had no map,
        // but the SECOND import MUST add 0 duplicate movements!
        $afterFirst = InventoryMovement::query()->count();
        $this->assertGreaterThanOrEqual($originalMovements, $afterFirst);

        $uploaded3 = new UploadedFile($tmpUpload, 'restore-thrice.zip', 'application/zip', null, true);
        $staging3 = $validator->stageUploadedArchive($uploaded3, $this->superAdmin);
        $importer->runImport($staging3, $this->superAdmin, ['stock'], BackupImportService::POLICY_SKIP);
        $this->assertSame($afterFirst, InventoryMovement::query()->count());

        @unlink($tmpUpload);
    }

    public function test_create_as_new_policy_creates_unique_product_slug_and_sku(): void
    {
        $this->seedFullDataset();
        $exporter = app(BackupExportService::class);
        $validator = app(BackupArchiveValidator::class);
        $importer = app(BackupImportService::class);

        $backup = $exporter->createExportRecord($this->superAdmin, ['categories', 'brands', 'products']);
        $backup = $exporter->runExport($backup, $this->superAdmin);
        $tmp = tempnam(sys_get_temp_dir(), 'bkp_new_').'.zip';
        file_put_contents($tmp, Storage::disk('local')->get($backup->storage_path));

        $staging = $validator->stageUploadedArchive(new UploadedFile($tmp, 'new.zip', 'application/zip', null, true), $this->superAdmin);
        $result = $importer->runImport($staging, $this->superAdmin, ['products'], BackupImportService::POLICY_CREATE_NEW, 'existing');

        $this->assertSame(Backup::STATUS_COMPLETED, $result->status);
        $this->assertSame(4, Product::query()->count()); // 2 original + 2 created as new
        $this->assertSame(4, ProductVariant::query()->count());
        @unlink($tmp);
    }

    public function test_security_validator_rejects_corrupt_checksum_traversal_and_php_payload(): void
    {
        $validator = app(BackupArchiveValidator::class);

        // 1. Corrupt non-ZIP file
        $corrupt = tempnam(sys_get_temp_dir(), 'bkp_corrupt_').'.zip';
        file_put_contents($corrupt, 'NOT A REAL ZIP FILE');
        $this->expectExceptionMessage('Arsip ZIP rusak');
        try {
            $validator->validateZipPath($corrupt, $this->superAdmin);
        } finally {
            @unlink($corrupt);
        }
    }

    public function test_security_validator_rejects_path_traversal_entry(): void
    {
        $zipFile = tempnam(sys_get_temp_dir(), 'bkp_trav_').'.zip';
        $zip = new ZipArchive;
        $zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('../evil.txt', 'boom');
        $zip->close();

        try {
            app(BackupArchiveValidator::class)->validateZipPath($zipFile, $this->superAdmin);
            $this->fail('Expected path traversal exception.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Path traversal', $e->getMessage());
        } finally {
            @unlink($zipFile);
        }
    }

    public function test_security_validator_rejects_php_file_inside_archive(): void
    {
        $zipFile = tempnam(sys_get_temp_dir(), 'bkp_php_').'.zip';
        $zip = new ZipArchive;
        $zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('backup/shell.php', '<?php system("id");');
        $zip->close();

        try {
            app(BackupArchiveValidator::class)->validateZipPath($zipFile, $this->superAdmin);
            $this->fail('Expected blocked extension exception.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Ekstensi file berbahaya', $e->getMessage());
        } finally {
            @unlink($zipFile);
        }
    }

    public function test_security_validator_rejects_tampered_checksum(): void
    {
        $this->seedFullDataset();
        $exporter = app(BackupExportService::class);
        $backup = $exporter->runExport($exporter->createExportRecord($this->superAdmin, ['categories']), $this->superAdmin);

        $tampered = tempnam(sys_get_temp_dir(), 'bkp_tamp_').'.zip';
        file_put_contents($tampered, Storage::disk('local')->get($backup->storage_path));

        $zip = new ZipArchive;
        $zip->open($tampered);
        $zip->addFromString('backup/categories/categories.json', '[{"slug":"tampered"}]');
        $zip->close();

        try {
            app(BackupArchiveValidator::class)->validateZipPath($tampered, $this->superAdmin);
            $this->fail('Expected checksum validation failure.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Checksum file tidak valid', $e->getMessage());
        } finally {
            @unlink($tampered);
        }
    }

    public function test_super_admin_bulk_archive_deletion_preserves_history_and_audit(): void
    {
        $this->seedFullDataset();
        $exporter = app(BackupExportService::class);
        $first = $exporter->runExport($exporter->createExportRecord($this->superAdmin, ['brands']), $this->superAdmin);
        $second = $exporter->runExport($exporter->createExportRecord($this->superAdmin, ['brands']), $this->superAdmin);

        $this->actingAs($this->superAdmin)
            ->delete(route('admin.backups.bulk-destroy'), ['ids' => [$first->id, $second->id]])
            ->assertRedirect();

        foreach ([$first, $second] as $backup) {
            $backup->refresh();
            $this->assertNull($backup->storage_path);
            $this->assertNotNull($backup->deleted_archive_at);
        }

        $this->assertGreaterThanOrEqual(2, AuditLog::query()->where('action', 'backup.archive_deleted')->count());
    }

    public function test_signed_download_and_archive_deletion_preserves_audit_trail(): void
    {
        $this->seedFullDataset();
        $exporter = app(BackupExportService::class);
        $backup = $exporter->runExport($exporter->createExportRecord($this->superAdmin, ['brands']), $this->superAdmin);

        $signedUrl = URL::temporarySignedRoute('admin.backups.download-signed', now()->addMinutes(10), ['backup' => $backup->id]);

        $this->actingAs($this->superAdmin)
            ->get($signedUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/zip')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Delete archive file -> ZIP gone, audit row preserved!
        $oldPath = $backup->storage_path;
        $this->actingAs($this->superAdmin)
            ->delete(route('admin.backups.destroy', $backup))
            ->assertRedirect();

        $backup->refresh();
        $this->assertNull($backup->storage_path);
        $this->assertNotNull($backup->deleted_archive_at);
        $this->assertFalse(Storage::disk('local')->exists($oldPath));
        $this->assertTrue(AuditLog::query()->where('action', 'backup.archive_deleted')->exists());
        $this->actingAs($this->superAdmin)->get(route('admin.backups.download', $backup))->assertNotFound();
    }

    public function test_cancel_staged_import_removes_file_and_records_cancelled_status(): void
    {
        $this->seedFullDataset();
        $exporter = app(BackupExportService::class);
        $backup = $exporter->runExport($exporter->createExportRecord($this->superAdmin, ['brands']), $this->superAdmin);
        $tmp = tempnam(sys_get_temp_dir(), 'bkp_cancel_').'.zip';
        file_put_contents($tmp, Storage::disk('local')->get($backup->storage_path));

        $staging = app(BackupArchiveValidator::class)->stageUploadedArchive(
            new UploadedFile($tmp, 'cancel.zip', 'application/zip', null, true),
            $this->superAdmin,
        );
        $stagedPath = $staging->storage_path;
        @unlink($tmp);

        $this->actingAs($this->superAdmin)
            ->post(route('admin.backups.imports.cancel', $staging))
            ->assertRedirect();

        $this->assertSame(BackupImportStaging::STATUS_CANCELLED, $staging->fresh()->status);
        $this->assertFalse(Storage::disk('local')->exists($stagedPath));
        $this->assertTrue(Backup::query()->where('type', Backup::TYPE_IMPORT)->where('status', Backup::STATUS_CANCELLED)->exists());
    }
}
