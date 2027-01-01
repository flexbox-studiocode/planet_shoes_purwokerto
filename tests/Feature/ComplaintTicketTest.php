<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Complaint;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Database-backed customer complaint / support ticket lifecycle:
 * creation, ownership enforcement, private attachments, admin workflow,
 * internal notes hidden from customers, and notification non-blocking.
 */
class ComplaintTicketTest extends TestCase
{
    private function branch(): Branch
    {
        return Branch::query()->firstOrCreate(
            ['slug' => Branch::PURWOKERTO],
            ['code' => 'PUR', 'name' => 'Planet Shoes Purwokerto', 'address' => 'Purwokerto', 'is_active' => true],
        );
    }

    private function customer(string $email = 'pelanggan@example.test', string $name = 'Pelanggan Uji'): Customer
    {
        return Customer::create([
            'name' => $name,
            'email' => $email,
            'password' => 'password',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    private function supportAdmin(): User
    {
        return User::create([
            'name' => 'Admin Layanan',
            'email' => 'admin.layanan@example.test',
            'password' => 'password',
            'role' => User::ROLE_SERVICE,
            'branch_id' => $this->branch()->id,
            'is_active' => true,
        ]);
    }

    private function makeOrder(Customer $customer): Order
    {
        return Order::create([
            'branch_id' => $this->branch()->id,
            'customer_id' => $customer->id,
            'order_number' => 'PS-ORD-'.uniqid(),
            'access_token' => uniqid('token', true),
            'recipient_name' => 'Pelanggan Uji',
            'recipient_phone' => '081200000000',
            'address' => 'Jalan Uji 1',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Baturraden',
            'subtotal' => '500000.00',
            'discount_total' => '0.00',
            'shipping_cost' => '0.00',
            'grand_total' => '500000.00',
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
            'placed_at' => now(),
        ]);
    }

    public function test_customer_can_create_ticket_with_generated_ticket_number(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer, 'customer')
            ->postJson(route('customer.complaints.store'), [
                'category' => 'order_shipping',
                'subject' => 'Pesanan belum dikirim',
                'message' => 'Pesanan saya belum dikirim setelah 3 hari.',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'open');

        $complaint = Complaint::first();
        $this->assertNotNull($complaint);
        $this->assertMatchesRegularExpression('/^PS-CS-\d{8}-\d{5}$/', $complaint->ticket_number);
        $this->assertSame($customer->id, $complaint->customer_id);
    }

    public function test_guest_cannot_create_ticket(): void
    {
        $this->postJson(route('customer.complaints.store'), [
            'category' => 'order_shipping',
            'subject' => 'Tidak login',
            'message' => 'Pesan dari tamu.',
        ])->assertStatus(401);
    }

    public function test_customer_cannot_reference_another_customers_order(): void
    {
        $owner = $this->customer('pemilik@example.test', 'Pemilik');
        $other = $this->customer('lain@example.test', 'Lain');
        $order = $this->makeOrder($owner);

        $this->actingAs($other, 'customer')
            ->postJson(route('customer.complaints.store'), [
                'category' => 'order_shipping',
                'subject' => 'Coba pakai pesanan orang',
                'message' => 'Saya mencoba mereferensikan pesanan milik orang lain.',
                'order_number' => $order->order_number,
            ])
            ->assertStatus(422);

        $this->assertSame(0, Complaint::count());
    }

    public function test_customer_cannot_view_another_customers_ticket(): void
    {
        $owner = $this->customer('pemilik@example.test', 'Pemilik');
        $other = $this->customer('lain@example.test', 'Lain');

        $this->actingAs($owner, 'customer')
            ->postJson(route('customer.complaints.store'), [
                'category' => 'payment',
                'subject' => 'Tiket pemilik',
                'message' => 'ini tiket milik pemilik',
            ])->assertStatus(201);

        $complaint = Complaint::first();

        $this->actingAs($other, 'customer')
            ->getJson(route('customer.complaints.show', $complaint))
            ->assertStatus(404);
    }

    public function test_attachment_is_stored_privately_and_download_requires_owner(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $owner = $this->customer('pemilik@example.test', 'Pemilik');
        $other = $this->customer('lain@example.test', 'Lain');

        $file = UploadedFile::fake()->image('bukti.png', 100, 100);

        $this->actingAs($owner, 'customer')
            ->post(route('customer.complaints.store'), [
                'category' => 'product_size',
                'subject' => 'Bukti produk',
                'message' => 'Ini bukti dari saya.',
                'attachments' => [$file],
            ], ['Accept' => 'application/json'])
            ->assertStatus(201);

        $complaint = Complaint::first();
        $attachment = $complaint->attachments()->first();
        $this->assertNotNull($attachment);

        // Stored on the private disk, never public.
        Storage::disk('local')->assertExists($attachment->stored_path);
        Storage::disk('public')->assertMissing($attachment->stored_path);

        // Other customers get 404.
        $this->actingAs($other, 'customer')
            ->get(route('customer.complaints.attachment', [$complaint, $attachment]))
            ->assertStatus(404);

        // Owner can download.
        $this->actingAs($owner, 'customer')
            ->get(route('customer.complaints.attachment', [$complaint, $attachment]))
            ->assertOk();
    }

    public function test_rejects_unsafe_attachment_mime(): void
    {
        Storage::fake('local');

        $customer = $this->customer();

        $file = UploadedFile::fake()->create('payload.svg', 10, 'image/svg+xml');

        $this->actingAs($customer, 'customer')
            ->postJson(route('customer.complaints.store'), [
                'category' => 'account',
                'subject' => 'Coba lampiran svg',
                'message' => 'Menguji lampiran berbahaya.',
                'attachments' => [$file],
            ])
            ->assertStatus(422);
    }

    public function test_admin_can_reply_and_internal_notes_stay_hidden_from_customer(): void
    {
        $customer = $this->customer();
        $admin = $this->supportAdmin();

        $this->actingAs($customer, 'customer')
            ->postJson(route('customer.complaints.store'), [
                'category' => 'payment',
                'subject' => 'Pembayaran belum masuk',
                'message' => 'Pembayaran saya belum terverifikasi.',
            ])->assertStatus(201);

        $complaint = Complaint::first();

        $this->actingAs($admin, 'web')
            ->post(route('admin.complaints.reply', $complaint), [
                'message' => 'Kami cek dulu ke bagian keuangan.',
                'is_internal_note' => 1,
            ])->assertRedirect();

        $this->actingAs($admin, 'web')
            ->post(route('admin.complaints.reply', $complaint), [
                'message' => 'Pembayaran Anda sudah kami verifikasi.',
            ])->assertRedirect();

        // Customer view must not include internal notes.
        $response = $this->actingAs($customer, 'customer')
            ->getJson(route('customer.complaints.show', $complaint))
            ->assertOk();

        $messages = collect($response->json('data.messages', []))->pluck('message');
        $this->assertTrue($messages->contains('Pembayaran Anda sudah kami verifikasi.'));
        $this->assertFalse($messages->contains('Kami cek dulu ke bagian keuangan.'));
    }

    public function test_admin_can_update_status_priority_and_assignee(): void
    {
        $customer = $this->customer();
        $admin = $this->supportAdmin();

        $this->actingAs($customer, 'customer')
            ->postJson(route('customer.complaints.store'), [
                'category' => 'other',
                'subject' => 'Perlu bantuan',
                'message' => 'Butuh bantuan untuk masalah ini.',
            ])->assertStatus(201);

        $complaint = Complaint::first();

        $this->actingAs($admin, 'web')
            ->post(route('admin.complaints.update', $complaint), [
                'status' => 'in_progress',
                'priority' => 'high',
                'assigned_to' => $admin->id,
            ])->assertRedirect();

        $complaint->refresh();
        $this->assertSame('in_progress', $complaint->status);
        $this->assertSame('high', $complaint->priority);
        $this->assertSame($admin->id, $complaint->assigned_to);
    }

    public function test_customer_cannot_reply_after_ticket_is_closed(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer, 'customer')
            ->postJson(route('customer.complaints.store'), [
                'category' => 'other',
                'subject' => 'Tiket akan ditutup',
                'message' => 'Ini tiket yang akan segera ditutup.',
            ])->assertStatus(201);

        $complaint = Complaint::first();
        $complaint->update(['status' => 'closed', 'closed_at' => now()]);

        $this->actingAs($customer, 'customer')
            ->postJson(route('customer.complaints.reply', $complaint), ['message' => 'Balasan setelah ditutup'])
            ->assertStatus(422);
    }

    public function test_admin_list_supports_search_filter_and_pagination(): void
    {
        $admin = $this->supportAdmin();
        $customer = $this->customer();

        $this->actingAs($customer, 'customer')
            ->postJson(route('customer.complaints.store'), [
                'category' => 'payment',
                'subject' => 'Pembayaran unik XYZ',
                'message' => 'Pesan tentang pembayaran unik.',
            ])->assertStatus(201);

        $this->actingAs($admin, 'web')
            ->get(route('admin.complaints.index', ['q' => 'XYZ']))
            ->assertOk()
            ->assertSee('Pembayaran unik XYZ');

        $this->actingAs($admin, 'web')
            ->get(route('admin.complaints.index', ['status' => 'open']))
            ->assertOk();
    }

    public function test_customer_can_create_refund_return_ticket(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer, 'customer')
            ->postJson(route('customer.complaints.store'), [
                'category' => 'refund_return',
                'subject' => 'Pengajuan refund pesanan',
                'message' => 'Ukuran tidak sesuai dan ingin mengajukan refund manual.',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.category', 'refund_return');
    }

    public function test_whatsapp_reply_url_normalizes_indonesian_phone_and_handles_missing_phone(): void
    {
        $customer = $this->customer();
        $order = $this->makeOrder($customer);

        $complaintWithOrder = Complaint::create([
            'branch_id' => $order->branch_id,
            'ticket_number' => 'PS-CS-20261228-00001',
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'category' => 'refund_return',
            'subject' => 'Refund ukuran',
            'message' => 'Mohon bantuan refund.',
            'status' => 'open',
            'priority' => 'normal',
        ]);

        $waUrl = $complaintWithOrder->customerWhatsAppUrl();
        $this->assertNotNull($waUrl);
        $this->assertStringStartsWith('https://wa.me/6281200000000?text=', $waUrl);
        $this->assertStringContainsString('PS-CS-20261228-00001', rawurldecode($waUrl));

        $admin = $this->supportAdmin();
        $this->actingAs($admin, 'web')
            ->get(route('admin.complaints.editor', $complaintWithOrder))
            ->assertOk()
            ->assertSee('Balas via WhatsApp')
            ->assertSee('https://wa.me/6281200000000', false);

        $complaintWithoutPhone = Complaint::create([
            'branch_id' => $this->branch()->id,
            'ticket_number' => 'PS-CS-20261228-00002',
            'customer_id' => $customer->id,
            'order_id' => null,
            'category' => 'other',
            'subject' => 'Tanpa nomor',
            'message' => 'Tidak ada nomor telepon.',
            'status' => 'open',
            'priority' => 'normal',
        ]);

        $this->assertNull($complaintWithoutPhone->customerWhatsAppUrl());
    }

    public function test_admin_index_shows_branch_scoped_summary_stats_badges_whatsapp_and_action_columns(): void
    {
        $customer = $this->customer();
        $order = $this->makeOrder($customer);
        $admin = $this->supportAdmin();

        $purbalingga = Branch::create([
            'code' => 'PBG',
            'slug' => Branch::PURBALINGGA,
            'name' => 'Planet Shoes Purbalingga',
            'address' => 'Purbalingga',
            'is_active' => true,
        ]);

        $base = [
            'customer_id' => $customer->id,
            'category' => 'payment',
            'subject' => 'Subjek pengaduan',
            'message' => 'Pesan pengaduan awal.',
        ];

        Complaint::create($base + [
            'branch_id' => $order->branch_id,
            'ticket_number' => 'PS-CS-20270102-00001',
            'order_id' => $order->id,
            'status' => 'open',
            'priority' => 'low',
        ]);
        Complaint::create($base + [
            'branch_id' => $order->branch_id,
            'ticket_number' => 'PS-CS-20270102-00002',
            'status' => 'in_progress',
            'priority' => 'normal',
        ]);
        Complaint::create($base + [
            'branch_id' => $order->branch_id,
            'ticket_number' => 'PS-CS-20270102-00003',
            'status' => 'waiting_customer',
            'priority' => 'high',
        ]);
        Complaint::create($base + [
            'branch_id' => $order->branch_id,
            'ticket_number' => 'PS-CS-20270102-00004',
            'status' => 'resolved',
            'priority' => 'urgent',
        ]);
        // Other branch row must never leak into list or stats.
        Complaint::create($base + [
            'branch_id' => $purbalingga->id,
            'ticket_number' => 'PS-CS-20270102-00099',
            'status' => 'open',
            'priority' => 'urgent',
        ]);

        $response = $this->actingAs($admin, 'web')
            ->get(route('admin.complaints.index'))
            ->assertOk()
            ->assertSee('Ringkasan pengaduan')
            ->assertSee('PS-CS-20270102-00001')
            ->assertSee('PS-CS-20270102-00004')
            ->assertDontSee('PS-CS-20270102-00099')
            ->assertSee('081200000000')
            ->assertSee('Chat WhatsApp')
            ->assertSee('admin-badge red', false)
            ->assertSee('admin-badge blue', false)
            ->assertSee('admin-badge orange', false)
            ->assertSee('admin-badge green', false)
            ->assertSee('admin-badge grey', false)
            ->assertSee('WhatsApp')
            ->assertSee('Aksi');

        $stats = $response->viewData('stats');
        $this->assertSame(4, $stats['total']);
        $this->assertSame(1, $stats['open']);
        $this->assertSame(1, $stats['in_progress']);
        $this->assertSame(1, $stats['waiting_customer']);
        $this->assertSame(1, $stats['resolved']);
        $this->assertSame(1, $stats['urgent']);

        // Searching another branch's ticket returns no rows.
        $otherBranchSearch = $this->actingAs($admin, 'web')
            ->get(route('admin.complaints.index', ['q' => 'PS-CS-20270102-00099']))
            ->assertOk();
        $this->assertSame(0, $otherBranchSearch->viewData('complaints')->total());
    }

    public function test_admin_detail_has_structured_conversation_management_sidebar_and_branch_isolation(): void
    {
        $customer = $this->customer();
        $order = $this->makeOrder($customer);
        $admin = $this->supportAdmin();

        $complaint = Complaint::create([
            'branch_id' => $order->branch_id,
            'ticket_number' => 'PS-CS-20270102-00050',
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'category' => 'order_shipping',
            'subject' => 'Paket belum sampai',
            'message' => 'Paket saya belum sampai.',
            'status' => 'in_progress',
            'priority' => 'high',
        ]);

        $complaint->messages()->create([
            'sender_type' => 'customer',
            'sender_id' => $customer->id,
            'message' => 'Paket saya belum sampai.',
            'is_internal_note' => false,
        ]);
        $complaint->messages()->create([
            'sender_type' => 'admin',
            'sender_id' => $admin->id,
            'message' => 'RAHASIA: cek ulang ke gudang.',
            'is_internal_note' => true,
        ]);

        $detail = $this->actingAs($admin, 'web')
            ->get(route('admin.complaints.editor', $complaint))
            ->assertOk()
            ->assertSee('Informasi Pelanggan')
            ->assertSee('Percakapan')
            ->assertSee('Pengelolaan Tiket')
            ->assertSee('Paket saya belum sampai.')
            ->assertSee('RAHASIA: cek ulang ke gudang.')
            ->assertSee('Catatan internal')
            ->assertSee('Hubungi via WhatsApp')
            ->assertSee('Balas via WhatsApp')
            ->assertSee('https://wa.me/6281200000000', false)
            ->assertSee('admin-badge blue', false)
            ->assertSee('admin-badge orange', false);

        $this->assertStringNotContainsString('style="background:#15803d', $detail->getContent());

        // Customers must never receive internal notes, including via direct ticket fetch.
        $customerResponse = $this->actingAs($customer, 'customer')
            ->getJson(route('customer.complaints.show', $complaint))
            ->assertOk();
        $messages = collect($customerResponse->json('data.messages', []))->pluck('message');
        $this->assertTrue($messages->contains('Paket saya belum sampai.'));
        $this->assertFalse($messages->contains('RAHASIA: cek ulang ke gudang.'));

        // Another branch admin cannot open the ticket editor or post updates.
        $purbalingga = Branch::create([
            'code' => 'PBG',
            'slug' => Branch::PURBALINGGA,
            'name' => 'Planet Shoes Purbalingga',
            'address' => 'Purbalingga',
            'is_active' => true,
        ]);
        $otherAdmin = User::create([
            'name' => 'Admin Purbalingga',
            'email' => 'admin.pbg@example.test',
            'password' => 'password',
            'role' => User::ROLE_SERVICE,
            'branch_id' => $purbalingga->id,
            'is_active' => true,
        ]);

        $this->actingAs($otherAdmin, 'web')
            ->get(route('admin.complaints.editor', $complaint))
            ->assertForbidden();
        $this->actingAs($otherAdmin, 'web')
            ->post(route('admin.complaints.update', $complaint), [
                'status' => 'resolved',
                'priority' => 'low',
            ])->assertForbidden();
        $this->actingAs($otherAdmin, 'web')
            ->post(route('admin.complaints.reply', $complaint), [
                'message' => 'Percobaan lintas cabang',
            ])->assertForbidden();
    }
}
