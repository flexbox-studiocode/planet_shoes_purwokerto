<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Services\Chatbot\Providers\ClaudeProvider;
use App\Services\Chatbot\Providers\DeepSeekProvider;
use App\Services\Chatbot\Providers\GeminiProvider;
use App\Services\Chatbot\Providers\OpenAiCompatibleProvider;
use App\Services\Chatbot\Providers\OpenAiProvider;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SecurityBoundaryTest extends TestCase
{
    public function test_catalog_uses_a_bound_parameter_for_search_text(): void
    {
        $term = "QA O'Neil & Co";
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries, $term) {
            if (in_array('%'.$term.'%', $query->bindings, true)) {
                $queries[] = $query->sql;
            }
        });
        $this->get(route('catalog', ['q' => $term]))->assertOk();
        $this->assertNotEmpty($queries);
        foreach ($queries as $sql) {
            $this->assertStringNotContainsString($term, $sql);
        }
    }

    public function test_ai_client_disables_automatic_redirects(): void
    {
        Http::preventStrayRequests();
        Http::fake(function ($request, $options) {
            $this->assertFalse($options['allow_redirects'] ?? null);

            return Http::response(['data' => []]);
        });

        foreach ([ClaudeProvider::class, DeepSeekProvider::class, GeminiProvider::class, OpenAiCompatibleProvider::class, OpenAiProvider::class] as $provider) {
            $this->assertTrue(app($provider)->testConnection('fixture', null, 'https://qa.example.test/v1'), $provider);
        }
        Http::assertSentCount(5);
    }

    public function test_guest_history_belongs_to_one_session(): void
    {
        $id = $this->postJson(route('chatbot.message'), ['message' => 'QA <size> & "color"'])
            ->assertOk()->json('conversation_id');
        $this->get(route('ai.chat'))->assertOk()
            ->assertSee('QA <size> & "color"')->assertDontSee('QA <size>', false)
            ->assertViewHas('conversation', fn ($chat) => $chat?->id === $id);
        session()->invalidate();
        $this->get(route('ai.chat'))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertDontSee('QA <size> & "color"');
    }

    public function test_profile_email_change_requires_new_verification(): void
    {
        Queue::fake();
        $customer = Customer::create([
            'name' => 'QA', 'email' => 'qa@example.test', 'password' => 'TestOnly123!',
            'email_verified_at' => now(), 'is_active' => true,
        ]);
        $this->actingAs($customer, 'customer')->put(route('customer.profile.update'), [
            'name' => 'QA', 'email' => 'new@example.test',
        ])->assertSessionHasErrors('email');
        $this->assertSame('qa@example.test', $customer->refresh()->email);
        $this->actingAs($customer, 'customer')->put(route('customer.profile.update'), [
            'name' => 'QA', 'email' => 'new@example.test', 'current_password' => 'TestOnly123!',
        ])->assertRedirect(route('customer.verify.show'));
        $this->assertSame('new@example.test', $customer->refresh()->email);
        $this->assertFalse($customer->hasVerifiedEmail());
        $this->get(route('customer.profile'))->assertRedirect(route('customer.verify.show'));
    }

    public function test_verified_customer_cannot_use_registration_correction(): void
    {
        Queue::fake();
        $customer = Customer::create([
            'name' => 'QA', 'email' => 'qa@example.test', 'password' => 'TestOnly123!',
            'email_verified_at' => now(), 'is_active' => true,
        ]);
        $this->actingAs($customer, 'customer')->post(route('customer.verify.email'), [
            'email' => 'new@example.test',
        ])->assertForbidden();
        $this->assertSame('qa@example.test', $customer->refresh()->email);
    }
}
