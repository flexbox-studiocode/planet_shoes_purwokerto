<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Rules\StrongPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordPolicyTest extends TestCase
{
    public static function validProvider(): array
    {
        return [
            'contoh resmi' => ['PlanetShoes@2026'],
            'panjang dengan simbol' => ['SuperSekali#Kuat99'],
            'simbol tanda seru' => ['Aa1!aaaa'],
            'simbol lainnya' => ['Zz9$bcde'],
        ];
    }

    public static function invalidProvider(): array
    {
        return [
            'hanya angka' => ['12345678'],
            'umum tanpa simbol' => ['password123'],
            'huruf kecil semua' => ['planetshoes'],
            'tanpa simbol (campuran)' => ['PlanetShoes123'],
            'tanpa huruf besar' => ['planetshoes@2026'],
            'tanpa huruf kecil' => ['PLANETSHOES@2026'],
            'tanpa angka' => ['PlanetShoes@@'],
            'kurang dari 8' => ['Aa1!aaa'],
        ];
    }

    #[DataProvider('validProvider')]
    public function test_valid_passwords_pass_the_rule(string $password): void
    {
        $validator = Validator::make(['password' => $password], ['password' => [new StrongPassword()]]);
        $this->assertTrue($validator->passes(), 'Seharusnya valid: '.$password);
    }

    #[DataProvider('invalidProvider')]
    public function test_invalid_passwords_fail_the_rule(string $password): void
    {
        $validator = Validator::make(['password' => $password], ['password' => [new StrongPassword()]]);
        $this->assertTrue($validator->fails(), 'Seharusnya ditolak: '.$password);
    }

    public function test_empty_password_is_rejected_by_required_and_rule(): void
    {
        $validator = Validator::make(['password' => ''], ['password' => ['required', new StrongPassword()]]);
        $this->assertTrue($validator->fails());
    }

    public function test_registration_rejects_weak_password(): void
    {
        $this->post(route('customer.register.submit'), [
            'name' => 'Pendaftar', 'email' => 'weak@example.test',
            'password' => 'password123', 'password_confirmation' => 'password123', 'terms' => '1',
        ])->assertSessionHasErrors('password');

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_registration_accepts_strong_password(): void
    {
        $this->post(route('customer.register.submit'), [
            'name' => 'Pendaftar', 'email' => 'strong@example.test',
            'password' => 'PlanetShoes@2026', 'password_confirmation' => 'PlanetShoes@2026', 'terms' => '1',
        ])->assertRedirect(route('customer.verify.show'));

        $customer = Customer::firstOrFail();
        $this->assertTrue(Hash::check('PlanetShoes@2026', $customer->password));
    }

    public function test_password_change_enforces_policy(): void
    {
        $customer = Customer::create([
            'name' => 'Customer QA', 'email' => 'change@example.test',
            'password' => 'PlanetShoes@2026', 'is_active' => true, 'email_verified_at' => now(),
        ]);

        foreach (['password123', 'PLANETSHOES123', 'Aa1!aaa'] as $weak) {
            $this->actingAs($customer, 'customer')
                ->put(route('customer.password.change'), [
                    'current_password' => 'PlanetShoes@2026',
                    'password' => $weak, 'password_confirmation' => $weak,
                ])->assertSessionHasErrors('password');
        }

        $this->actingAs($customer, 'customer')
            ->put(route('customer.password.change'), [
                'current_password' => 'PlanetShoes@2026',
                'password' => 'NewPlanetShoes@2026', 'password_confirmation' => 'NewPlanetShoes@2026',
            ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('NewPlanetShoes@2026', $customer->fresh()->password));
    }

    public function test_reset_password_enforces_policy(): void
    {
        $customer = Customer::create([
            'name' => 'Customer QA', 'email' => 'reset-policy@example.test',
            'password' => 'PlanetShoes@2026', 'is_active' => true, 'email_verified_at' => now(),
        ]);
        $token = Password::broker('customers')->createToken($customer);

        $this->post(route('customer.password.update'), [
            'token' => $token, 'email' => $customer->email,
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('password');

        // Password unchanged.
        $this->assertTrue(Hash::check('PlanetShoes@2026', $customer->fresh()->password));

        $this->post(route('customer.password.update'), [
            'token' => $token, 'email' => $customer->email,
            'password' => 'ResetPassword@2026', 'password_confirmation' => 'ResetPassword@2026',
        ])->assertRedirect(route('customer.login'));

        $this->assertTrue(Hash::check('ResetPassword@2026', $customer->fresh()->password));
    }
}
