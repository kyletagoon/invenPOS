<?php

namespace Tests\Feature;

use App\Contracts\StockAlertDelivery;
use App\Mail\InstantStockAlert;
use App\Models\Product;
use App\Models\User;
use App\Notifications\Delivery\MailStockAlertDelivery;
use App\Services\StockAlertService;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Mockery;
use ReflectionProperty;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SolidStockDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        return Product::create([
            'p_name' => 'Alert fixture', 'p_quantity' => 6, 'reorder_level' => 5,
            'cost_price' => 20, 'selling_price' => 100, 'is_active' => true,
        ]);
    }

    private function delivery(): StockAlertDelivery
    {
        $fake = new class implements StockAlertDelivery
        {
            public array $sent = [];

            public function send(string $kind, array $item): void
            {
                $this->sent[] = [$kind, $item];
            }
        };
        $this->app->instance(StockAlertDelivery::class, $fake);

        return $fake;
    }

    /** Simulates HTTP after migrations; Laravel exposes no setter for this cached flag. */
    private function asHttp(callable $run): void
    {
        $flag = new ReflectionProperty($this->app, 'isRunningInConsole');
        $original = $flag->getValue($this->app);
        $flag->setValue($this->app, false);
        try {
            $run();
        } finally {
            $flag->setValue($this->app, $original);
        }
    }

    public function test_delivery_stays_deferred_and_thresholds_send_once_per_crossing(): void
    {
        $product = $this->product();
        $delivery = $this->delivery();
        $alerts = app(StockAlertService::class);
        $this->asHttp(function () use ($alerts, $product, $delivery) {
            DB::transaction(function () use ($alerts, $product) {
                $alerts->check($product, 6, 5);
                $alerts->check($product, 5, 4); // Already low: no second low alert.
                $alerts->check($product, 4, 0);
                $alerts->check($product, 0, 0); // Already empty: no second out alert.
            });
            $this->assertSame([], $delivery->sent);
            $this->app->terminate();
        });
        $this->assertSame(['low', 'out'], array_column($delivery->sent, 0));
        $this->assertSame([5, 0], array_column(array_column($delivery->sent, 1), 'qty'));
        $this->assertSame('Alert fixture', $delivery->sent[0][1]['name']);
    }

    public function test_rollback_discards_deferred_delivery(): void
    {
        $product = $this->product();
        $delivery = $this->delivery();
        $this->asHttp(function () use ($product) {
            DB::beginTransaction();
            app(StockAlertService::class)->check($product, 6, 5);
            DB::rollBack();
            $this->app->terminate();
        });
        $this->assertSame([], $delivery->sent);
    }

    public function test_console_and_inactive_product_changes_do_not_send(): void
    {
        $product = $this->product();
        $delivery = $this->delivery();
        app(StockAlertService::class)->check($product, 6, 5);
        $product->is_active = false;
        $this->asHttp(fn () => app(StockAlertService::class)->check($product, 6, 5));
        $this->app->terminate();
        $this->assertSame([], $delivery->sent);
    }

    public function test_failed_delivery_does_not_undo_the_stock_update(): void
    {
        $product = $this->product();
        $error = new RuntimeException('Test delivery failed');
        $delivery = Mockery::mock(StockAlertDelivery::class);
        $delivery->shouldReceive('send')->once()->with('low', Mockery::type('array'))->andThrow($error);
        $this->app->instance(StockAlertDelivery::class, $delivery);
        $handler = Mockery::mock(ExceptionHandler::class);
        $handler->shouldReceive('report')->once()->with($error);
        $this->app->instance(ExceptionHandler::class, $handler);
        $this->asHttp(function () use ($product) {
            DB::transaction(fn () => $product->update(['p_quantity' => 5]));
            $this->app->terminate();
        });
        $this->assertSame(5, $product->fresh()->p_quantity);
    }

    public function test_default_mail_delivery_sends_only_to_active_admin_addresses(): void
    {
        Mail::fake();
        $this->assertInstanceOf(MailStockAlertDelivery::class, app(StockAlertDelivery::class));
        foreach ([['admin', true], ['admin', false], ['employee', true]] as [$role, $active]) {
            Role::findOrCreate($role, 'web');
            $user = User::factory()->create();
            $user->forceFill(['is_active' => $active])->save();
            $user->assignRole($role);
            if ($role === 'admin' && $active) {
                $recipient = $user->email;
            }
        }
        app(StockAlertDelivery::class)->send('low', ['name' => 'Test item', 'qty' => 3]);
        Mail::assertSent(InstantStockAlert::class, fn ($mail) => $mail->kind === 'low' && count($mail->to) === 1 && $mail->hasTo($recipient));
        Mail::assertSentCount(1);
    }
}
