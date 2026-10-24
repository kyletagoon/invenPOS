<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use App\Models\Product;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Auth;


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
        //
        Paginator::useBootstrapFive();

       Event::listen(Login::class, function (Login $event) {
        \App\Models\User::whereKey($event->user->getAuthIdentifier())
        ->update(['last_login_at' => now()]);

        });

        View::composer('layouts.bootstrap', function ($view) {
        $view->with('lowStockCount', Auth::check() ? Product::lowStock()->count() : 0);
        });
    }
}
