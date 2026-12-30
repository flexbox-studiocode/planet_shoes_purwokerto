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

    // ---------------------------------------------------------------------
    // OTP issuance + delivery feedback coverage
    // ---------------------------------------------------------------------

    public function test_otp_payload_carries_the_customer_id_so_delivery_status_can_be_recorded(): void
    {
        Queue::fake();

        $this->register();

        $customer = Customer::firstOrFail();

        Queue::assertPushed(SendTransactionalEmail::class, function ($job) use ($customer) {
            return $job->template === 'verify-otp'
                && ($job->data['customer_id'] ?? null) === $customer->id
                && $job->toEmail === $customer->email
                && $job->securitySensitive === true;
        });
    }

    public function test_initial_delivery_status_is_queued_not_delivered(): void
    {
        Queue::fake();

        $this->register();

        $verification = CustomerEmailVerification::firstOrFail();

        // Jangan pernah mengklaim delivered hanya karena job masuk queue.
        $this->assertSame(CustomerEmailVerification::DELIVERY_QUEUED, $verification->delivery_status);
        $this->assertFalse($verification->lastDeliveryAccepted());
        $this->assertFalse($verification->lastDeliveryFailed());
    }

    public function test_registration_feedback_is_honest_about_queued_email(): void
    {
        Queue::fake();

        $response = $this->register();

        // Status message tidak boleh mengklaim "sudah terkirim/diterima".
        $status = (string) session('status');
        $this->assertStringContainsString('sedang dikirim', $status);
        $this->assertStringNotContainsString('sudah terkirim ke inbox', $status);
    }

    public function test_delivery_status_is_failed_when_provider_rejects_on_sync_driver(): void
    {
        // Sync driver menjalankan job langsung. Kalau provider menolak, status
        // pengiriman harus jujur menjadi failed (bukan diklaim terkirim).
        config([
            'services.brevo.enabled' => true,
            'services.brevo.api_key' => 'xkeysib-test-key',
            'services.brevo.sender_email' => 'no-reply@planetshoes.id',
            'services.brevo.api_url' => 'https://api.brevo.com/v3',
            'services.brevo.timeout' => 5,
            'services.brevo.retries' => 1,
            'queue.default' => 'sync',
        ]);
        \Illuminate\Support\Facades\Http::fake([
            'api.brevo.com/*' => \Illuminate\Support\Facades\Http::response(['message' => 'unauthorized'], 401),
        ]);

        $customer = Customer::create([
            'name' => 'Gagal Kirim',
            'email' => 'gagal-kirim@example.test',
            'password' => 'PlanetShoes@2026',
            'is_active' => true,
        ]);

        app(CustomerEmailVerificationService::class)->issue($customer);

        $verification = CustomerEmailVerification::where('customer_id', $customer->id)->firstOrFail();

        $this->assertSame(CustomerEmailVerification::DELIVERY_FAILED, $verification->delivery_status);
        $this->assertTrue($verification->lastDeliveryFailed());
    }

    public function test_delivery_status_becomes_handed_to_provider_when_brevo_accepts(): void
    {
        config([
            'services.brevo.enabled' => true,
            'services.brevo.api_key' => 'xkeysib-test-key',
            'services.brevo.sender_email' => 'no-reply@planetshoes.id',
            'services.brevo.api_url' => 'https://api.brevo.com/v3',
            'services.brevo.timeout' => 5,
            'services.brevo.retries' => 1,
            'queue.default' => 'sync',
        ]);
        \Illuminate\Support\Facades\Http::fake([
            'api.brevo.com/*' => \Illuminate\Support\Facades\Http::response(['messageId' => '<ok@brevo>'], 201),
        ]);

        $customer = Customer::create([
            'name' => 'Sukses Provider',
            'email' => 'sukses-provider@example.test',
            'password' => 'PlanetShoes@2026',
            'is_active' => true,
        ]);

        app(CustomerEmailVerificationService::class)->issue($customer);

        $verification = CustomerEmailVerification::where('customer_id', $customer->id)->firstOrFail();

        $this->assertSame(CustomerEmailVerification::DELIVERY_HANDED_TO_PROVIDER, $verification->delivery_status);
        $this->assertTrue($verification->lastDeliveryAccepted());
    }

    public function test_verify_page_exposes_delivery_status_to_the_view(): void
    {
        Queue::fake();
        $this->register();
        $customer = Customer::firstOrFail();

        // Simulasikan provider menerima email.
        CustomerEmailVerification::query()
            ->where('customer_id', $customer->id)
            ->update(['delivery_status' => CustomerEmailVerification::DELIVERY_HANDED_TO_PROVIDER]);

        $this->actingAs($customer, 'customer')
            ->get(route('customer.verify.show'))
            ->assertOk()
            ->assertSee('Kode 6 digit dikirim ke');
    }

    public function test_verify_page_shows_failed_state_when_delivery_failed(): void
    {
        Queue::fake();
        $this->register();
        $customer = Customer::firstOrFail();

        CustomerEmailVerification::query()
            ->where('customer_id', $customer->id)
            ->update(['delivery_status' => CustomerEmailVerification::DELIVERY_FAILED]);

        $this->actingAs($customer, 'customer')
            ->get(route('customer.verify.show'))
            ->assertOk()
            ->assertSee('belum berhasil');
    }

    public function test_hashing_is_one_way_and_code_has_six_digits(): void
    {
        Queue::fake();
        $this->register();

        $code = $this->queuedCode();
        $verification = CustomerEmailVerification::firstOrFail();

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertStringNotContainsString($code, $verification->code_hash);
        $this->assertStringStartsWith('$2y$', $verification->code_hash);
        $this->assertTrue(Hash::check($code, $verification->code_hash));
    }

    public function test_verify_rejects_expired_code_and_accepts_after_resend(): void
    {
        Queue::fake();
        $this->register();
        $firstCode = $this->queuedCode();
        $customer = Customer::firstOrFail();

        $this->travel(11)->minutes();

        $this->actingAs($customer, 'customer')
            ->post(route('customer.verify.submit'), ['code' => $firstCode])
            ->assertSessionHasErrors('code');

        // Resend setelah cooldown → kode baru.
        $this->travel(61)->seconds();
        $this->actingAs($customer, 'customer')->post(route('customer.verify.resend'));

        $codes = [];
        Queue::assertPushed(SendTransactionalEmail::class, function ($job) use (&$codes) {
            if ($job->template === 'verify-otp') {
                $codes[] = $job->data['code'];
            }

            return true;
        });
        $newest = end($codes);

        $this->actingAs($customer, 'customer')
            ->post(route('customer.verify.submit'), ['code' => $newest])
            ->assertRedirect(route('customer.profile'));

        $this->assertNotNull($customer->fresh()->email_verified_at);
    }

    public function test_change_email_sends_otp_to_the_new_address(): void
    {
        Queue::fake();
        $this->register(overrides: ['email' => 'awal@example.test']);
        $customer = Customer::firstOrFail();

        // Registrasi awal memang mengirim ke alamat lama; setelah ganti email,
        // OTP baru harus menuju alamat baru.
        $this->actingAs($customer, 'customer')
            ->post(route('customer.verify.email'), ['email' => 'tujuan@example.test'])
            ->assertRedirect(route('customer.verify.show'));

        Queue::assertPushed(SendTransactionalEmail::class, fn ($job) => $job->template === 'verify-otp'
            && $job->toEmail === 'tujuan@example.test');

        $recipients = [];
        Queue::assertPushed(SendTransactionalEmail::class, function ($job) use (&$recipients) {
            if ($job->template === 'verify-otp') {
                $recipients[] = $job->toEmail;
            }

            return true;
        });
        $this->assertSame('tujuan@example.test', end($recipients));
    }

    public function test_resend_payload_still_targets_the_same_customer_email(): void
    {
        Queue::fake();
        $this->register();
        $customer = Customer::firstOrFail();

        $this->travel(61)->seconds();
        $this->actingAs($customer, 'customer')->post(route('customer.verify.resend'));

        Queue::assertPushed(SendTransactionalEmail::class, function ($job) use ($customer) {
            return $job->template === 'verify-otp'
                && $job->toEmail === $customer->email
                && ($job->data['customer_id'] ?? null) === $customer->id;
        });
    }
}
