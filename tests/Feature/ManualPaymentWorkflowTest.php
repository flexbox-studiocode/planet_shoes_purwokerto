<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentProof;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Branch\BranchContext;
use App\Services\Cart\CartService;
use App\Services\Checkout\CheckoutService;
use App\Services\Inventory\InventoryService;
use App\Services\Payment\PaymentService;
use App\Services\Shipping\ShippingAddress;
use App\Services\Shipping\ShippingService;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ManualPaymentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Branch $pur;

    private Branch $pbg;

    private ProductVariant $variantPur;

    private ProductVariant $variantPbg;

    private Customer $customer;

    private User $superAdmin;

    private User $purAdmin;

    private User $pbgAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seed(PaymentMethodSeeder::class);

        $this->pur = Branch::query()->firstOrCreate(
            ['slug' => Branch::PURWOKERTO],
            [
                'code' => 'PUR',
                'name' => 'Planet Shoes Purwokerto',
                'address' => 'Glempang, Purwokerto Lor',
                'latitude' => -7.416791134734331,
                'longitude' => 109.24327861071106,
                'is_active' => true,
            ],
        );

        $this->pbg = Branch::query()->firstOrCreate(
            ['slug' => Branch::PURBALINGGA],
            [
                'code' => 'PBG',
                'name' => 'Planet Shoes Purbalingga',
                'address' => 'Jl. Jend. Sudirman No.162, Purbalingga',
                'latitude' => -7.390294135230141,
                'longitude' => 109.36816395089798,
                'is_active' => true,
            ],
        );

        $brand = Brand::create(['name' => 'Specs', 'slug' => 'specs', 'is_active' => true]);
        $category = Category::create(['name' => 'Futsal', 'slug' => 'futsal', 'is_active' => true]);

        $productPur = Product::create([
            'branch_id' => $this->pur->id,
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'name' => 'Sepatu PUR',
            'slug' => 'sepatu-pur',
            'status' => ProductStatus::Active,
        ]);
        $this->variantPur = ProductVariant::create([
            'branch_id' => $this->pur->id,
            'product_id' => $productPur->id,
            'sku' => 'PUR-41',
            'size' => '41',
            'color' => 'Merah',
            'price' => 300000,
            'weight_grams' => 800,
            'is_active' => true,
        ]);
        app(InventoryService::class)->adjust($this->variantPur, 3, InventoryMovementType::InitialStock);

        $productPbg = Product::create([
            'branch_id' => $this->pbg->id,
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'name' => 'Sepatu PBG',
            'slug' => 'sepatu-pbg',
            'status' => ProductStatus::Active,
        ]);
        $this->variantPbg = ProductVariant::create([
            'branch_id' => $this->pbg->id,
            'product_id' => $productPbg->id,
            'sku' => 'PBG-42',
            'size' => '42',
            'color' => 'Biru',
            'price' => 350000,
            'weight_grams' => 800,
            'is_active' => true,
        ]);
        app(InventoryService::class)->adjust($this->variantPbg, 2, InventoryMovementType::InitialStock);

        $this->customer = Customer::create([
            'name' => 'Pembeli Manual',
            'email' => 'manual@example.test',
            'password' => 'StrongPass123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@example.test',
            'password' => 'StrongPass123!',
            'role' => User::ROLE_ADMIN,
            'branch_id' => null,
            'is_active' => true,
        ]);

        $this->purAdmin = User::create([
            'name' => 'Admin PUR',
            'email' => 'pur@example.test',
            'password' => 'StrongPass123!',
            'role' => User::ROLE_ADMIN,
            'branch_id' => $this->pur->id,
            'is_active' => true,
        ]);

        $this->pbgAdmin = User::create([
            'name' => 'Admin PBG',
            'email' => 'pbg@example.test',
            'password' => 'StrongPass123!',
            'role' => User::ROLE_ADMIN,
            'branch_id' => $this->pbg->id,
            'is_active' => true,
        ]);
    }

    private function createOrder(Branch $branch, ProductVariant $variant): Order
    {
        $this->actingAs($this->customer, 'customer');

        $session = app('session.store');
        $session->put(BranchContext::SESSION_KEY, $branch->slug);
        $req = request();
        $req->setLaravelSession($session);
        app(BranchContext::class)->set($req, $branch);

        $cartService = app(CartService::class);
        $cartService->add($variant->fresh(['product.category', 'inventory']), 1, $branch);
        $cart = $cartService->current(branch: $branch);

        $address = new ShippingAddress('Jawa Tengah', 'Banyumas', 'Purwokerto Timur', '53114', 'Jl. Test 1');
        $rates = app(ShippingService::class)->rates($address, $cart);

        return app(CheckoutService::class)->placeOrder([
            'recipient_name' => 'Pembeli Manual',
            'recipient_phone' => '081234567890',
            'address' => 'Jl. Test 1',
            'province' => 'Jawa Tengah',
            'city' => 'Banyumas',
            'district' => 'Purwokerto Timur',
            'village' => 'Purwokerto Lor',
            'postal_code' => '53114',
            'shipping_service' => $rates[0]['service'],
            'terms' => true,
        ]);
    }

    public function test_seeder_configures_all_five_official_central_methods_and_qris_asset(): void
    {
        $this->assertFileExists(public_path(PaymentMethod::DEFAULT_QRIS_ASSET));
        $this->assertSame(5, PaymentMethod::query()->count());

        $this->assertDatabaseHas('payment_methods', [
            'code' => 'manual_qris',
            'merchant_name' => 'PLANET SHOES',
            'nmid' => 'ID1023269523933',
            'terminal_code' => 'A01',
        ]);
        $this->assertDatabaseHas('payment_methods', ['code' => 'manual_bca', 'account_number' => '3580631168', 'account_holder' => 'Reno Satriyo Pambudi']);
        $this->assertDatabaseHas('payment_methods', ['code' => 'manual_bni', 'account_number' => '1230184464', 'account_holder' => 'Reno Satriyo Pambudi']);
        $this->assertDatabaseHas('payment_methods', ['code' => 'manual_bri_1', 'account_number' => '6830-0101-1743-537', 'account_holder' => 'Reno Satriyo Pambudi']);
        $this->assertDatabaseHas('payment_methods', ['code' => 'manual_bri_2', 'account_number' => '0077-0114-9746-500', 'account_holder' => 'Reno Satriyo Pambudi']);
    }

    public function test_scenario_a_qris_upload_admin_approval_and_single_stock_commit(): void
    {
        $order = $this->createOrder($this->pur, $this->variantPur);

        $this->actingAs($this->customer, 'customer')
            ->post(route('order.payment', $order), ['method' => PaymentMethod::CODE_QRIS])
            ->assertRedirect(route('order.status', $order));

        $payment = $order->payments()->sole();
        $this->assertSame('manual_qris', $payment->method);
        $this->assertSame('ID1023269523933', $payment->method_snapshot['nmid']);

        $this->get(route('order.status', $order))
            ->assertOk()
            ->assertSee('ID1023269523933')
            ->assertSee('qris-planet-shoes-official.jpg');

        $proofFile = UploadedFile::fake()->image('bukti-qris.jpg', 800, 1200);
        $this->post(route('order.proof', $order), [
            'payment_id' => $payment->id,
            'proof' => $proofFile,
            'sender_name' => '   ',
            'payer_whatsapp' => '6281234567890',
        ])->assertSessionHasErrors(['sender_name', 'sender_provider']);
        $this->assertSame(0, $payment->proofs()->count());
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);

        $proofFile = UploadedFile::fake()->image('bukti-qris.jpg', 800, 1200);
        $this->post(route('order.proof', $order), [
            'payment_id' => $payment->id,
            'proof' => $proofFile,
            'sender_name' => ' Budi Pengirim ',
            'sender_provider' => 'GoPay',
            'payer_whatsapp' => '081234567890',
            'note' => 'Sudah bayar via GoPay',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $payment->refresh();
        $order->refresh();
        $this->assertSame(PaymentStatus::UnderReview, $payment->status);
        $this->assertSame(OrderStatus::PaymentUnderReview, $order->order_status);
        $this->assertDatabaseHas('payment_proofs', [
            'payment_id' => $payment->id,
            'status' => PaymentProof::STATUS_SUBMITTED,
            'sender_name' => 'Budi Pengirim',
            'sender_provider' => 'GoPay',
            'payer_whatsapp' => '6281234567890',
        ]);
        Storage::disk('local')->assertExists($payment->proof_path);

        $this->get(route('order.status', $order).'?detail=1')
            ->assertOk()
            ->assertSee('Menunggu verifikasi')
            ->assertSee('Riwayat perubahan status pesanan')
            ->assertSee('SKU')
            ->assertSee('Unggah bukti terakhir');

        $this->actingAs($this->purAdmin, 'web')
            ->get(route('admin.payments.show', $payment))
            ->assertOk()
            ->assertSee('Detail pembayaran')
            ->assertSee('bukti-qris.jpg')
            ->assertSee('Budi Pengirim')
            ->assertSee('GoPay')
            ->assertSee('Hubungi via WhatsApp')
            ->assertSee('6281234567890')
            ->assertSee('Tindakan verifikasi');

        $paymentDate = $payment->created_at->format('Y-m-d');
        $this->get(route('admin.payments.index', [
            'q' => $order->recipient_name,
            'from_date' => $paymentDate,
            'to_date' => $paymentDate,
        ]))
            ->assertOk()
            ->assertSee($order->order_number);

        // Admin PUR approves twice -> stock committed EXACTLY ONCE.
        $this->actingAs($this->purAdmin, 'web')
            ->post(route('admin.payments.approve', $payment))
            ->assertRedirect();

        app(PaymentService::class)->approveManual($payment->fresh(), $this->purAdmin);

        $order->refresh();
        $payment->refresh();
        $inv = Inventory::query()->where('product_variant_id', $this->variantPur->id)->firstOrFail();

        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame(OrderStatus::Processing, $order->order_status);
        $this->assertSame(2, $inv->quantity_on_hand);
        $this->assertSame(0, $inv->quantity_reserved);
        $this->assertNotNull($order->stock_committed_at);
        $this->assertDatabaseHas('payment_proofs', ['payment_id' => $payment->id, 'status' => PaymentProof::STATUS_APPROVED]);
        $notifications = CustomerNotification::where('order_id', $order->id)
            ->where('type', CustomerNotification::TYPE_PAYMENT_CONFIRMED);
        $this->assertSame(1, $notifications->count());
        $notification = $notifications->sole();
        $this->assertSame($this->customer->id, $notification->customer_id);
        $this->assertSame(route('order.status', $order), $notification->action_url);
        $this->assertTrue($notification->show_toast);
        $this->get(route('order.status', $order))->assertSee('Pembayaran terverifikasi');
    }

    public function test_scenario_b_all_four_bank_transfer_methods_work(): void
    {
        foreach ([
            PaymentMethod::CODE_BCA => '3580631168',
            PaymentMethod::CODE_BNI => '1230184464',
            PaymentMethod::CODE_BRI_1 => '6830-0101-1743-537',
            PaymentMethod::CODE_BRI_2 => '0077-0114-9746-500',
        ] as $code => $expectedAccount) {
            app(InventoryService::class)->adjust($this->variantPur, 1, InventoryMovementType::StockIn);
            $order = $this->createOrder($this->pur, $this->variantPur);

            $this->actingAs($this->customer, 'customer')
                ->post(route('order.payment', $order), ['method' => $code])
                ->assertRedirect();

            $this->get(route('order.status', $order))
                ->assertOk()
                ->assertSee($expectedAccount)
                ->assertSee('Reno Satriyo Pambudi');
        }
    }

    public function test_scenario_c_rejection_preserves_history_grants_12h_and_allows_method_switch(): void
    {
        $order = $this->createOrder($this->pur, $this->variantPur);

        $this->actingAs($this->customer, 'customer')
            ->post(route('order.payment', $order), ['method' => PaymentMethod::CODE_BCA]);

        $payment1 = $order->payments()->sole();
        $firstFile = UploadedFile::fake()->image('bukti-1.png', 600, 600);
        $this->post(route('order.proof', $order), [
            'payment_id' => $payment1->id,
            'proof' => $firstFile,
            'sender_name' => 'Budi Pengirim',
            'sender_provider' => 'BCA',
            'payer_whatsapp' => '6281234567890',
        ]);

        $proof1 = PaymentProof::query()->where('payment_id', $payment1->id)->firstOrFail();

        $this->actingAs($this->purAdmin, 'web')
            ->post(route('admin.payments.reject', $payment1), ['reason' => 'Nominal kurang Rp1.000'])
            ->assertRedirect();

        $payment1->refresh();
        $order->refresh();
        $this->assertSame(PaymentStatus::Rejected, $payment1->status);
        $this->assertSame(OrderStatus::PaymentRejected, $order->order_status);
        $this->assertTrue($order->payment_deadline_at->greaterThan(now()->addHours(11)));
        $this->assertSame(PaymentProof::STATUS_REJECTED, $proof1->fresh()->status);
        Storage::disk('local')->assertExists($proof1->storage_path);

        // Customer switches to BNI and uploads second proof.
        $this->actingAs($this->customer, 'customer')
            ->post(route('order.payment', $order), ['method' => PaymentMethod::CODE_BNI])
            ->assertRedirect();

        $payment2 = $order->payments()->where('id', '!=', $payment1->id)->sole();
        $this->assertSame(PaymentStatus::Pending, $payment2->status);
        $this->assertSame(1, $order->payments()->whereIn('status', [PaymentStatus::Pending, PaymentStatus::UnderReview])->count());

        $secondFile = UploadedFile::fake()->image('bukti-2.png', 600, 600);
        $this->post(route('order.proof', $order), [
            'payment_id' => $payment2->id,
            'proof' => $secondFile,
            'sender_name' => 'Budi Pengirim',
            'sender_provider' => 'BNI',
            'payer_whatsapp' => '6281234567890',
        ]);

        // Both historical proofs remain intact on disk & in DB!
        $this->assertSame(2, PaymentProof::query()->where('order_id', $order->id)->count());
        Storage::disk('local')->assertExists($proof1->storage_path);
        Storage::disk('local')->assertExists($payment2->fresh()->proof_path);
    }

    public function test_scenario_d_and_e_reminders_expiry_and_under_review_protection(): void
    {
        $baseTime = Carbon::parse('2026-12-31 10:00:00');
        Carbon::setTestNow($baseTime);

        $orderUnpaid = $this->createOrder($this->pur, $this->variantPur);
        $this->actingAs($this->customer, 'customer')
            ->post(route('order.payment', $orderUnpaid), ['method' => PaymentMethod::CODE_BCA]);
        $paymentUnpaid = $orderUnpaid->payments()->sole();

        $orderReview = $this->createOrder($this->pur, $this->variantPur);
        $this->actingAs($this->customer, 'customer')
            ->post(route('order.payment', $orderReview), ['method' => PaymentMethod::CODE_QRIS]);
        $paymentReview = $orderReview->payments()->sole();
        $this->post(route('order.proof', $orderReview), [
            'payment_id' => $paymentReview->id,
            'proof' => UploadedFile::fake()->image('review.jpg'),
            'sender_name' => 'Budi Pengirim',
            'sender_provider' => 'GoPay',
            'payer_whatsapp' => '081234567890',
        ]);

        // At hour 6: reminder 6h sent to unpaid only.
        Carbon::setTestNow($baseTime->copy()->addHours(6)->addMinutes(5));
        $this->artisan('payments:process-lifecycle')->assertExitCode(0);
        $this->assertNotNull($paymentUnpaid->fresh()->reminder_6h_sent_at);
        $this->assertNull($paymentUnpaid->fresh()->reminder_10h_sent_at);
        $this->assertNull($paymentReview->fresh()->reminder_6h_sent_at);

        // At hour 10: reminder 10h sent to unpaid only.
        Carbon::setTestNow($baseTime->copy()->addHours(10)->addMinutes(5));
        $this->artisan('payments:process-lifecycle')->assertExitCode(0);
        $this->assertNotNull($paymentUnpaid->fresh()->reminder_10h_sent_at);

        // Past hour 12: unpaid expires and releases stock; under_review stays alive!
        Carbon::setTestNow($baseTime->copy()->addHours(12)->addMinutes(10));
        $this->artisan('payments:process-lifecycle')->assertExitCode(0);

        $this->assertSame(OrderStatus::Expired, $orderUnpaid->fresh()->order_status);
        $this->assertSame(PaymentStatus::Expired, $paymentUnpaid->fresh()->status);
        $this->assertDatabaseHas('stock_reservations', [
            'order_id' => $orderUnpaid->id,
            'status' => StockReservation::STATUS_EXPIRED,
        ]);

        // Under-review order MUST NOT be expired.
        $this->assertSame(OrderStatus::PaymentUnderReview, $orderReview->fresh()->order_status);
        $this->assertSame(PaymentStatus::UnderReview, $paymentReview->fresh()->status);
        $this->assertDatabaseHas('stock_reservations', [
            'order_id' => $orderReview->id,
            'status' => StockReservation::STATUS_RESERVED,
        ]);

        // Only the under_review order's 1 unit remains reserved.
        $inv = Inventory::query()->where('product_variant_id', $this->variantPur->id)->firstOrFail();
        $this->assertSame(3, $inv->quantity_on_hand);
        $this->assertSame(1, $inv->quantity_reserved);

        // Manual late payment reconciliation does not resurrect the expired order.
        $this->actingAs($this->purAdmin, 'web')
            ->post(route('admin.payments.reconcile-manual', $paymentUnpaid), [
                'reconciliation_note' => 'Customer transfer terlambat, proses refund manual',
            ])
            ->assertRedirect();

        $this->assertTrue($paymentUnpaid->fresh()->late_payment_flag);
        $this->assertSame(OrderStatus::Expired, $orderUnpaid->fresh()->order_status);

        Carbon::setTestNow();
    }

    public function test_cms_payment_methods_super_admin_only_and_preserves_old_snapshots(): void
    {
        $bca = PaymentMethod::query()->where('code', PaymentMethod::CODE_BCA)->firstOrFail();

        // Branch admin cannot access central payment method settings.
        $this->actingAs($this->purAdmin, 'web')
            ->get(route('admin.payment-methods.index'))
            ->assertForbidden();

        // Create order with original BCA number.
        $order = $this->createOrder($this->pur, $this->variantPur);
        $this->actingAs($this->customer, 'customer')
            ->post(route('order.payment', $order), ['method' => PaymentMethod::CODE_BCA]);
        $oldPayment = $order->payments()->sole();
        $this->assertSame('3580631168', $oldPayment->method_snapshot['account_number']);

        // Super Admin updates BCA number and deactivates BNI.
        $this->actingAs($this->superAdmin, 'web')
            ->put(route('admin.payment-methods.update', $bca), [
                'name' => 'Transfer Bank BCA Baru',
                'bank_name' => 'BCA',
                'account_number' => '9999999999',
                'account_holder' => 'Reno Updated',
                'is_active' => '1',
                'sort_order' => 2,
            ])
            ->assertRedirect(route('admin.payment-methods.index'));

        // Old payment snapshot MUST remain unchanged!
        $this->assertSame('3580631168', $oldPayment->fresh()->method_snapshot['account_number']);

        $bni = PaymentMethod::query()->where('code', PaymentMethod::CODE_BNI)->firstOrFail();
        $this->actingAs($this->superAdmin, 'web')
            ->put(route('admin.payment-methods.update', $bni), [
                'name' => 'Transfer Bank BNI',
                'bank_name' => 'BNI',
                'account_number' => '1230184464',
                'account_holder' => 'Reno Satriyo Pambudi',
                'sort_order' => 3,
                // is_active omitted -> deactivated
            ])
            ->assertRedirect();

        $this->assertArrayNotHasKey(PaymentMethod::CODE_BNI, app(PaymentService::class)->availableMethods());
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment_method.updated', 'auditable_id' => $bca->id]);
    }

    public function test_branch_isolation_blocks_cross_branch_proof_access(): void
    {
        $pbgOrder = $this->createOrder($this->pbg, $this->variantPbg);
        $this->actingAs($this->customer, 'customer')
            ->post(route('order.payment', $pbgOrder), ['method' => PaymentMethod::CODE_QRIS]);
        $payment = $pbgOrder->payments()->sole();
        $this->post(route('order.proof', $pbgOrder), [
            'payment_id' => $payment->id,
            'proof' => UploadedFile::fake()->image('pbg-proof.png'),
            'sender_name' => 'Budi Pengirim',
            'sender_provider' => 'GoPay',
            'payer_whatsapp' => '081234567890',
        ]);
        $proof = PaymentProof::query()->where('payment_id', $payment->id)->firstOrFail();

        // Admin Purwokerto MUST NOT access Purbalingga payment proof or approve it.
        $this->actingAs($this->purAdmin, 'web')
            ->get(route('admin.payments.proofs.show', [$payment, $proof]))
            ->assertForbidden();

        $this->actingAs($this->purAdmin, 'web')
            ->get(route('admin.payments.proofs.preview', [$payment, $proof]))
            ->assertForbidden();

        $this->actingAs($this->purAdmin, 'web')
            ->post(route('admin.payments.approve', $payment))
            ->assertForbidden();

        // Admin Purbalingga CAN access its own branch proof.
        $this->actingAs($this->pbgAdmin, 'web')
            ->get(route('admin.payments.proofs.show', [$payment, $proof]))
            ->assertOk();

        $this->actingAs($this->pbgAdmin, 'web')
            ->get(route('admin.payments.proofs.preview', [$payment, $proof]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_admin_proof_preview_is_private_authorized_and_shows_complete_metadata(): void
    {
        $order = $this->createOrder($this->pur, $this->variantPur);
        $this->actingAs($this->customer, 'customer')
            ->post(route('order.payment', $order), ['method' => PaymentMethod::CODE_QRIS]);
        $payment = $order->payments()->sole();

        $this->post(route('order.proof', $order), [
            'payment_id' => $payment->id,
            'proof' => UploadedFile::fake()->image('bukti-preview.png', 320, 480),
            'sender_name' => 'Siti Pengirim',
            'sender_provider' => 'DANA',
            'payer_whatsapp' => '+62 812 3456 7890',
            'note' => 'Transfer malam',
        ])->assertSessionHasNoErrors();

        $proof = PaymentProof::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame('local', $proof->storage_disk);
        $this->assertSame('6281234567890', $proof->payer_whatsapp);
        Storage::disk('local')->assertExists($proof->storage_path);
        $this->assertStringStartsWith('payment-proofs/'.$order->id.'/', $proof->storage_path);

        $previewUrl = route('admin.payments.proofs.preview', [$payment, $proof]);
        $downloadUrl = route('admin.payments.proofs.show', [$payment, $proof]);

        $this->actingAs($this->purAdmin, 'web')
            ->get(route('admin.payments.show', $payment))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee($order->recipient_name)
            ->assertSee($this->pur->name)
            ->assertSee('QRIS')
            ->assertSee($payment->provider_reference)
            ->assertSee('bukti-preview.png')
            ->assertSee('Siti Pengirim')
            ->assertSee('DANA')
            ->assertSee('6281234567890')
            ->assertSee('Transfer malam')
            ->assertSee('Menunggu verifikasi')
            ->assertSee('Hubungi via WhatsApp')
            ->assertSee('data-proof-preview="'.e($previewUrl).'"', false)
            ->assertSee('data-payment-proof-lightbox', false)
            ->assertSee('data-proof-zoom="in"', false);

        $this->actingAs($this->purAdmin, 'web')
            ->get(route('admin.payments.index'))
            ->assertOk()
            ->assertSee('payment-proof-thumb', false)
            ->assertSee('data-proof-preview="'.e($previewUrl).'"', false)
            ->assertSee('data-proof-amount="Rp'.number_format((float) $payment->amount, 0, ',', '.').'"', false)
            ->assertSee('data-payment-proof-lightbox', false);

        $preview = $this->actingAs($this->purAdmin, 'web')->get($previewUrl);
        $preview->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Content-Disposition', 'inline; filename="bukti-pembayaran-'.$proof->id.'.png"');
        $this->assertSame(Storage::disk('local')->get($proof->storage_path), $preview->streamedContent());

        $download = $this->actingAs($this->purAdmin, 'web')->get($downloadUrl);
        $download->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));

        // Super Admin can access any branch proof.
        $this->actingAs($this->superAdmin, 'web')->get($previewUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        // Other customer is denied (404), even with the order access token URL.
        $otherCustomer = Customer::create([
            'name' => 'Pelanggan Lain',
            'email' => 'other@example.test',
            'password' => 'StrongPass123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->actingAs($otherCustomer, 'customer')
            ->get(route('order.proof.view', [$order, $proof]))
            ->assertNotFound();
        $this->actingAs($otherCustomer, 'customer')
            ->get(route('order.status', $order))
            ->assertNotFound();

        // Customer owner can still open their own proof through the private route.
        $this->actingAs($this->customer, 'customer')
            ->get(route('order.proof.view', [$order, $proof]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'no-store, private');

        // Missing stored file returns 404, not a broken 200 image.
        Storage::disk('local')->delete($proof->storage_path);
        $this->actingAs($this->purAdmin, 'web')->get($previewUrl)->assertNotFound();
        $this->actingAs($this->purAdmin, 'web')->get($downloadUrl)->assertNotFound();
    }

    public function test_admin_proof_preview_rejects_non_image_mime_rows_and_upload_rejects_invalid_format(): void
    {
        $order = $this->createOrder($this->pur, $this->variantPur);
        $this->actingAs($this->customer, 'customer')
            ->post(route('order.payment', $order), ['method' => PaymentMethod::CODE_BCA]);
        $payment = $order->payments()->sole();

        $this->post(route('order.proof', $order), [
            'payment_id' => $payment->id,
            'proof' => UploadedFile::fake()->create('bukti.html', 12, 'text/html'),
            'sender_name' => 'Budi',
            'sender_provider' => 'BCA',
            'payer_whatsapp' => '6281234567890',
        ])->assertSessionHasErrors('proof');
        $this->assertSame(0, PaymentProof::query()->where('payment_id', $payment->id)->count());

        $this->post(route('order.proof', $order), [
            'payment_id' => $payment->id,
            'proof' => UploadedFile::fake()->image('safe.png', 40, 40),
            'sender_name' => 'Budi',
            'sender_provider' => 'BCA',
            'payer_whatsapp' => '6281234567890',
        ])->assertSessionHasNoErrors();
        $proof = PaymentProof::query()->where('payment_id', $payment->id)->firstOrFail();

        // Tampered database MIME must not be rendered inline.
        $proof->update(['mime_type' => 'text/html']);
        $this->actingAs($this->purAdmin, 'web')
            ->get(route('admin.payments.proofs.preview', [$payment, $proof]))
            ->assertNotFound();
        $this->actingAs($this->purAdmin, 'web')
            ->get(route('admin.payments.proofs.show', [$payment, $proof]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream');
        $this->actingAs($this->customer, 'customer')
            ->get(route('order.proof.view', [$order, $proof]))
            ->assertNotFound();
    }
}
