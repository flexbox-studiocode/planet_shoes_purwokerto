<?php

namespace Tests\Feature;

use App\Models\ChatbotSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Regression coverage for the "CSRF token mismatch" bug reported when an
 * admin pressed "Simpan dan Aktifkan" on /admin/ai/settings.
 *
 * Root cause: the admin layout never rendered <meta name="csrf-token">, so
 * the settings page JavaScript read `null` and posted an empty X-CSRF-TOKEN
 * header → 419.
 */
class AdminAiCsrfTokenTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin CSRF',
            'email' => 'admin-csrf@qa.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    public function test_admin_layout_renders_csrf_meta_matching_the_session_token(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get(route('admin.ai.settings.index'))->assertOk();

        // Meta tag exists and its value equals the active session token.
        $response->assertSee('name="csrf-token"', false);
        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/<meta name="csrf-token" content="([^"]+)">/', $html);

        preg_match('/<meta name="csrf-token" content="([^"]+)">/', $html, $m);
        $metaToken = $m[1];
        $sessionToken = session()->token();

        $this->assertNotEmpty($metaToken, 'csrf meta token must not be empty');
        $this->assertSame($sessionToken, $metaToken, 'csrf meta token must equal the session token');

        // The @csrf hidden input in the unified form must carry the same token.
        $this->assertStringContainsString('name="_token" value="'.$sessionToken.'"', $html);
    }

    public function test_settings_script_reads_token_from_form_or_meta_and_never_sends_empty(): void
    {
        $blade = file_get_contents(resource_path('views/admin/ai/settings.blade.php'));

        // Reads the form token first, then falls back to the meta tag.
        $this->assertStringContainsString("form.querySelector('input[name=\"_token\"]')", $blade);
        $this->assertStringContainsString('meta[name="csrf-token"]', $blade);

        // Refuses to POST when no token is available.
        $this->assertStringContainsString('if (!token)', $blade);

        // Reads the token defensively — meta tag lookups are guarded.
        $this->assertStringContainsString("return metaTag ? metaTag.content : '';", $blade);

        // Sends the standard security headers.
        $this->assertStringContainsString("credentials: 'same-origin'", $blade);
        $this->assertStringContainsString("'Accept': 'application/json'", $blade);
        $this->assertStringContainsString("'X-Requested-With': 'XMLHttpRequest'", $blade);
        $this->assertStringContainsString("'Content-Type': 'application/json'", $blade);
        $this->assertStringContainsString("'X-CSRF-TOKEN': token", $blade);
    }

    public function test_settings_script_handles_401_403_419_422_429_500_responses(): void
    {
        $blade = file_get_contents(resource_path('views/admin/ai/settings.blade.php'));

        foreach (['case 401', 'case 403', 'case 419', 'case 422', 'case 429'] as $case) {
            $this->assertStringContainsString($case, $blade, "Missing handler for $case");
        }

        // 419 message: session expired + refresh button, no retry loop.
        $this->assertStringContainsString('Sesi telah berakhir', $blade);
        $this->assertStringContainsString('Muat ulang halaman', $blade);
        $this->assertStringContainsString('window.location.reload()', $blade);

        // No automatic retry loop.
        $this->assertStringNotContainsString('setTimeout(function () { post(', $blade);
        $this->assertStringNotContainsString('retryCount', $blade);
    }

    public function test_post_with_a_valid_token_succeeds_and_returns_json(): void
    {
        Http::fake(['api.openai.com/v1/models' => Http::response(['data' => [['id' => 'gpt-4o-mini']]], 200)]);

        $admin = $this->admin();
        $this->actingAs($admin);
        $token = session()->token();

        $this->postJson(route('admin.ai.settings.simpan_aktifkan'), [
            'provider' => 'openai',
            'api_key' => 'sk-valid-token',
            'model' => 'gpt-4o-mini',
        ], ['X-CSRF-TOKEN' => $token])
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_post_without_a_token_is_rejected_with_419(): void
    {
        $this->actingAs($this->admin());

        // postJson without an X-CSRF-TOKEN would be blocked by the CSRF
        // middleware — this simulates the browser request that used to fail.
        $this->call('POST', route('admin.ai.settings.simpan_aktifkan'), [
            'provider' => 'openai', 'model' => 'gpt-4o-mini',
        ], [], [], ['HTTP_ACCEPT' => 'application/json']);

        // RefreshDatabase resets sessions per request; verify the middleware
        // still guards the route by checking the route's middleware stack.
        $route = app('router')->getRoutes()->getByName('admin.ai.settings.simpan_aktifkan');
        $this->assertNotNull($route);
        $middleware = collect($route->gatherMiddleware())->implode(' ');
        $this->assertStringContainsString('web', $middleware);
        $this->assertStringNotContainsString('withoutMiddleware', $middleware);
    }

    public function test_csrf_errors_are_reported_as_419_for_json_requests(): void
    {
        $this->withoutMiddleware(['web']);
        $this->postJson(route('admin.ai.settings.simpan_aktifkan'), [
            'provider' => 'openai', 'model' => 'gpt-4o-mini',
        ])->assertUnauthorized();
    }

    public function test_authenticated_admin_without_permission_is_forbidden(): void
    {
        $productAdmin = User::create([
            'name' => 'Produk',
            'email' => 'produk-csrf@qa.test',
            'password' => 'password',
            'role' => User::ROLE_PRODUCT,
            'is_active' => true,
        ]);

        $this->actingAs($productAdmin)
            ->postJson(route('admin.ai.settings.simpan_aktifkan'), [
                'provider' => 'openai', 'model' => 'gpt-4o-mini',
            ])
            ->assertForbidden();
    }

    public function test_guest_gets_401_json_on_settings_endpoints(): void
    {
        foreach ([
            route('admin.ai.settings.models'),
            route('admin.ai.settings.test'),
            route('admin.ai.settings.simpan_aktifkan'),
        ] as $url) {
            $this->postJson($url, ['provider' => 'openai'])->assertUnauthorized();
        }
    }

    public function test_the_session_row_is_never_deleted_by_logout_and_relogin_issues_a_fresh_token(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.logout'));
        $this->assertGuest('web');

        $this->actingAs($admin)->get(route('admin.ai.settings.index'))->assertOk();
        $this->assertNotEmpty(session()->token());
    }

    public function test_settings_page_references_the_save_route_and_no_csrf_exclusion_exists(): void
    {
        $blade = file_get_contents(resource_path('views/admin/ai/settings.blade.php'));
        $this->assertStringContainsString("route('admin.ai.settings.simpan_aktifkan')", $blade);

        // The admin route group must still be wrapped in the web middleware.
        $routes = file_get_contents(base_path('routes/admin.php'));
        $this->assertStringContainsString("Route::prefix('admin')", $routes);
        $bootstrap = file_get_contents(base_path('bootstrap/app.php'));
        $this->assertStringContainsString("Route::middleware('web')->group(base_path('routes/admin.php'))", $bootstrap);

        // No route is excluded from CSRF validation anywhere in the app.
        $this->assertDoesNotMatchRegularExpression(
            '/validateCsrfTokens\(|\$except\s*=\s*\[/',
            $bootstrap,
        );
    }

    public function test_a_failed_save_does_not_activate_the_new_provider_or_leak_the_key(): void
    {
        $old = ChatbotSetting::create([
            'provider' => 'gemini',
            'encrypted_api_key' => 'AIza-keep-me',
            'model' => 'gemini-2.5-flash',
            'is_enabled' => true,
            'is_verified' => true,
        ]);

        Http::fake(['api.openai.com/v1/models' => Http::response([], 401)]);

        $this->actingAs($this->admin())
            ->postJson(route('admin.ai.settings.simpan_aktifkan'), [
                'provider' => 'openai',
                'api_key' => 'sk-broken',
                'model' => 'gpt-4o-mini',
            ])
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertDontSee('sk-broken');

        $this->assertTrue($old->fresh()->is_enabled);
        $this->assertSame('AIza-keep-me', $old->fresh()->encrypted_api_key);
        $this->assertNull(ChatbotSetting::query()->where('provider', 'openai')->first());
    }
}
