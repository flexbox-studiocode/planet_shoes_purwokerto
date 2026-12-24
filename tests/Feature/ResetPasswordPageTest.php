<?php

namespace Tests\Feature;

use App\Models\Customer;
use Tests\TestCase;

class ResetPasswordPageTest extends TestCase
{
    public function test_reset_page_has_policy_checklist_toggles_and_friendly_copy(): void
    {
        $this->get(route('customer.password.reset', ['token' => 'abc', 'email' => 'rina@qa.test']))
            ->assertOk()
            ->assertSee('data-page="reset-password"', false)
            ->assertSee('data-password-policy="reset-password"', false)
            ->assertSee('data-policy-item="length"', false)
            ->assertSee('data-policy-item="upper"', false)
            ->assertSee('data-policy-item="lower"', false)
            ->assertSee('data-policy-item="number"', false)
            ->assertSee('data-policy-item="symbol"', false)
            ->assertSee('data-password-toggle="reset-password"', false)
            ->assertSee('data-password-toggle="reset-confirm"', false)
            ->assertSee('policy-strength-bar', false)
            ->assertSee('action="'.route('customer.password.update').'"', false);
    }

    public function test_invalid_token_shows_friendly_message_not_technical_error(): void
    {
        Customer::create([
            'name' => 'Rina Reset',
            'email' => 'rina-reset@qa.test',
            'password' => 'Password123!',
        ]);

        $this->post(route('customer.password.update'), [
            'token' => 'token-palsu',
            'email' => 'rina-reset@qa.test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertSessionHasErrors('email');

        $this->assertStringContainsString('tidak valid atau sudah kedaluwarsa', session('errors')->first('email'));

        // Unknown email gets its own friendly copy too.
        $this->post(route('customer.password.update'), [
            'token' => 'token-palsu',
            'email' => 'tidak-ada@qa.test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertSessionHasErrors('email');

        $this->assertStringContainsString('Email tidak terdaftar', session('errors')->first('email'));
    }
}
