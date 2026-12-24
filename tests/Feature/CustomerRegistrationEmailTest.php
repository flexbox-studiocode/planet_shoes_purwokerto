<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerRegistrationEmailTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Pendaftar QA',
            'email' => 'pendaftar@example.test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'terms' => '1',
        ], $overrides);
    }

    public function test_email_is_required(): void
    {
        $this->post(route('customer.register.submit'), $this->payload(['email' => '']))
            ->assertSessionHasErrors(['email' => 'Alamat email wajib diisi.']);

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_invalid_email_format_is_rejected(): void
    {
        foreach (['bukan-email', 'salah@', '@example.test', 'a b@example.test'] as $invalid) {
            $this->post(route('customer.register.submit'), $this->payload(['email' => $invalid]))
                ->assertSessionHasErrors(['email' => 'Format email tidak valid.']);
        }

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_duplicate_email_is_rejected_with_a_clear_message(): void
    {
        Customer::create([
            'name' => 'Sudah Ada', 'email' => 'duplikat@example.test',
            'password' => 'Password123!', 'is_active' => true,
        ]);

        $this->post(route('customer.register.submit'), $this->payload(['email' => 'duplikat@example.test']))
            ->assertSessionHasErrors(['email' => 'Email sudah terdaftar. Silakan masuk atau gunakan email lain.']);

        $this->assertDatabaseCount('customers', 1);
    }

    public function test_email_is_trimmed_and_lowercased_before_storage_and_uniqueness(): void
    {
        $this->post(route('customer.register.submit'), $this->payload(['email' => '  Campur@Example.Test  ']))
            ->assertRedirect(route('customer.verify.show'));

        $customer = Customer::firstOrFail();
        $this->assertSame('campur@example.test', $customer->email);
        $this->assertAuthenticated('customer');

        // The same address in a different case must not create a second account.
        auth('customer')->logout();
        $this->post(route('customer.register.submit'), $this->payload(['email' => 'CAMPUR@example.test']))
            ->assertSessionHasErrors('email');
        $this->assertDatabaseCount('customers', 1);
    }

    public function test_registration_requires_otp_email_verification_before_profile_access(): void
    {
        $this->post(route('customer.register.submit'), $this->payload())
            ->assertRedirect(route('customer.verify.show'));

        $customer = Customer::firstOrFail();
        $this->assertNull($customer->email_verified_at);
        $this->assertAuthenticated('customer');

        // Unverified accounts are routed to the verification page instead of the profile.
        $this->get(route('customer.profile'))->assertRedirect(route('customer.verify.show'));
        $this->get(route('customer.verify.show'))->assertOk()->assertSee('Verifikasi email');
    }

    public function test_register_page_marks_email_as_required(): void
    {
        $this->get(route('customer.register'))
            ->assertOk()
            ->assertSee('name="email"', false)
            ->assertSee('required', false)
            ->assertSee('type="email"', false);
    }
}
