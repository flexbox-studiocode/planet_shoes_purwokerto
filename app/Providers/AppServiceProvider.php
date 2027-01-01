<?php

namespace App\Providers;

use App\Enums\OrderStatus;
use App\Http\Controllers\Admin\ChatbotSettingsController;
use App\Models\ChatbotSetting;
use App\Models\Order;
use App\Services\Branch\BranchContext;
use App\Services\Branch\BranchScope;
use App\Services\Maps\MapConfigService;
use App\Services\Notifications\CustomerNotificationService;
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
        $this->app->singleton(BranchContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('admin.layout', function ($view): void {
            $user = auth('web')->user();
            $branchId = $user ? app(BranchScope::class)->activeBranchId(request(), $user) : null;
            $view->with('adminOrderBadgeCount', $user?->canManage('view-orders')
                ? Order::query()
                    ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                    ->whereIn('order_status', [
                        OrderStatus::PendingPayment, OrderStatus::Processing, OrderStatus::ReadyToShip,
                    ])->count()
                : null);
        });

        View::composer('partials.footer', function ($view): void {
            $launcher = [
                'enabled' => true,
                'ai_active' => false,
                'name' => 'Planet AI',
                'label' => 'Butuh bantuan?',
                'greeting' => 'Butuh bantuan? Tanya Planet AI!',
                'welcome_message' => 'Halo! Selamat datang di Planet Shoes.\n\nAda yang bisa saya bantu? Saya siap membantu mencari produk, mengecek ukuran dan stok, serta memberikan informasi layanan Planet Shoes.',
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

        View::composer('partials.head', function ($view): void {
            if (request()->is('akun', 'akun/*', 'checkout', 'checkout/*')) {
                $view->with('mapClientConfig', app(MapConfigService::class)->clientConfig());
            }
        });

        View::composer('partials.header', function ($view): void {
            $customer = auth('customer')->user();
            if (! $customer) {
                $view->with([
                    'headerNotifications' => collect(),
                    'headerUnreadNotifications' => 0,
                    'pendingNotificationToast' => null,
                ]);

                return;
            }

            $service = app(CustomerNotificationService::class);
            if (! $service->tableReady()) {
                $view->with([
                    'headerNotifications' => collect(),
                    'headerUnreadNotifications' => 0,
                    'pendingNotificationToast' => null,
                ]);

                return;
            }

            $view->with([
                'headerNotifications' => $service->recentFor($customer, 10),
                'headerUnreadNotifications' => $service->unreadCountFor($customer),
                'pendingNotificationToast' => $service->pendingToastFor($customer),
            ]);
        });
    }
}
