<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MembershipApplication;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CustomerBirthDateTest extends TestCase
{
    private function createVerifiedCustomer(string $email = 'pelanggan@example.test'): Customer
    {
        return Customer::create([
            'name' => 'Budi Santoso',
            'email' => $email,
            'phone' => '081234567890',
            'password' => Hash::make('Password!123'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_customer_can_save_update_and_clear_birth_date_and_it_persists_on_reload(): void
    {
        $customer = $this->createVerifiedCustomer();

        // Save initial birth date
        $this->actingAs($customer, 'customer')
            ->put(route('customer.profile.update'), [
                'name' => 'Budi Santoso',
                'email' => $customer->email,
                'phone' => '081234567890',
                'birth_date' => '1998-08-17',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $customer->refresh();
        $this->assertSame('1998-08-17', $customer->birth_date?->format('Y-m-d'));

        // Persists on reload of /akun with canonical ISO + Indonesian label
        $this->actingAs($customer, 'customer')
            ->get(route('customer.profile'))
            ->assertOk()
            ->assertSee('value="1998-08-17"', false)
            ->assertSee('17 Agustus 1998');

        // Update birth date
        $this->actingAs($customer, 'customer')
            ->put(route('customer.profile.update'), [
                'name' => 'Budi Santoso',
                'email' => $customer->email,
                'phone' => '081234567890',
                'birth_date' => '1995-03-04',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('1995-03-04', $customer->fresh()->birth_date?->format('Y-m-d'));

        // Clear birth date (optional field)
        $this->actingAs($customer, 'customer')
            ->put(route('customer.profile.update'), [
                'name' => 'Budi Santoso',
                'email' => $customer->email,
                'phone' => '081234567890',
                'birth_date' => '',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertNull($customer->fresh()->birth_date);
    }

    public function test_invalid_future_and_out_of_range_birth_dates_are_rejected(): void
    {
        $customer = $this->createVerifiedCustomer();
        $customer->update(['birth_date' => '1996-06-15']);

        $invalidDates = [
            '17/08/1998',
            'bukan-tanggal',
            '2025-02-30',
            now()->addDay()->toDateString(),
            '1899-12-31',
        ];

        foreach ($invalidDates as $badDate) {
            $this->actingAs($customer, 'customer')
                ->put(route('customer.profile.update'), [
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'birth_date' => $badDate,
                ])
                ->assertSessionHasErrors('birth_date');
        }

        $this->assertSame('1996-06-15', $customer->fresh()->birth_date?->format('Y-m-d'));
    }

    public function test_updating_profile_birth_date_does_not_overwrite_membership_application_birth_date(): void
    {
        $customer = $this->createVerifiedCustomer('member@example.test');
        $application = MembershipApplication::create([
            'customer_id' => $customer->id,
            'application_number' => 'MBR-TEST-001',
            'status' => MembershipApplication::STATUS_PENDING,
            'applicant_name' => $customer->name,
            'full_name' => $customer->name,
            'gender' => 'male',
            'birth_date' => '1999-12-01',
            'applicant_email' => $customer->email,
            'applicant_phone' => '081234567890',
            'province' => 'Jawa Tengah',
            'regency' => 'Kabupaten Banyumas',
            'district' => 'Purwokerto Timur',
            'address' => 'Jl. Jenderal Soedirman No. 1',
            'registration_fee' => 15000,
            'terms_accepted' => true,
            'submitted_at' => now(),
        ]);

        $this->actingAs($customer, 'customer')
            ->put(route('customer.profile.update'), [
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'birth_date' => '1994-01-20',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('1994-01-20', $customer->fresh()->birth_date?->format('Y-m-d'));
        $this->assertSame('1999-12-01', $application->fresh()->birth_date?->format('Y-m-d'));
    }

    public function test_guest_cannot_update_profile_birth_date_and_customer_only_updates_own_account(): void
    {
        $alice = $this->createVerifiedCustomer('alice@example.test');
        $bob = $this->createVerifiedCustomer('bob@example.test');
        $bob->update(['birth_date' => '1990-02-02']);

        $this->put(route('customer.profile.update'), [
            'name' => 'Anon',
            'email' => 'anon@example.test',
            'birth_date' => '2000-01-01',
        ])->assertRedirect(route('customer.login'));

        $this->actingAs($alice, 'customer')
            ->put(route('customer.profile.update'), [
                'id' => $bob->id,
                'customer_id' => $bob->id,
                'name' => $alice->name,
                'email' => $alice->email,
                'phone' => $alice->phone,
                'birth_date' => '2001-07-07',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('2001-07-07', $alice->fresh()->birth_date?->format('Y-m-d'));
        $this->assertSame('1990-02-02', $bob->fresh()->birth_date?->format('Y-m-d'));
    }
}
