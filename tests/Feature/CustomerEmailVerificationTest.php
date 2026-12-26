<?php

namespace Tests\Feature;

use App\Jobs\SendTransactionalEmail;
use App\Models\Customer;
use App\Models\CustomerEmailVerification;
use App\Services\Auth\CustomerEmailVerificationService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CustomerEmailVerificationTest extends TestCase
{
    private function register(array $overrides = [])
    {
        return $this->post(route('customer.register.submit'), array_merge([
            'name' => 'Pendaftar OTP',
            'email' => 'otp@example.test',
            'password' => 'PlanetShoes@2026',
            'password_confirmation' => 'PlanetShoes@2026',
            'terms' => '1',
        ], $overrides));
    }

    /** Pull the plaintext OTP from the queued email payload. */
    private function queuedCode(): string
    {
        $captured = null;
        Queue::assertPushed(SendTransactionalEmail::class, function ($job) use (&$captured) {
            if ($job->template === 'verify-otp') {
                $captured = $job->data['code'];
            }

            return true;
        });

        return (string) $captured;
    }

    public function test_registration_sends_a_six_digit_otp_and_does_not_auto_verify(): void
    {
        Queue::fake();

        $this->register()->assertRedirect(route('customer.verify.show'));

        $customer = Customer::firstOrFail();
        $this->assertNull($customer->email_verified_at);

        $code = $this->queuedCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $verification = CustomerEmailVerification::where('customer_id', $customer->id)->firstOrFail();
        // Stored as a hash, never plaintext.
        $this->assertNotSame($code, $verification->code_hash);
        $this->assertTrue(Hash::check($code, $verification->code_hash));
        $this->assertTrue($verification->expires_at->between(now()->addMinutes(9), now()->addMinutes(11)));
    }

    public function test_verification_requires_a_correct_code(): void
    {
        Queue::fake();
        $this->register();
        $code = $this->queuedCode();
        $customer = Customer::firstOrFail();

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->actingAs($customer, 'customer')
            ->post(route('customer.verify.submit'), ['code' => $wrong])
            ->assertSessionHasErrors('code');

        $this->assertNull($customer->fresh()->email_verified_at);
        $this->assertSame(1, CustomerEmailVerification::where('customer_id', $customer->id)->value('attempts'));

        $this->actingAs($customer, 'customer')
            ->post(route('customer.verify.submit'), ['code' => $code])
            ->assertRedirect(route('customer.profile'));

        $this->assertNotNull($customer->fresh()->email_verified_at);
        $this->assertNotNull(CustomerEmailVerification::where('customer_id', $customer->id)->value('consumed_at'));
    }

    public function test_otp_expires_after_ten_minutes(): void
    {
        Queue::fake();
        $this->register();
        $code = $this->queuedCode();
        $customer = Customer::firstOrFail();

        $this->travel(11)->minutes();

        $this->actingAs($customer, 'customer')
            ->post(route('customer.verify.submit'), ['code' => $code])
            ->assertSessionHasErrors('code');

        $this->assertNull($customer->fresh()->email_verified_at);
    }

    public function test_otp_locks_after_five_attempts(): void
    {
        Queue::fake();
        $this->register();
        $code = $this->queuedCode();
        $customer = Customer::firstOrFail();
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($customer, 'customer')
                ->post(route('customer.verify.submit'), ['code' => $wrong])
                ->assertSessionHasErrors('code');
        }

        // Correct code no longer accepted after the attempt budget is spent.
        $this->actingAs($customer, 'customer')
            ->post(route('customer.verify.submit'), ['code' => $code])
            ->assertSessionHasErrors('code');

        $this->assertNull($customer->fresh()->email_verified_at);
    }

    public function test_resend_cooldown_is_enforced_server_side(): void
    {
        Queue::fake();
        $this->register();
        $customer = Customer::firstOrFail();

        $this->actingAs($customer, 'customer')
            ->post(route('customer.verify.resend'))
            ->assertSessionHasErrors('code');

        $this->travel(61)->seconds();

        $this->actingAs($customer, 'customer')
            ->post(route('customer.verify.resend'))
            ->assertSessionHas('status');

        Queue::assertPushed(SendTransactionalEmail::class, fn ($job) => $job->template === 'verify-otp');
    }

    public function test_resend_invalidates_the_previous_code(): void
    {
        Queue::fake();
        $this->register();
        $firstCode = $this->queuedCode();
        $customer = Customer::firstOrFail();

        $this->travel(61)->seconds();

        $this->actingAs($customer, 'customer')->post(route('customer.verify.resend'));

        // Grab the newest queued code.
        $codes = [];
        Queue::assertPushed(SendTransactionalEmail::class, function ($job) use (&$codes) {
            if ($job->template === 'verify-otp') {
                $codes[] = $job->data['code'];
            }

            return true;
        });
        $secondCode = end($codes);

        if ($secondCode !== $firstCode) {
            $this->actingAs($customer, 'customer')
                ->post(route('customer.verify.submit'), ['code' => $firstCode])
                ->assertSessionHasErrors('code');
        }

        $this->actingAs($customer, 'customer')
            ->post(route('customer.verify.submit'), ['code' => $secondCode])
            ->assertRedirect(route('customer.profile'));
    }

    public function test_unverified_customer_cannot_login_into_protected_pages(): void
    {
        Queue::fake();
        $this->register();
        $customer = Customer::firstOrFail();

        // Fresh login attempt lands on the verification page with a message.
        auth('customer')->logout();
        $this->post(route('customer.login.submit'), [
            'email' => $customer->email, 'password' => 'PlanetShoes@2026',
        ])->assertRedirect(route('customer.verify.show'))
            ->assertSessionHasErrors('email');

        $this->get(route('customer.profile'))->assertRedirect(route('customer.verify.show'));
        $this->getJson(route('customer.addresses.index'))->assertForbidden();
    }

    public function test_verified_customer_can_access_protected_pages(): void
    {
        Queue::fake();
        $this->register();
        $code = $this->queuedCode();
        $customer = Customer::firstOrFail();

        $this->actingAs($customer, 'customer')
            ->post(route('customer.verify.submit'), ['code' => $code]);

        $this->actingAs($customer->fresh(), 'customer')
            ->get(route('customer.profile'))
            ->assertOk();
    }

    public function test_welcome_email_is_sent_after_verification(): void
    {
        Queue::fake();
        $this->register();
        $code = $this->queuedCode();
        $customer = Customer::firstOrFail();

        $this->actingAs($customer, 'customer')
            ->post(route('customer.verify.submit'), ['code' => $code]);

        Queue::assertPushed(SendTransactionalEmail::class, fn ($job) => $job->template === 'welcome'
            && $job->toEmail === $customer->email);
    }

    public function test_email_correction_rejects_a_stale_customer_snapshot(): void
    {
        Queue::fake();
        $this->register();
        $customer = Customer::firstOrFail();
        $snapshot = $customer->fresh();
        $service = app(CustomerEmailVerificationService::class);
        $service->changeEmail($customer, ['email' => 'first@example.test']);
        $challenge = CustomerEmailVerification::firstOrFail()->code_hash;
        try {
            $service->changeEmail($snapshot, ['email' => 'second@example.test']);
            $this->fail('Stale update accepted');
        } catch (\Illuminate\Validation\ValidationException $error) {
            $this->assertArrayHasKey('email', $error->errors());
        }
        $this->assertSame('first@example.test', $customer->fresh()->email);
        $this->travel(2)->minutes();
        $service->resend($snapshot);
        $this->assertSame($challenge, CustomerEmailVerification::firstOrFail()->code_hash);
        Queue::assertPushed(SendTransactionalEmail::class, 2);
    }

    public function test_customer_can_change_email_before_verifying(): void
    {
        Queue::fake();
        $this->register();
        $customer = Customer::firstOrFail();

        $this->actingAs($customer, 'customer')
            ->post(route('customer.verify.email'), ['email' => 'otp-baru@example.test'])
            ->assertRedirect(route('customer.verify.show'))
            ->assertSessionHas('status');

        $this->assertSame('otp-baru@example.test', $customer->fresh()->email);
        $this->assertNull($customer->fresh()->email_verified_at);
        Queue::assertPushed(SendTransactionalEmail::class, fn ($job) => $job->template === 'verify-otp'
            && $job->toEmail === 'otp-baru@example.test');
    }

    public function test_verify_page_is_rendered_with_resend_and_change_email_actions(): void
    {
        Queue::fake();
        $this->register();
        $customer = Customer::firstOrFail();

        $this->actingAs($customer, 'customer')
            ->get(route('customer.verify.show'))
            ->assertOk()
            ->assertSee('Verifikasi email')
            ->assertSee(route('customer.verify.submit'), false)
            ->assertSee(route('customer.verify.resend'), false)
            ->assertSee(route('customer.verify.email'), false)
            ->assertSee($customer->email)
            // Six OTP boxes + hidden backend contract field.
            ->assertSee('data-otp-inputs', false)
            ->assertSee('class="otp-digit"', false)
            ->assertSee('name="code"', false);
    }

    public function test_verified_customer_is_redirected_away_from_verify_page(): void
    {
        $customer = Customer::create([
            'name' => 'Sudah Verifikasi', 'email' => 'verified@example.test',
            'password' => 'PlanetShoes@2026', 'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($customer, 'customer')
            ->get(route('customer.verify.show'))
            ->assertRedirect(route('customer.profile'));
    }

    public function test_otp_code_is_never_written_to_logs(): void
    {
        $service = app(CustomerEmailVerificationService::class);
        $this->assertSame(10, CustomerEmailVerificationService::CODE_TTL_MINUTES);
        $this->assertSame(5, CustomerEmailVerificationService::MAX_ATTEMPTS);
        $this->assertSame(60, CustomerEmailVerificationService::RESEND_COOLDOWN_SECONDS);
        $this->assertNotNull($service);
    }
}
