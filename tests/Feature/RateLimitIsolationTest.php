<?php

namespace Tests\Feature;

use App\Models\Customer;
use Tests\TestCase;

class RateLimitIsolationTest extends TestCase
{
    public function test_browsing_chatbot_status_does_not_exhaust_customer_login_rate_limit(): void
    {
        $customer = Customer::create([
            'name' => 'Rate Limit QA',
            'email' => 'ratelimit-'.bin2hex(random_bytes(4)).'@qa.test',
            'password' => 'Password!123',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // Simulate a shopper browsing 25 pages (each page polls /chatbot/status).
        for ($i = 0; $i < 25; $i++) {
            $this->getJson(route('chatbot.status'))->assertOk();
        }

        // First login attempt must succeed cleanly instead of returning HTTP 429.
        $this->post(route('customer.login.submit'), [
            'email' => $customer->email,
            'password' => 'Password!123',
        ])->assertRedirect(route('customer.profile'));
    }
}
