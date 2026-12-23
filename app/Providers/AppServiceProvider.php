<?php

namespace App\Providers;

use App\Enums\OrderStatus;
use App\Http\Controllers\Admin\ChatbotSettingsController;
use App\Models\ChatbotSetting;
use App\Models\Order;
use App\Services\SeoManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SeoManager::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('admin.layout', function ($view): void {
            $user = auth('web')->user();
            $view->with('adminOrderBadgeCount', $user?->canManage('view-orders')
                ? Order::whereIn('order_status', [
                    OrderStatus::PendingPayment, OrderStatus::Processing, OrderStatus::ReadyToShip,
                ])->count()
                : null);
        });

        View::composer('partials.footer', function ($view): void {
            $launcher = [
                'enabled' => true,
                'ai_active' => false,
                'name' => 'Planet AI',
                'label' => 'Tanya Planet AI',
                'greeting' => 'Butuh rekomendasi sepatu? Tanya Planet AI!',
                'welcome_message' => 'Halo! Saya Planet AI, asisten belanja Planet Shoes. Tanyakan rekomendasi sepatu, ukuran, stok, cabang, promo, atau status pesanan Anda.',
                'quick_prompts' => array_slice(ChatbotSetting::defaultQuickPrompts(), 0, 3),
                'url' => route('ai.chat'),
            ];

            try {
                if (Schema::hasTable('chatbot_settings')) {
                    $launcher = Cache::remember(ChatbotSettingsController::LAUNCHER_CACHE_KEY, 300, function (): array {
                        $config = ChatbotSetting::widgetConfig();

                        return [
                            'enabled' => $config['popup_enabled'],
                            'ai_active' => $config['is_active'],
                            'name' => $config['display_name'],
                            'label' => $config['popup_label'],
                            'greeting' => $config['popup_greeting'],
                            'welcome_message' => $config['welcome_message'],
                            'quick_prompts' => array_slice($config['quick_prompts'], 0, 3),
                            'url' => route('ai.chat'),
                        ];
                    });
                }
            } catch (\Throwable) {
                // Keep safe defaults when migrations have not run yet.
            }

            $view->with('chatbotLauncher', $launcher);
        });
    }
}
