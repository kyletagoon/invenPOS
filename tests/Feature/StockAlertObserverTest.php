<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Observers\ProductStockObserver;
use App\Services\StockAlertService;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class StockAlertObserverTest extends TestCase
{
    public function test_threshold_change_delegates_once_without_sending_synchronous_email(): void
    {
        Mail::fake();
        $product = new Product(['p_name' => 'Test product', 'p_quantity' => 6, 'reorder_level' => 5]);
        $product->syncOriginal();
        $product->p_quantity = 5;
        $product->syncChanges();
        $alerts = Mockery::mock(StockAlertService::class);
        $alerts->shouldReceive('check')->once()->with($product, 6, 5);

        (new ProductStockObserver($alerts))->updated($product);

        Mail::assertNothingSent();
    }
}
