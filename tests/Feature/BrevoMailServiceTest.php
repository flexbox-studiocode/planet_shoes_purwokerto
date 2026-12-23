<?php

namespace Tests\Feature;

use App\Services\Mail\BrevoMailService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BrevoMailServiceTest extends TestCase
{
    private function configureBrevo(): void
    {
        config([
            'services.brevo.enabled' => true,
            'services.brevo.api_key' => 'xkeysib-secret-test-key',
            'services.brevo.sender_email' => 'no-reply@planetshoes.id',
            'services.brevo.sender_name' => 'Planet Shoes',
            'services.brevo.api_url' => 'https://api.brevo.com/v3',
            'services.brevo.timeout' => 5,
            'services.brevo.retries' => 1,
        ]);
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

    public function test_invalid_api_key_returns_false_without_throwing(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/*' => Http::response(['message' => 'unauthorized'], 401)]);

        $result = app(BrevoMailService::class)->send('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        $this->assertFalse($result);
    }

    public function test_timeout_returns_false_without_throwing(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/*' => function () {
            throw new \Illuminate\Http\Client\ConnectionException('Connection timed out');
        }]);

        $result = app(BrevoMailService::class)->send('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        $this->assertFalse($result);
    }

    public function test_invalid_recipient_email_is_rejected_by_provider(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/*' => Http::response(['message' => 'invalid email'], 400)]);

        $result = app(BrevoMailService::class)->send('bukan-email', 'Halo', '<p>Isi</p>');

        $this->assertFalse($result);
    }

    public function test_rate_limit_is_handled_safely(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/*' => Http::response(['message' => 'rate limit'], 429)]);

        $result = app(BrevoMailService::class)->send('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        $this->assertFalse($result);
    }

    public function test_disabled_brevo_falls_back_to_laravel_mailer(): void
    {
        config(['services.brevo.enabled' => false, 'mail.default' => 'array']);

        $result = app(BrevoMailService::class)->send('pelanggan@example.test', 'Halo', '<p>Isi</p>');

        $this->assertTrue($result);
    }
}
