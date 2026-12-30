<?php

namespace Tests\Feature;

use App\Services\Mail\BrevoMailService;
use App\Services\Mail\EmailDeliveryResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BrevoMailServiceTest extends TestCase
{
    private function configureBrevo(array $overrides = []): void
    {
        config(array_merge([
            'services.brevo.enabled' => true,
            'services.brevo.api_key' => 'xkeysib-secret-test-key',
            'services.brevo.sender_email' => 'no-reply@planetshoes.id',
            'services.brevo.sender_name' => 'Planet Shoes',
            'services.brevo.api_url' => 'https://api.brevo.com/v3',
            'services.brevo.timeout' => 5,
            'services.brevo.retries' => 1,
        ], $overrides));
    }

    public function test_sends_email_via_brevo_api(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<abc@brevo>'], 201)]);

        $result = app(BrevoMailService::class)->send('pelanggan@example.test', 'Halo', '<p>Isi</p>', 'Pelanggan');

        $this->assertTrue($result);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && $request->hasHeader('api-key', 'xkeysib-secret-test-key')
                && $request['to'][0]['email'] === 'pelanggan@example.test'
                && $request['sender']['email'] === 'no-reply@planetshoes.id'
                && $request['subject'] === 'Halo'
                && $request['htmlContent'] === '<p>Isi</p>';
        });
    }

    public function test_send_detailed_returns_handed_to_provider_not_delivered(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<abc@brevo>'], 201)]);

        $result = app(BrevoMailService::class)->sendDetailed('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        // Provider accepted != delivered. Jangan pernah mengklaim delivered.
        $this->assertSame(EmailDeliveryResult::HANDED_TO_PROVIDER, $result->status);
        $this->assertTrue($result->ok());
        $this->assertNotSame(EmailDeliveryResult::DELIVERED, $result->status);
    }

    public function test_http_400_returns_failed(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/*' => Http::response(['message' => 'invalid'], 400)]);

        $result = app(BrevoMailService::class)->sendDetailed('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        $this->assertTrue($result->isFailed());
        $this->assertSame('api_error', $result->reason);
    }

    public function test_invalid_api_key_returns_false_without_throwing(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/*' => Http::response(['message' => 'unauthorized'], 401)]);

        $result = app(BrevoMailService::class)->send('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        $this->assertFalse($result);
    }

    public function test_http_401_returns_credential_access_reason(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/*' => Http::response(['message' => 'unauthorized'], 401)]);

        $result = app(BrevoMailService::class)->sendDetailed('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        $this->assertTrue($result->isFailed());
        $this->assertSame('credential_access', $result->reason);
        $this->assertSame(401, $result->httpStatus);
    }

    public function test_http_403_returns_credential_access_reason(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/*' => Http::response(['message' => 'forbidden'], 403)]);

        $result = app(BrevoMailService::class)->sendDetailed('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        $this->assertTrue($result->isFailed());
        $this->assertSame('credential_access', $result->reason);
        $this->assertSame(403, $result->httpStatus);
    }

    public function test_http_429_returns_rate_limit_reason(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/*' => Http::response(['message' => 'rate limit'], 429)]);

        $result = app(BrevoMailService::class)->sendDetailed('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        $this->assertTrue($result->isFailed());
        $this->assertSame('rate_limit', $result->reason);
        $this->assertSame(429, $result->httpStatus);
    }

    public function test_http_500_returns_failed(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/*' => Http::response(['message' => 'server error'], 500)]);

        $result = app(BrevoMailService::class)->sendDetailed('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        $this->assertTrue($result->isFailed());
        $this->assertSame(500, $result->httpStatus);
    }

    public function test_timeout_returns_false_without_throwing(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/*' => function () {
            throw new ConnectionException('Connection timed out');
        }]);

        $result = app(BrevoMailService::class)->send('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        $this->assertFalse($result);
    }

    public function test_connection_exception_returns_connection_reason(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/*' => function () {
            throw new ConnectionException('cURL error 28: Operation timed out');
        }]);

        $result = app(BrevoMailService::class)->sendDetailed('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        $this->assertTrue($result->isFailed());
        $this->assertSame('connection', $result->reason);
    }

    public function test_invalid_json_response_from_provider_is_handled_safely(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/*' => Http::response('not-json-at-all', 200, ['Content-Type' => 'text/html'])]);

        // 200 tapi body bukan JSON: tetap tidak boleh melempar; messageId null.
        $result = app(BrevoMailService::class)->sendDetailed('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        $this->assertTrue($result->ok());
    }

    public function test_missing_credentials_does_not_call_brevo_api(): void
    {
        config([
            'services.brevo.enabled' => true,
            'services.brevo.api_key' => '',
            'mail.default' => 'array',
        ]);
        Http::fake();

        $result = app(BrevoMailService::class)->sendDetailed('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        // Tanpa API key, Brevo tidak dipanggil; fallback ke Laravel mailer.
        Http::assertNothingSent();
        $this->assertTrue($result->ok());
        $this->assertSame('laravel_mailer_array', $result->channel);
    }

    public function test_log_mailer_fallback_is_not_reported_as_delivered(): void
    {
        config([
            'services.brevo.enabled' => false,
            'mail.default' => 'log',
        ]);

        $result = app(BrevoMailService::class)->sendDetailed('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        // Fallback log mailer != email benar-benar terkirim.
        $this->assertSame(EmailDeliveryResult::HANDED_TO_PROVIDER, $result->status);
        $this->assertSame('laravel_mailer_log', $result->channel);
        $this->assertNotSame(EmailDeliveryResult::DELIVERED, $result->status);
    }

    public function test_invalid_recipient_email_is_rejected_before_api_call(): void
    {
        $this->configureBrevo();
        Http::fake();

        $result = app(BrevoMailService::class)->sendDetailed('bukan-email', 'Halo', '<p>Isi</p>');

        $this->assertTrue($result->isFailed());
        $this->assertSame('invalid_recipient', $result->reason);
        Http::assertNothingSent();
    }

    public function test_sender_identity_is_consistent_from_config(): void
    {
        $this->configureBrevo([
            'services.brevo.sender_email' => 'planetshoesdoit@gmail.com',
            'services.brevo.sender_name' => 'Planet Shoes',
        ]);
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => '<abc@brevo>'], 201)]);

        app(BrevoMailService::class)->send('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        Http::assertSent(function ($request) {
            return $request['sender']['email'] === 'planetshoesdoit@gmail.com'
                && $request['sender']['name'] === 'Planet Shoes';
        });
    }

    public function test_api_key_is_never_written_to_log_on_failure(): void
    {
        $this->configureBrevo(['services.brevo.api_key' => 'xkeysib-TOPSECRETKEY123']);
        Http::fake(['api.brevo.com/*' => Http::response(['message' => 'unauthorized'], 401)]);

        $logged = [];
        Log::listen(function ($event) use (&$logged) {
            $logged[] = $event->message.' '.json_encode($event->context);
        });

        app(BrevoMailService::class)->send('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        $this->assertNotEmpty($logged, 'Kegagalan provider harus dilog.');
        foreach ($logged as $line) {
            $this->assertStringNotContainsString('TOPSECRETKEY123', $line);
        }
    }

    public function test_otp_code_is_never_written_to_log_on_failure(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/*' => Http::response(['message' => 'unauthorized'], 401)]);

        $logged = [];
        Log::listen(function ($event) use (&$logged) {
            $logged[] = $event->message.' '.json_encode($event->context);
        });

        app(BrevoMailService::class)->send('pelanggan@example.test', 'Halo', '<p>Kode rahasia 987654</p>');

        $this->assertNotEmpty($logged);
        foreach ($logged as $line) {
            $this->assertStringNotContainsString('987654', $line);
        }
    }

    public function test_disabled_brevo_falls_back_to_laravel_mailer(): void
    {
        config(['services.brevo.enabled' => false, 'mail.default' => 'array']);

        $result = app(BrevoMailService::class)->send('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        $this->assertTrue($result);
    }
}
