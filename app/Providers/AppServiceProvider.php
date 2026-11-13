<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator; // <-- ADD THIS
use App\Models\Product;
use App\Observers\ProductStockObserver;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // THIS TELLS LARAVEL TO USE BOOTSTRAP FOR PAGINATION
        Paginator::useBootstrapFive();

        // Required for email alerts
        Product::observe(ProductStockObserver::class);
    }
}