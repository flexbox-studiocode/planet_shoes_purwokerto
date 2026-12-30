<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MembershipApplication;
use App\Models\User;
use App\Services\Member\MembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MembershipRegistrationFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_membership_page_renders_official_rp15000_3year_copy_and_all_fields(): void
    {
        $customer = $this->makeCustomer('member-copy@uji.test');

        $this->actingAs($customer, 'customer')
            ->get(route('customer.profile'))
            ->assertOk()
            ->assertSee('PENDAFTARAN MEMBERSHIP PLANET SHOES PURWOKERTO')
            ->assertSee('Kumpulkan Poin')
            ->assertSee('Promo & Diskon Eksklusif')
            ->assertSee('Lebih Banyak Keuntungan')
            ->assertSee('HANYA RP 15.000')
            ->assertSee('Berlaku 3 Tahun')
            ->assertSee('yuk Bronets!')
            ->assertSee('LAKI LAKI')
            ->assertSee('PEREMPUAN')
            ->assertSee('Tanggal Lahir')
            ->assertSee('Provinsi')
            ->assertSee('Kabupaten')
            ->assertSee('Kecamatan')
            ->assertSee('Kode Pos')
            ->assertSee('Bukti Pembayaran Rp 15.000')
            ->assertSee('qris-planet-shoes.png')
            ->assertSee('PLANET SHOES')
            ->assertSee('ID1023269523933')
            ->assertSee('Unduh QRIS')
            ->assertSee('Salin Nominal')
            ->assertSee('1. Data &amp; Alamat', false)
            ->assertSee('2. Bayar QRIS')
            ->assertSee('3. Upload &amp; Kirim', false);
    }

    public function test_validation_rejects_missing_required_fields_invalid_proof_and_oversized_file(): void
    {
        Storage::fake('local');
        $customer = $this->makeCustomer('member-val@uji.test');

        // Empty submission requires all mandatory Google Form fields
        $this->actingAs($customer, 'customer')
            ->post(route('customer.profile.member.register'), [])
            ->assertRedirect(route('customer.profile').'#member')
            ->assertSessionHasErrors([
                'full_name',
                'gender',
                'birth_date',
                'applicant_email',
                'applicant_phone',
                'province',
                'regency',
                'district',
                'address',
                'payment_proof',
                'terms',
            ]);

        // Non-image payment proof rejected
        $this->actingAs($customer, 'customer')
            ->post(route('customer.profile.member.register'), $this->validPayload([
                'payment_proof' => UploadedFile::fake()->create('fake.pdf', 100, 'application/pdf'),
            ]))
            ->assertRedirect(route('customer.profile').'#member')
            ->assertSessionHasErrors('payment_proof');

        // Oversized (>10 MB) payment proof rejected
        $this->actingAs($customer, 'customer')
            ->post(route('customer.profile.member.register'), $this->validPayload([
                'payment_proof' => UploadedFile::fake()->image('huge.jpg')->size(10500),
            ]))
            ->assertRedirect(route('customer.profile').'#member')
            ->assertSessionHasErrors('payment_proof');

        // Future birth date rejected
        $this->actingAs($customer, 'customer')
            ->post(route('customer.profile.member.register'), $this->validPayload([
                'birth_date' => now()->addDay()->toDateString(),
            ]))
            ->assertRedirect(route('customer.profile').'#member')
            ->assertSessionHasErrors('birth_date');
    }

    public function test_valid_submission_persists_all_fields_stores_private_proof_and_optional_postal_code(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $customer = $this->makeCustomer('member-ok@uji.test');
        $payload = $this->validPayload([
            'postal_code' => '',
            'payment_proof' => UploadedFile::fake()->image('struk-15k.png', 800, 1000),
        ]);

        $this->actingAs($customer, 'customer')
            ->post(route('customer.profile.member.register'), $payload)
            ->assertRedirect(route('customer.profile').'#member');

        $application = MembershipApplication::query()->where('customer_id', $customer->id)->firstOrFail();
        $this->assertSame('Rina Saputri', $application->full_name);
        $this->assertSame('female', $application->gender);
        $this->assertSame('Perempuan', $application->genderLabel());
        $this->assertSame('1999-08-17', $application->birth_date->toDateString());
        $this->assertSame('rina@uji.test', $application->applicant_email);
        $this->assertSame('081234567890', $application->applicant_phone);
        $this->assertSame('JAWA TENGAH', $application->province);
        $this->assertSame('KAB. BANYUMAS', $application->regency);
        $this->assertSame('PURWOKERTO UTARA', $application->district);
        $this->assertSame('Jl. HR Bunyamin No. 88', $application->address);
        $this->assertNull($application->postal_code);
        $this->assertSame(15000, $application->registration_fee);
        $this->assertTrue($application->hasPaymentProof());

        // Stored privately on local disk, never on public disk
        Storage::disk('local')->assertExists($application->payment_proof_path);
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_payment_proof_access_enforces_ownership_and_admin_permission(): void
    {
        Storage::fake('local');
        $owner = $this->makeCustomer('owner-proof@uji.test');
        $other = $this->makeCustomer('other-proof@uji.test');

        $this->actingAs($owner, 'customer')
            ->post(route('customer.profile.member.register'), $this->validPayload());

        $application = MembershipApplication::query()->where('customer_id', $owner->id)->firstOrFail();

        // Owner can view own payment proof
        $this->actingAs($owner, 'customer')
            ->get(route('customer.profile.member.proof', $application))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Another customer gets 403 (IDOR guard)
        $this->actingAs($other, 'customer')
            ->get(route('customer.profile.member.proof', $application))
            ->assertForbidden();

        // Unauthorized admin (product role) gets 403
        $productAdmin = User::create([
            'name' => 'Produk QA',
            'email' => 'product-proof@uji.test',
            'password' => 'password',
            'role' => User::ROLE_PRODUCT,
            'is_active' => true,
        ]);
        $this->actingAs($productAdmin, 'web')
            ->get(route('admin.members.applications.proof', $application))
            ->assertForbidden();

        // Super admin sees full fields and can view & download payment proof
        $admin = User::create([
            'name' => 'Admin QA',
            'email' => 'admin-proof@uji.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
        $this->actingAs($admin, 'web')
            ->get(route('admin.members.applications.show', $application))
            ->assertOk()
            ->assertSee('Rina Saputri')
            ->assertSee('Perempuan')
            ->assertSee('PURWOKERTO UTARA')
            ->assertSee('36 bulan (3 tahun)')
            ->assertSee('Bukti pembayaran Rp 15.000');

        $this->actingAs($admin, 'web')
            ->get(route('admin.members.applications.proof', $application))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_admin_approval_activates_membership_for_three_years(): void
    {
        Storage::fake('local');
        $customer = $this->makeCustomer('three-year@uji.test');
        $service = app(MembershipService::class);
        $application = $service->submitApplication($customer, [
            'full_name' => 'Three Year Member',
            'gender' => 'male',
            'birth_date' => '1995-03-10',
            'terms_accepted' => true,
        ], UploadedFile::fake()->image('proof.jpg'));

        $admin = User::create([
            'name' => 'Admin 3Y',
            'email' => 'admin-3y@uji.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $service->approveApplication($application, $admin);
        $customer->refresh();

        $this->assertSame(36, MembershipService::DEFAULT_DURATION_MONTHS);
        $this->assertSame('active', $customer->membership_status);
        $diffDays = (int) $customer->membership_starts_at->diffInDays($customer->membership_ends_at);
        $this->assertGreaterThanOrEqual(1090, $diffDays);
        $this->assertLessThanOrEqual(1100, $diffDays);
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Rina Saputri',
            'gender' => 'female',
            'birth_date' => '1999-08-17',
            'applicant_email' => 'rina@uji.test',
            'applicant_phone' => '081234567890',
            'province' => 'JAWA TENGAH',
            'regency' => 'KAB. BANYUMAS',
            'district' => 'PURWOKERTO UTARA',
            'address' => 'Jl. HR Bunyamin No. 88',
            'postal_code' => '53121',
            'payment_proof' => UploadedFile::fake()->image('bukti-15000.jpg', 500, 700),
            'terms' => '1',
        ], $overrides);
    }

    private function makeCustomer(string $email): Customer
    {
        $customer = Customer::create([
            'name' => 'Pelanggan QA',
            'email' => $email,
            'password' => 'SecretPass123!',
            'phone' => '081200000001',
        ]);
        $customer->forceFill(['email_verified_at' => now(), 'is_active' => true])->save();

        return $customer;
    }
}
