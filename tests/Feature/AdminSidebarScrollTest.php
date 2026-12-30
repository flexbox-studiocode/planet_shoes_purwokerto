<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

/**
 * Admin sidebar scroll persistence (Milestone 2).
 *
 * The desktop sidebar scrolls independently (position: sticky; overflow-y:
 * auto), so a full page reload resets it to the top and the admin loses their
 * place in long menus. The layout ships an inline script that restores the
 * saved offset from sessionStorage before first paint and saves it on scroll.
 *
 * Server-side we can only verify the script ships on every admin page; the
 * restore/save behavior itself is a browser concern exercised by hand.
 */
class AdminSidebarScrollTest extends TestCase
{
    public function test_sidebar_scroll_persistence_script_present_on_admin_pages(): void
    {
        $admin = User::create([
            'name' => 'QA Scroll Admin',
            'email' => 'scroll-'.bin2hex(random_bytes(4)).'@qa.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
        $this->actingAs($admin);

        $response = $this->get(route('admin.dashboard'))->assertOk();

        // Restore runs inline (before paint) and targets the sticky sidebar.
        $response->assertSee("document.querySelector('.admin-sidebar')", false)
            ->assertSee('adminSidebarScroll', false)
            ->assertSee('sessionStorage.getItem', false)
            ->assertSee('sessionStorage.setItem', false)
            // The rAF-throttled scroll listener keeps writes cheap.
            ->assertSee('requestAnimationFrame', false)
            // pagehide covers the final frame before a navigation.
            ->assertSee('pagehide', false);
    }
}
