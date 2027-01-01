<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Models\Branch;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\PaymentProof;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\User;
use App\Services\Branch\BranchContext;
use App\Services\Cart\CartService;
use App\Services\Checkout\CheckoutService;
use App\Services\Inventory\InventoryService;
use App\Services\Shipping\ShippingAddress;
use App\Services\Shipping\ShippingService;
use App\Support\Money;
use App\Support\StatusPresentation;
use App\Support\WhatsAppNumber;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PlanetShoesRevisionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $pur;

    private Branch $pbg;

    private Customer $customer;

    private User $admin;

    private User $pbgAdmin;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->pur = Branch::query()->firstOrCreate(
            ['slug' => Branch::PURWOKERTO],
            [
                'code' => 'PUR',
                'name' => 'Planet Shoes Purwokerto',
                'address' => 'Glempang, Purwokerto Lor',
                'is_active' => true,
            ],
        );

        $this->pbg = Branch::query()->firstOrCreate(
            ['slug' => Branch::PURBALINGGA],
            [
                'code' => 'PBG',
                'name' => 'Planet Shoes Purbalingga',
                'address' => 'Jl. Jend. Sudirman No.162, Purbalingga',
                'is_active' => true,
            ],
        );

        $this->customer = Customer::create([
            'name' => 'Pembeli QA',
            'email' => 'qa-pembeli@example.test',
            'password' => 'StrongPass123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->admin = User::create([
            'name' => 'Admin QA PUR',
            'email' => 'qa-admin-pur@example.test',
            'password' => 'StrongPass123!',
            'role' => User::ROLE_ADMIN,
            'branch_id' => $this->pur->id,
            'is_active' => true,
        ]);

        $this->pbgAdmin = User::create([
            'name' => 'Admin QA PBG',
            'email' => 'qa-admin-pbg@example.test',
            'password' => 'StrongPass123!',
            'role' => User::ROLE_ADMIN,
            'branch_id' => $this->pbg->id,
            'is_active' => true,
        ]);

        $category = Category::create(['name' => 'Sepatu QA', 'slug' => 'sepatu-qa', 'is_active' => true]);
        $product = Product::create([
            'branch_id' => $this->pur->id,
            'category_id' => $category->id,
            'name' => 'Sepatu QA',
            'slug' => 'sepatu-qa-product',
            'status' => 'active',
        ]);
        $this->variant = ProductVariant::create([
            'branch_id' => $this->pur->id,
            'product_id' => $product->id,
            'sku' => 'QA-42',
            'size' => '42',
            'color' => 'Hitam',
            'price' => '500000.00',
            'weight_grams' => 800,
            'is_active' => true,
        ]);
        app(InventoryService::class)->adjust($this->variant, 10, InventoryMovementType::InitialStock);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function voucher(array $overrides = []): Promotion
    {
        return Promotion::create(array_merge([
            'branch_id' => $this->pur->id,
            'code' => 'QA'.strtoupper(bin2hex(random_bytes(3))),
            'name' => 'Voucher QA',
            'type' => 'fixed',
            'value' => 25000,
            'minimum_purchase' => 0,
            'is_active' => true,
        ], $overrides));
    }

    private function prepareQuoteCartWithCustomer(): void
    {
        $cart = Cart::create([
            'customer_id' => $this->customer->id,
            'branch_id' => $this->pur->id,
            'token' => 'qa-quote-cart',
            'expires_at' => now()->addDay(),
        ]);
        CartItem::create([
            'cart_id' => $cart->id,
            'product_variant_id' => $this->variant->id,
            'quantity' => 2,
        ]);

        $this->actingAs($this->customer, 'customer');
        $this->withSession([BranchContext::SESSION_KEY => $this->pur->slug]);
    }

    private function createOrderForPayment(): Order
    {
        $this->seed(PaymentMethodSeeder::class);
        $this->seedCheckoutRegions();

        $this->actingAs($this->customer, 'customer');
        $session = app('session.store');
        $session->put(BranchContext::SESSION_KEY, $this->pur->slug);
        $request = request();
        $request->setLaravelSession($session);
        app(BranchContext::class)->set($request, $this->pur);

        $cartService = app(CartService::class);
        $cartService->add($this->variant->fresh(['product.category', 'inventory']), 1, $this->pur);
        $cart = $cartService->current(branch: $this->pur);

        $address = new ShippingAddress('Jawa Tengah', 'Banyumas', 'Purwokerto Timur', '53114', 'Jl. QA 1');
        $rates = app(ShippingService::class)->rates($address, $cart);

        return app(CheckoutService::class)->placeOrder([
            'recipient_name' => 'Pembeli QA',
            'recipient_phone' => '081234567890',
            'address' => 'Jl. QA 1',
            'province' => 'Jawa Tengah',
            'city' => 'Banyumas',
            'district' => 'Purwokerto Timur',
            'village' => 'Purwokerto Lor',
            'postal_code' => '53114',
            'shipping_service' => $rates[0]['service'],
            'terms' => true,
        ]);
    }

    private function uploadProof(Order $order, array $overrides = [])
    {
        $payment = $order->payments()->sole();

        return $this->actingAs($this->customer, 'customer')
            ->post(route('order.proof', $order), array_merge([
                'payment_id' => $payment->id,
                'proof' => UploadedFile::fake()->image('bukti-qa.png', 320, 480),
                'sender_name' => 'Siti Pengirim',
                'sender_provider' => 'DANA',
                'payer_whatsapp' => '081234567890',
            ], $overrides));
    }

    public function test_admin_voucher_rupiah_inputs_and_date_only_range_are_normalized_and_validated(): void
    {
        $this->actingAs($this->admin, 'web');

        $this->post(route('admin.promotions.store'), [
            'code' => 'hemat25',
            'name' => 'Hemat 25 ribu',
            'type' => 'fixed',
            'value' => 'Rp25.000',
            'minimum_purchase' => '150.000',
            'starts_at' => '02/01/2027',
            'ends_at' => '10/01/2027',
            'usage_limit' => 5,
            'is_active' => '1',
        ])->assertRedirect(route('admin.promotions.index'))->assertSessionHasNoErrors();

        $promotion = Promotion::query()->where('code', 'HEMAT25')->sole();
        $this->assertSame($this->pur->id, (int) $promotion->branch_id);
        $this->assertSame('25000.00', (string) $promotion->value);
        $this->assertSame('150000.00', (string) $promotion->minimum_purchase);
        $this->assertSame('2027-01-02 00:00:00', $promotion->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-10 23:59:59', $promotion->ends_at->format('Y-m-d H:i:s'));

        // Percent vouchers submit a bare percentage, never rupiah grouping.
        $this->post(route('admin.promotions.store'), [
            'code' => 'persen15',
            'name' => 'Diskon 15 persen',
            'type' => 'percent',
            'value' => '15%',
            'minimum_purchase' => '0',
            'starts_at' => '02/01/2027',
            'ends_at' => '',
            'is_active' => '1',
        ])->assertRedirect(route('admin.promotions.index'))->assertSessionHasNoErrors();

        $percent = Promotion::query()->where('code', 'PERSEN15')->sole();
        $this->assertSame('15.00', (string) $percent->value);
        $this->assertNull($percent->ends_at);

        // End date must be on or after the start date.
        $this->post(route('admin.promotions.store'), [
            'code' => 'BACKWARDS',
            'name' => 'Tanggal terbalik',
            'type' => 'fixed',
            'value' => '10.000',
            'minimum_purchase' => '0',
            'starts_at' => '10/01/2027',
            'ends_at' => '02/01/2027',
            'is_active' => '1',
        ])->assertSessionHasErrors('ends_at');
        $this->assertDatabaseMissing('promotions', ['code' => 'BACKWARDS']);

        // Invalid calendar dates never get stored.
        $this->post(route('admin.promotions.store'), [
            'code' => 'BADDATE',
            'name' => 'Tanggal tidak ada',
            'type' => 'fixed',
            'value' => '10.000',
            'minimum_purchase' => '0',
            'starts_at' => '31/02/2027',
            'ends_at' => '01/03/2027',
            'is_active' => '1',
        ])->assertSessionHasErrors('starts_at');
        $this->assertDatabaseMissing('promotions', ['code' => 'BADDATE']);
    }

    public function test_legacy_voucher_rows_keep_their_datetime_values_and_display_date_only_in_admin(): void
    {
        $legacy = Promotion::create([
            'branch_id' => $this->pur->id,
            'code' => 'LEGACY22',
            'name' => 'Voucher lama',
            'type' => 'fixed',
            'value' => 22000,
            'minimum_purchase' => 0,
            'starts_at' => Carbon::parse('2026-12-01 08:30:00', 'Asia/Jakarta'),
            'ends_at' => Carbon::parse('2027-01-15 17:00:00', 'Asia/Jakarta'),
            'is_active' => true,
        ]);

        $this->actingAs($this->admin, 'web')
            ->get(route('admin.promotions.edit', $legacy))
            ->assertOk()
            ->assertSee('01/12/2026')
            ->assertSee('15/01/2027')
            ->assertSee('data-admin-date-picker', false)
            ->assertDontSee('type="date"', false);

        $legacy->refresh();
        $this->assertSame('2026-12-01 08:30:00', $legacy->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-15 17:00:00', $legacy->ends_at->format('Y-m-d H:i:s'));
        $this->assertSame('22000.00', (string) $legacy->value);
    }

    public function test_checkout_voucher_quote_is_server_authoritative_and_returns_specific_failures_without_consuming_usage(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-02 10:00:00', 'Asia/Jakarta'));
        $this->prepareQuoteCartWithCustomer();
        $this->withSession([
            BranchContext::SESSION_KEY => $this->pur->slug,
            'checkout_rates' => [
                ['service' => 'reguler-qa', 'cost_cents' => 1500000, 'label' => 'Reguler QA'],
            ],
        ]);

        $fixed = $this->voucher([
            'code' => 'HEMAT25',
            'type' => 'fixed',
            'value' => 25000,
            'minimum_purchase' => 150000,
            'usage_limit' => 2,
            'used_count' => 0,
            'starts_at' => Carbon::parse('2027-01-01 00:00:00', 'Asia/Jakarta'),
            'ends_at' => Carbon::parse('2027-01-31 23:59:59', 'Asia/Jakarta'),
        ]);

        $response = $this->postJson(route('checkout.promotion-quote'), [
            'code' => ' HEMAT25 ',
            'shipping_service' => 'reguler-qa',
        ])->assertOk();

        $this->assertSame('Voucher berhasil digunakan.', $response->json('message'));
        $this->assertSame('HEMAT25', $response->json('code'));
        $this->assertSame('fixed', $response->json('type'));
        $this->assertSame('Nominal', $response->json('type_label'));
        $this->assertSame('Rp 25.000', $response->json('value_label'));
        $this->assertSame('Rp 150.000', $response->json('minimum_purchase_label'));
        $this->assertSame(2500000, $response->json('discount_cents'));
        $this->assertSame('−Rp 25.000', $response->json('discount_label'));
        $this->assertSame(1500000, $response->json('shipping_cents'));
        $this->assertSame(99000000, $response->json('final_total_cents'));
        $this->assertSame('Rp 990.000', $response->json('final_total_label'));

        // Quoting never consumes quota or writes usage history.
        $this->assertSame(0, $fixed->fresh()->used_count);
        $this->assertDatabaseCount('promotion_usages', 0);

        // Percent voucher math is applied server-side; value 15 means 15%.
        $percent = $this->voucher([
            'code' => 'PCT10',
            'type' => 'percent',
            'value' => 10,
        ]);
        $percentResponse = $this->postJson(route('checkout.promotion-quote'), ['code' => 'pct10'])->assertOk();
        $this->assertSame('PCT10', $percentResponse->json('code'));
        $this->assertSame('Persentase', $percentResponse->json('type_label'));
        $this->assertSame('10%', $percentResponse->json('value_label'));
        $this->assertSame(10000000, $percentResponse->json('discount_cents'));
        $this->assertSame(0, $percent->fresh()->used_count);

        $this->voucher(['code' => 'INACTIVE', 'is_active' => false]);
        $this->voucher(['code' => 'OTHERBR', 'branch_id' => $this->pbg->id]);
        $this->voucher(['code' => 'FUTURE', 'starts_at' => Carbon::parse('2027-01-03 00:00:00', 'Asia/Jakarta')]);
        $this->voucher(['code' => 'PAST', 'ends_at' => Carbon::parse('2027-01-01 23:59:59', 'Asia/Jakarta')]);
        $this->voucher(['code' => 'HABIS', 'usage_limit' => 1, 'used_count' => 1]);
        $this->voucher(['code' => 'MINIMUM', 'minimum_purchase' => 2000000]);

        $failures = [
            'NOPE' => 'Kode voucher tidak ditemukan.',
            'INACTIVE' => 'Voucher ini sedang tidak aktif.',
            'OTHERBR' => 'Voucher ini hanya berlaku di cabang lain atau produk tertentu.',
            'FUTURE' => 'Voucher ini belum mulai berlaku.',
            'PAST' => 'Voucher ini sudah kedaluwarsa.',
            'HABIS' => 'Kuota voucher sudah habis.',
            'MINIMUM' => 'Minimum belanja untuk voucher ini adalah Rp 2.000.000.',
        ];

        foreach ($failures as $code => $message) {
            $this->postJson(route('checkout.promotion-quote'), ['code' => $code])
                ->assertStatus(422)
                ->assertJsonPath('message', $message);
        }

        $this->assertDatabaseCount('promotion_usages', 0);
        $this->assertSame(1, Promotion::query()->where('code', 'HABIS')->value('used_count'));
    }

    public function test_voucher_end_date_is_valid_through_end_of_day_asia_jakarta(): void
    {
        $this->prepareQuoteCartWithCustomer();

        $this->voucher([
            'code' => 'ENDOFDAY',
            'starts_at' => Carbon::parse('2027-01-02 00:00:00', 'Asia/Jakarta'),
            'ends_at' => Carbon::parse('2027-01-10 23:59:59', 'Asia/Jakarta'),
        ]);

        Carbon::setTestNow(Carbon::parse('2027-01-02 00:00:00', 'Asia/Jakarta'));
        $this->postJson(route('checkout.promotion-quote'), ['code' => 'ENDOFDAY'])
            ->assertOk()
            ->assertJsonPath('code', 'ENDOFDAY');

        Carbon::setTestNow(Carbon::parse('2027-01-10 23:59:58', 'Asia/Jakarta'));
        $this->postJson(route('checkout.promotion-quote'), ['code' => 'ENDOFDAY'])
            ->assertOk()
            ->assertJsonPath('code', 'ENDOFDAY');

        Carbon::setTestNow(Carbon::parse('2027-01-11 00:00:01', 'Asia/Jakarta'));
        $this->postJson(route('checkout.promotion-quote'), ['code' => 'ENDOFDAY'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Voucher ini sudah kedaluwarsa.');
    }

    public function test_payer_whatsapp_is_required_normalized_prefilled_and_snapshotted_on_proof(): void
    {
        $order = $this->createOrderForPayment();

        $this->actingAs($this->customer, 'customer')
            ->post(route('order.payment', $order), ['method' => PaymentMethod::CODE_QRIS])
            ->assertRedirect(route('order.status', $order));

        // Field contract + prefill from the customer's phone number.
        $this->actingAs($this->customer, 'customer')
            ->get(route('order.status', $order))
            ->assertOk()
            ->assertSee('Nomor WhatsApp pembayar (wajib)')
            ->assertSee('placeholder="Contoh: 6281234567890"', false)
            ->assertSee('Gunakan nomor WhatsApp aktif agar admin dapat menghubungi kamu jika memerlukan konfirmasi pembayaran.')
            ->assertSee('value="6281234567890"', false)
            ->assertSee('name="payer_whatsapp"', false);

        $this->uploadProof($order, ['payer_whatsapp' => ''])
            ->assertSessionHasErrors(['payer_whatsapp']);
        $this->assertDatabaseCount('payment_proofs', 0);

        $this->uploadProof($order, ['payer_whatsapp' => '12345'])
            ->assertSessionHasErrors(['payer_whatsapp' => 'Nomor WhatsApp tidak valid. Gunakan format Indonesia, contoh 6281234567890.']);
        $this->assertDatabaseCount('payment_proofs', 0);

        $this->uploadProof($order, ['payer_whatsapp' => '0812-3456-7890'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $payment = $order->payments()->sole();
        $proof1 = PaymentProof::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame('6281234567890', $proof1->payer_whatsapp);
        $this->assertSame('local', $proof1->storage_disk);
        Storage::disk('local')->assertExists($proof1->storage_path);

        // A newer proof keeps its own WhatsApp number; older history is untouched.
        $this->uploadProof($order, [
            'proof' => UploadedFile::fake()->image('bukti-qa-2.png', 320, 480),
            'sender_name' => 'Budi Kedua',
            'sender_provider' => 'BCA',
            'payer_whatsapp' => '+62 857 1111 2222',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $proof2 = PaymentProof::query()
            ->where('payment_id', $payment->id)
            ->where('id', '!=', $proof1->id)
            ->sole();
        $this->assertSame('6285711112222', $proof2->payer_whatsapp);
        $this->assertSame('6281234567890', $proof1->fresh()->payer_whatsapp);
        $this->assertSame('Siti Pengirim', $proof1->fresh()->sender_name);
        Storage::disk('local')->assertExists($proof1->storage_path);
        Storage::disk('local')->assertExists($proof2->storage_path);

        // Admin WhatsApp link is manual click-to-chat and includes order/payment references.
        $show = $this->actingAs($this->admin, 'web')
            ->get(route('admin.payments.show', $payment))
            ->assertOk()
            ->assertSee('Hubungi via WhatsApp')
            ->assertSee('6281234567890')
            ->assertSee('target="_blank"', false)
            ->assertSee('rel="noopener noreferrer"', false);

        $html = html_entity_decode($show->getContent(), ENT_QUOTES);
        $this->assertMatchesRegularExpression('/https:\/\/wa\.me\/6281234567890\?text=([^"]+)/', $html);
        preg_match('/https:\/\/wa\.me\/6281234567890\?text=([^"]+)/', $html, $matches);
        $message = rawurldecode($matches[1]);
        $this->assertStringContainsString($order->order_number, $message);
        $this->assertStringContainsString((string) $payment->provider_reference, $message);

        $this->actingAs($this->admin, 'web')
            ->get(route('admin.payments.index'))
            ->assertOk()
            ->assertSee('Hubungi via WhatsApp')
            ->assertSee('https://wa.me/6281234567890?text=', false);
    }

    public function test_whatsapp_number_normalization_rejects_invalid_indonesian_numbers(): void
    {
        $this->assertSame('6281234567890', WhatsAppNumber::normalizeIndonesian('0812-3456-7890'));
        $this->assertSame('6281234567890', WhatsAppNumber::normalizeIndonesian('+62 812 3456 7890'));
        $this->assertSame('6281234567890', WhatsAppNumber::normalizeIndonesian('81234567890'));
        $this->assertSame('6281234567890', WhatsAppNumber::normalizeIndonesian('6281234567890'));
        $this->assertNull(WhatsAppNumber::normalizeIndonesian('12345'));
        $this->assertNull(WhatsAppNumber::normalizeIndonesian('0212345678'));
        $this->assertNull(WhatsAppNumber::normalizeIndonesian(''));
        $this->assertNull(WhatsAppNumber::link('not-a-number', 'Halo'));
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', WhatsAppNumber::link('081234567890', 'Halo') ?? '');
    }

    public function test_tampered_stored_proof_bytes_are_never_rendered_inline_or_with_image_mime(): void
    {
        $order = $this->createOrderForPayment();
        $this->actingAs($this->customer, 'customer')
            ->post(route('order.payment', $order), ['method' => PaymentMethod::CODE_BCA]);
        $this->uploadProof($order)->assertSessionHasNoErrors();

        $payment = $order->payments()->sole();
        $proof = PaymentProof::query()->where('payment_id', $payment->id)->firstOrFail();

        // Valid stored image is previewable for the owning branch admin.
        $this->actingAs($this->admin, 'web')
            ->get(route('admin.payments.proofs.preview', [$payment, $proof]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        // Simulate tampering with the stored bytes while the database MIME stays image/png.
        Storage::disk('local')->put($proof->storage_path, '<!doctype html><script>alert(1)</script>');
        $proof->update(['mime_type' => 'image/png']);

        $this->actingAs($this->admin, 'web')
            ->get(route('admin.payments.proofs.preview', [$payment, $proof]))
            ->assertNotFound();

        $this->actingAs($this->admin, 'web')
            ->get(route('admin.payments.proofs.show', [$payment, $proof]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($this->customer, 'customer')
            ->get(route('order.proof.view', [$order, $proof]))
            ->assertNotFound();

        // Other branch admin remains denied.
        $this->actingAs($this->pbgAdmin, 'web')
            ->get(route('admin.payments.proofs.preview', [$payment, $proof]))
            ->assertForbidden();
    }

    public function test_rupiah_helpers_and_shipment_complaint_badge_tone_mapping(): void
    {
        $this->assertSame('Rp25.000', Money::rupiahFromAmount('25000.00'));
        $this->assertSame('150.000', Money::rupiahInputValue('150000.00'));
        $this->assertSame('25000', Money::parseRupiahInput('Rp25.000'));
        $this->assertSame('150000', Money::parseRupiahInput('150.000'));
        $this->assertNull(Money::parseRupiahInput(''));

        $this->assertSame('admin-badge orange', StatusPresentation::adminShipmentBadge('waiting'));
        $this->assertSame('admin-badge blue', StatusPresentation::adminShipmentBadge('processing'));
        $this->assertSame('admin-badge purple', StatusPresentation::adminShipmentBadge('shipping'));
        $this->assertSame('admin-badge green', StatusPresentation::adminShipmentBadge('success'));
        $this->assertSame('admin-badge red', StatusPresentation::adminShipmentBadge('failed'));
        $this->assertSame('admin-badge grey', StatusPresentation::adminShipmentBadge('cancelled'));

        $this->assertSame('admin-badge red', StatusPresentation::adminComplaintStatusBadge('open'));
        $this->assertSame('admin-badge blue', StatusPresentation::adminComplaintStatusBadge('in_progress'));
        $this->assertSame('admin-badge orange', StatusPresentation::adminComplaintStatusBadge('waiting_customer'));
        $this->assertSame('admin-badge green', StatusPresentation::adminComplaintStatusBadge('resolved'));
        $this->assertSame('admin-badge grey', StatusPresentation::adminComplaintStatusBadge('closed'));

        $this->assertSame('admin-badge grey', StatusPresentation::adminComplaintPriorityBadge('low'));
        $this->assertSame('admin-badge blue', StatusPresentation::adminComplaintPriorityBadge('normal'));
        $this->assertSame('admin-badge orange', StatusPresentation::adminComplaintPriorityBadge('high'));
        $this->assertSame('admin-badge red', StatusPresentation::adminComplaintPriorityBadge('urgent'));
    }
}
