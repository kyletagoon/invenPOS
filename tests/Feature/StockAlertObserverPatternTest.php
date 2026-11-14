<?php

namespace Tests\Feature;

use App\Contracts\StockAlertDelivery;
use App\Contracts\StockAlertObserver;
use App\Events\StockThresholdReached;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use RuntimeException;
use Tests\TestCase;

class StockAlertObserverPatternTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        return Product::create([
            'p_name' => 'Observer fixture', 'p_quantity' => 6, 'reorder_level' => 5,
            'cost_price' => 20, 'selling_price' => 100, 'is_active' => true,
        ]);
    }

    private function asHttp(callable $run): void
    {
        // Set after migrations; Laravel's test application normally runs as console.
        $flag = new ReflectionProperty($this->app, 'isRunningInConsole');
        $original = $flag->getValue($this->app);
        $flag->setValue($this->app, false);
        try {
            $run();
        } finally {
            $flag->setValue($this->app, $original);
        }
    }

    public function test_real_product_change_notifies_email_log_and_an_extension_after_commit_and_termination(): void
    {
        $product = $this->product();
        $calls = [];
        $delivery = Mockery::mock(StockAlertDelivery::class);
        $delivery->shouldReceive('send')->once()->with('low', Mockery::on(fn ($item) => $item['qty'] === 5 && $item['sku'] === $product->sku))
            ->andReturnUsing(function () use (&$calls) {
                $calls[] = 'email';
            });
        $logger = Mockery::mock(LoggerInterface::class);
        $logger->shouldReceive('info')->once()->with('Stock threshold crossed', [
            'product_id' => $product->id, 'sku' => $product->sku, 'kind' => 'low', 'old_quantity' => 6, 'new_quantity' => 5,
        ])->andReturnUsing(function () use (&$calls) {
            $calls[] = 'log';
        });
        $this->app->instance(StockAlertDelivery::class, $delivery);
        $this->app->instance(LoggerInterface::class, $logger);
        $extra = new class implements StockAlertObserver
        {
            public array $events = [];

            public function update(StockThresholdReached $event): void
            {
                $this->events[] = $event;
            }
        };
        $this->app->instance('test.stock-alert-observer', $extra);
        $this->app->tag(['test.stock-alert-observer'], 'stock.alert-observers');
        $this->asHttp(function () use ($product, &$calls, $extra) {
            DB::transaction(function () use ($product, &$calls, $extra) {
                $product->update(['p_quantity' => 5]);
                $this->assertSame([], $calls);
                $this->assertSame([], $extra->events);
            });
            $this->assertSame([], $calls);
            $this->app->terminate();
        });
        $this->assertSame(['email', 'log'], $calls);
        $this->assertCount(1, $extra->events);
        $this->assertSame($product->id, $extra->events[0]->productId);
        $this->assertSame(5, $extra->events[0]->newQuantity);
        $this->assertSame(0, StockMovement::count()); // No duplicate inventory ledger entry.
    }

    public function test_rolled_back_change_does_not_email_or_log(): void
    {
        $product = $this->product();
        $delivery = Mockery::mock(StockAlertDelivery::class);
        $delivery->shouldNotReceive('send');
        $logger = Mockery::mock(LoggerInterface::class);
        $logger->shouldNotReceive('info');
        $this->app->instance(StockAlertDelivery::class, $delivery);
        $this->app->instance(LoggerInterface::class, $logger);
        $this->asHttp(function () use ($product) {
            DB::beginTransaction();
            $product->update(['p_quantity' => 5]);
            DB::rollBack();
            $this->app->terminate();
        });
        $this->assertSame(6, $product->fresh()->p_quantity);
    }

    public static function failingObservers(): array
    {
        return ['email fails' => ['email'], 'logger fails' => ['log']];
    }

    #[DataProvider('failingObservers')]
    public function test_failed_observer_does_not_block_the_other_or_undo_stock(string $failing): void
    {
        $product = $this->product();
        $error = new RuntimeException('Test '.$failing.' observer failure');
        $delivery = Mockery::mock(StockAlertDelivery::class);
        $send = $delivery->shouldReceive('send')->once()->with('low', Mockery::type('array'));
        $logger = Mockery::mock(LoggerInterface::class);
        $log = $logger->shouldReceive('info')->once()->with('Stock threshold crossed', Mockery::type('array'));
        if ($failing === 'email') {
            $send->andThrow($error);
        } else {
            $log->andThrow($error);
        }
        $handler = Mockery::mock(ExceptionHandler::class);
        $handler->shouldReceive('report')->once()->with($error);
        $this->app->instance(ExceptionHandler::class, $handler);
        $this->app->instance(StockAlertDelivery::class, $delivery);
        $this->app->instance(LoggerInterface::class, $logger);
        $this->asHttp(function () use ($product) {
            DB::transaction(fn () => $product->update(['p_quantity' => 5]));
            $this->app->terminate();
        });
        $this->assertSame(5, $product->fresh()->p_quantity);
    }
}
