<?php

namespace Tests\Feature;

use App\Jobs\SendTransactionalEmail;
use App\Models\Customer;
use App\Services\Mail\BrevoMailService;
use App\Services\Mail\EmailPlainTextConverter;
use App\Support\EmailUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailLinkAuditTest extends TestCase
{
    public function test_reset_link_uses_app_url_not_request_host(): void
    {
        config(['app.url' => 'http://planet_shoes_purwokerto.test']);

        $customer = Customer::create([
            'name' => 'Rina Reset',
            'email' => 'rina@qa.test',
            'password' => 'Password123!',
        ]);

        Queue::fake();
        $customer->sendPasswordResetNotification('token-abc');

        Queue::assertPushed(SendTransactionalEmail::class, function ($job) {
            $this->assertSame(
                'http://planet_shoes_purwokerto.test/akun/reset-kata-sandi/token-abc?email=rina%40qa.test',
                $job->data['url'],
            );
            $this->assertTrue($job->securitySensitive);

            return true;
        });
    }

    public function test_qa_env_url_lands_on_qa_domain(): void
    {
        config(['app.url' => 'https://test.planetshoes.id']);
        URL::forceRootUrl('https://test.planetshoes.id');

        $this->assertSame(
            'https://test.planetshoes.id/akun/reset-kata-sandi/t?email=a%40b.test',
            EmailUrl::route('customer.password.reset', ['token' => 't', 'email' => 'a@b.test']),
        );

        URL::forceRootUrl(null);
    }

    public function test_email_url_route_resists_request_host_spoofing(): void
    {
        config(['app.url' => 'http://planet_shoes_purwokerto.test']);
        $request = Request::create('http://evil.example.test/akun/reset-kata-sandi/t?email=a%40b.test');
        $this->app->instance('request', $request);

        $url = EmailUrl::route('customer.password.reset', ['token' => 't', 'email' => 'a@b.test']);

        $this->assertStringStartsWith('http://planet_shoes_purwokerto.test/', $url);
        $this->assertStringNotContainsString('evil.example.test', $url);
    }

    public function test_external_links_are_restricted_to_allowlisted_hosts(): void
    {
        $this->assertSame('https://wa.me/628981103354', EmailUrl::external('https://wa.me/628981103354'));
        $this->assertSame('https://track.biteship.com/abc', EmailUrl::external('https://track.biteship.com/abc'));
        $this->assertNull(EmailUrl::external('https://evil.example.test/steal'));
        $this->assertNull(EmailUrl::external('javascript:alert(1)'));
        $this->assertNull(EmailUrl::external('http://wa.me/628981103354')); // non-HTTPS
        $this->assertNull(EmailUrl::external(''));
        $this->assertNull(EmailUrl::external(null));
    }

    public function test_otp_email_is_marked_security_sensitive(): void
    {
        \Illuminate\Support\Facades\Queue::fake();

        $customer = Customer::create([
            'name' => 'Rina OTP',
            'email' => 'rina-otp@qa.test',
            'password' => 'Password123!',
        ]);

        app(\App\Services\Auth\CustomerEmailVerificationService::class)->issue($customer);

        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendTransactionalEmail::class, function ($job) {
            $this->assertSame('verify-otp', $job->template);
            $this->assertTrue($job->securitySensitive);

            return true;
        });
    }

    public function test_brevo_send_includes_text_content_and_security_tag(): void
    {
        config([
            'services.brevo.enabled' => true,
            'services.brevo.api_key' => 'xkeysib-audit-key',
            'services.brevo.sender_email' => 'no-reply@planetshoes.id',
            'services.brevo.sender_name' => 'Planet Shoes',
            'services.brevo.api_url' => 'https://api.brevo.com/v3',
            'services.brevo.timeout' => 5,
            'services.brevo.retries' => 1,
        ]);

        Http::fake(['api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<1>'], 201)]);

        $mail = app(BrevoMailService::class);
        $html = '<p>Halo <strong>Rina</strong></p><a href="http://planet_shoes_purwokerto.test/akun/reset-kata-sandi/t?email=rina%40qa.test">Atur Kata Sandi</a>';
        $ok = $mail->send('rina@qa.test', 'Reset', $html, 'Rina', null, true);

        $this->assertTrue($ok);
        Http::assertSent(function ($request) {
            $payload = $request->data();

            return isset($payload['textContent'])
                && str_contains($payload['textContent'], 'Atur Kata Sandi')
                && str_contains($payload['textContent'], 'http://planet_shoes_purwokerto.test/akun/reset-kata-sandi/t?email=rina%40qa.test')
                && ! str_contains($payload['textContent'], '<strong>')
                && ($payload['headers']['X-Mailin-Tag'] ?? null) === 'security';
        });
    }

    public function test_plain_text_converter_flattens_html_email(): void
    {
        $html = view('emails.reset-password', [
            'name' => 'Rina',
            'url' => 'http://planet_shoes_purwokerto.test/akun/reset-kata-sandi/t?email=rina%40qa.test',
            'title' => 'Reset',
        ])->render();
        $text = app(EmailPlainTextConverter::class)->fromHtml($html);

        $this->assertStringContainsString('Halo Rina', $text);
        $this->assertStringContainsString('Atur Kata Sandi Baru', $text);
        $this->assertStringContainsString('60 menit', $text);
        $this->assertStringNotContainsString('<', $text);
        $this->assertStringNotContainsString('style=', $text);
    }

    public function test_email_templates_render_only_allowlisted_and_internal_links(): void
    {
        config(['app.url' => 'http://planet_shoes_purwokerto.test']);
        $allowedHosts = config('services.email_links.allowed_external_hosts');
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        $datasets = [
            'reset-password' => ['name' => 'Rina', 'url' => EmailUrl::route('customer.password.reset', ['token' => 't', 'email' => 'a@b.test']), 'title' => 'Reset'],
            'verify-otp' => ['name' => 'Rina', 'code' => '123456', 'title' => 'OTP'],
            'welcome' => ['name' => 'Rina', 'title' => 'Welcome'],
            'account-deleted' => ['name' => 'Rina', 'email' => 'r@qa.test', 'deletedAt' => '1 Januari 2026', 'title' => 'Deleted'],
        ];

        foreach ($datasets as $template => $data) {
            $html = view('emails.'.$template, $data)->render();
            preg_match_all('/href="([^"]+)"/', $html, $matches);
            $this->assertNotEmpty($matches[1], 'template '.$template.' harus punya minimal satu tautan');

            foreach ($matches[1] as $href) {
                $host = parse_url($href, PHP_URL_HOST) ?: '';
                $isInternal = $host === $appHost;
                $isAllowed = false;
                foreach ($allowedHosts as $allowed) {
                    if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                        $isAllowed = true;
                        break;
                    }
                }
                $this->assertTrue(
                    $isInternal || $isAllowed,
                    'Tautan '.$href.' pada template '.$template.' tidak berada di host internal/allowlist.'
                );
            }
        }
    }
}
