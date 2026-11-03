<?php

namespace App\Providers;

use App\Models\Product;
use Illuminate\Auth\Events\Login;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        Event::listen(Login::class, function (Login $event) {
            \App\Models\User::whereKey($event->user->getAuthIdentifier())
                ->update(['last_login_at' => now()]);
        });

        // Low-stock number in the menu. Remembered for 15 seconds so it is not counted on every page.
        View::composer('layouts.bootstrap', function ($view) {
            $count = Auth::check()
                ? Cache::remember('low_stock_count', 15, fn () => Product::lowStock()->count())
                : 0;

            $view->with('lowStockCount', $count);
        });
    }
}