<?php

namespace Tests\Feature;

use App\Models\PaymentNotification;
use App\Models\User;
use Tests\TestCase;

/**
 * Regression for the DOIT.id integration status panel:
 *  - the webhook is only marked "Terverifikasi" after a real (non-self-test)
 *    signed webhook arrives,
 *  - the self-test button proves the POST route + signature pipeline but
 *    never flips the panel to verified,
 *  - the canonical webhook URL is shown,
 *  - failed webhook processing is listed for follow-up.
 */
class AdminDoitIntegrationStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payment.doit.enabled' => true,
            'payment.doit.api_key' => 'pb_test_dashboard_key',
            'payment.doit.base_url' => 'https://doit.example.test',
            'payment.doit.webhook_secret' => 'doit-dashboard-secret',
        ]);
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin Integrasi',
            'email' => 'admin-integration@qa.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    public function test_integrations_page_shows_webhook_status_and_canonical_url(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.settings.integrations'))
            ->assertOk()
            ->assertSee('Status webhook')
            ->assertSee('Belum terverifikasi')
            ->assertSee(route('webhooks.payment', ['provider' => 'doit']), false)
            ->assertSee('Tes Route &amp; Signature Webhook', false);
    }

    public function test_self_test_button_validates_pipeline_without_marking_verified(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.settings.integrations.doit.webhook_test'))
            ->assertRedirect();

        $selfTest = PaymentNotification::query()
            ->where('provider_event_id', 'like', 'evt_selftest_%')
            ->first();
        $this->assertNotNull($selfTest);
        $this->assertSame('ignored', $selfTest->processing_status);

        // Self-test rows must not satisfy "verified".
        $this->actingAs($admin)
            ->get(route('admin.settings.integrations'))
            ->assertOk()
            ->assertSee('Belum terverifikasi');
    }

    public function test_real_webhook_marks_panel_verified(): void
    {
        PaymentNotification::create([
            'provider_event_id' => 'evt_real_1',
            'provider_reference' => 'PS-REAL-1',
            'event_type' => 'webhook.test',
            'signature_valid' => true,
            'processing_status' => 'ignored',
            'payload_redacted' => [],
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.settings.integrations'))
            ->assertOk()
            ->assertSee('Terverifikasi')
            ->assertSee('webhook.test');
    }

    public function test_failed_webhook_processing_is_listed_for_follow_up(): void
    {
        PaymentNotification::create([
            'provider_event_id' => 'evt_fail_1',
            'provider_reference' => 'PS-FAIL-1',
            'event_type' => 'payment.paid',
            'signature_valid' => true,
            'processing_status' => 'amount_mismatch',
            'payload_redacted' => [],
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.settings.integrations'))
            ->assertOk()
            ->assertSee('amount_mismatch')
            ->assertSee('PS-FAIL-1');
    }
}
