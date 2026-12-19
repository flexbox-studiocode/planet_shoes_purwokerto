<?php

namespace App\Providers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\SeoManager;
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
    }
}
