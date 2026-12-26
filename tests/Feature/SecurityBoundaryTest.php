<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Services\Chatbot\ChatbotDns;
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
    private function signInAdmin(): void
    {
        $this->actingAs(User::create([
            'name' => 'QA', 'email' => 'staff@example.test', 'password' => 'FixtureOnly123!',
            'role' => User::ROLE_ADMIN, 'is_active' => true,
        ]), 'web');
    }

    public function test_storefront_and_admin_encode_product_labels(): void
    {
        $label = 'QA <label> & "Shoe"';
        $category = Category::create(['name' => 'QA', 'slug' => 'qa', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id, 'name' => $label, 'slug' => 'qa-shoe', 'status' => 'active',
        ]);
        $product->variants()->create([
            'sku' => 'QA-42', 'size' => '42', 'color' => 'Black', 'price' => '500000.00', 'is_active' => true,
        ]);
        $this->get(route('product', $product->slug))->assertOk()->assertSee($label)->assertDontSee($label, false);

        $this->signInAdmin();
        $this->get(route('admin.products.index', ['q' => $label]))->assertOk()
            ->assertSee('<strong>'.e($label).'</strong>', false)
            ->assertSee('value="'.e($label).'"', false)
            ->assertDontSee($label, false);
    }

    public function test_admin_product_and_order_filters_use_bindings(): void
    {
        $this->signInAdmin();
        foreach (['admin.products.index', 'admin.orders.index'] as $route) {
            $this->assertSearchBindings($route);
        }
    }

    public function test_catalog_uses_a_bound_parameter_for_search_text(): void
    {
        $this->assertSearchBindings('catalog');
        $this->assertSearchBindings('catalog', 'category');
        $this->assertSearchBindings('catalog', 'brand');
        $this->getJson(route('catalog', ['sort' => 'QA unknown']))->assertUnprocessable()->assertJsonValidationErrors('sort');
    }

    private function assertSearchBindings(string $route, string $filter = 'q'): void
    {
        $term = "QA O'Neil & Co";
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries, $term, $filter) {
            if (in_array($filter === 'q' ? '%'.$term.'%' : $term, $query->bindings, true)) {
                $queries[] = $query->sql;
            }
        });
        $this->get(route($route, [$filter => $term]))->assertOk();
        $this->assertNotEmpty($queries);
        foreach ($queries as $sql) {
            $this->assertStringNotContainsString($term, $sql);
        }
    }

    public function test_ai_client_rejects_local_dns_answers_before_dispatch(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        foreach ([[], ['127.0.0.1'], ['::1'], ['93.184.216.34', '10.0.0.1']] as $answers) {
            $this->fakeDns($answers);
            foreach ($this->providers() as $provider) {
                $this->assertFalse(app($provider)->testConnection('fixture', null, 'https://qa.example.test/v1'), $provider);
            }
        }
        Http::assertNothingSent();
    }

    private function providers(): array
    {
        return [ClaudeProvider::class, DeepSeekProvider::class, GeminiProvider::class, OpenAiCompatibleProvider::class, OpenAiProvider::class];
    }

    private function fakeDns(array $answers): void
    {
        $this->app->instance(ChatbotDns::class, new class($answers) extends ChatbotDns
        {
            public function __construct(private array $answers) {}

            public function addresses(string $host): array
            {
                return $this->answers;
            }
        });
    }

    public function test_ai_transport_pins_the_checked_address_and_keeps_the_hostname(): void
    {
        Http::preventStrayRequests();
        Http::fake(function ($request, $options) {
            $this->assertSame('qa.example.test', parse_url($request->url(), PHP_URL_HOST));
            $this->assertSame(['qa.example.test:8443:[2606:4700:4700::1111]'], $options['curl'][CURLOPT_RESOLVE]);
            $this->assertSame('', $options['curl'][CURLOPT_PROXY]);
            $this->assertTrue($options['curl'][CURLOPT_FRESH_CONNECT]);

            return Http::response([]);
        });
        $this->fakeDns(['2606:4700:4700::1111']);
        $this->assertTrue(app(OpenAiCompatibleProvider::class)->testConnection('fixture', null, 'https://qa.example.test:8443/v1'));
        Http::assertSentCount(1);
    }

    public function test_ai_client_disables_automatic_redirects(): void
    {
        Http::preventStrayRequests();
        Http::fake(function ($request, $options) {
            $this->assertFalse($options['allow_redirects'] ?? null);

            return Http::response(['data' => []]);
        });

        foreach ($this->providers() as $provider) {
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
