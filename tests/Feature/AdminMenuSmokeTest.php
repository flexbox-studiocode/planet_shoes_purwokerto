<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\BranchSeeder;
use Tests\TestCase;

class AdminMenuSmokeTest extends TestCase
{
    public function test_admin_can_open_each_primary_cms_menu(): void
    {
        $this->seed(BranchSeeder::class);

        $admin = User::create([
            'name' => 'CMS Menu QA',
            'email' => 'cms-menu-qa@example.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->actingAs($admin);

        $routes = [
            'admin.dashboard',
            'admin.ai.conversations.index',
            'admin.ai.knowledge.index',
            'admin.ai.settings.index',
            'admin.backups.index',
            'admin.banners.index',
            'admin.branches.index',
            'admin.brands.index',
            'admin.categories.index',
            'admin.complaints.index',
            'admin.content.index',
            'admin.customers.index',
            'admin.events.index',
            'admin.inventory.index',
            'admin.members.index',
            'admin.notifications',
            'admin.orders.index',
            'admin.payment-methods.index',
            'admin.payments.index',
            'admin.instant.index',
            'admin.products.index',
            'admin.promotions.index',
            'admin.reports.index',
            'admin.returns.index',
            'admin.reviews.index',
            'admin.settings.index',
            'admin.settings.activity',
            'admin.settings.chatbot',
            'admin.settings.integrations',
            'admin.settings.roles',
            'admin.shipments.index',
            'admin.shipments.history',
        ];

        foreach ($routes as $routeName) {
            $response = $this->get(route($routeName));

            $this->assertTrue(
                $response->isOk(),
                "{$routeName} returned HTTP {$response->status()}",
            );
        }
    }
}
