<?php

namespace Tests\Feature;

use App\Discounts\DiscountCreator;
use App\Discounts\DiscountRule;
use App\Discounts\FixedDiscount;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FactoryMethodCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_http_checkout_keeps_per_item_then_order_discount_and_retry_accounting(): void
    {
        Role::findOrCreate('admin', 'web');
        $user = User::factory()->create();
        $user->assignRole('admin');
        $product = Product::create(['p_name' => 'Factory item', 'p_quantity' => 10, 'cost_price' => 20, 'selling_price' => 100, 'is_active' => true]);
        $data = [
            'client_uuid' => (string) Str::uuid(),
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'discount_type' => 'fixed', 'discount_value' => 10]],
            'order_discount_type' => 'percent', 'order_discount_value' => 10,
            'payments' => [['method' => 'cash', 'amount' => 200]],
        ];
        $response = $this->actingAs($user)->postJson('/pos/checkout', $data)->assertOk()
            ->assertJsonPath('total', '162.00');
        parse_str(parse_url($response->json('receipt_url'), PHP_URL_QUERY), $receiptQuery);
        $this->assertSame('38', $receiptQuery['change']);
        $this->postJson('/pos/checkout', $data)->assertOk()->assertJsonPath('receipt_no', $response->json('receipt_no'));
        $this->assertSame(1, Sale::count());
        $sale = Sale::firstOrFail();
        $this->assertSame(180.0, (float) $sale->subtotal);
        $this->assertSame(18.0, (float) $sale->discount);
        $this->assertSame(162.0, (float) $sale->total);
        $this->assertSame(0.0, (float) $sale->vat_amount);
        $this->assertSame(20.0, (float) $sale->items->sole()->discount);
        $this->assertSame(162.0, (float) $sale->payments->sole()->amount);
        $this->assertSame(8, $product->fresh()->p_quantity);
        $this->assertSame(1, StockMovement::where('movement_type', 'sale')->count());
        $this->assertSame(-2, StockMovement::where('movement_type', 'sale')->sole()->quantity_change);
    }

    public function test_new_concrete_creator_works_through_checkout_without_changing_dispatch(): void
    {
        $creator = new class extends DiscountCreator
        {
            public array $values = [];

            public function type(): string
            {
                return 'test-double-fixed';
            }

            public function create(float $value): DiscountRule
            {
                $this->values[] = $value;

                return new FixedDiscount($value * 2);
            }
        };
        $this->app->instance('test.factory-method-creator', $creator);
        $this->app->tag(['test.factory-method-creator'], 'discount.creators');
        $product = Product::create(['p_name' => 'Extension item', 'p_quantity' => 10, 'selling_price' => 100, 'cost_price' => 20, 'is_active' => true]);
        $sale = app(CheckoutService::class)->checkout(User::factory()->create(), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'order_discount_type' => 'test-double-fixed', 'order_discount_value' => 5,
            'payments' => [['method' => 'cash', 'amount' => 100]],
        ]);
        $this->assertSame([5.0], $creator->values);
        $this->assertSame(10.0, (float) $sale->discount);
        $this->assertSame(90.0, (float) $sale->total);
        $this->assertSame(90.0, (float) $sale->payments->sole()->amount);
        $this->assertSame(9, $product->fresh()->p_quantity);
    }
}
