<?php

namespace Tests\Feature;

use App\Models\Exchange;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ExchangeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExchangeTest extends TestCase
{
    use RefreshDatabase;

    private function cashier(): User
    {
        Role::findOrCreate('admin', 'web');
        $user = User::factory()->create(['username' => 'exchange-test', 'must_change_password' => false]);
        $user->assignRole('admin');

        return $user;
    }

    private function product(float $price, int $stock = 10): Product
    {
        return Product::create(['p_name' => 'Test product', 'selling_price' => $price, 'p_quantity' => $stock, 'is_active' => true]);
    }

    private function sale(User $user, Product $product, int $quantity): Sale
    {
        $sale = Sale::create(['receipt_no' => 'R-000001', 'user_id' => $user->id,
            'subtotal' => $product->selling_price * $quantity, 'total' => $product->selling_price * $quantity,
            'status' => Sale::STATUS_COMPLETED]);
        $sale->items()->create(['product_id' => $product->id, 'p_name' => $product->p_name,
            'quantity' => $quantity, 'unit_price' => $product->selling_price, 'unit_cost' => 0,
            'discount' => 0, 'line_total' => $product->selling_price * $quantity]);

        return $sale;
    }

    public function test_receipt_lookup_renders_product_grid_with_current_pricing_and_stock(): void
    {
        $user = $this->cashier();
        $original = $this->product(100);
        $sale = $this->sale($user, $original, 2);
        $original->update(['selling_price' => 150]);
        $replacement = $this->product(100, 3);
        $unavailable = $this->product(100, 0);
        $this->actingAs($user)->get(route('exchange.index', ['receipt' => $sale->receipt_no]))
            ->assertOk()->assertSee('replacementGrid')->assertSee('Items being returned')
            ->assertSee('Exchange all returnable items')->assertSee('Include this item')->assertSee('placeholder="Qty"', false)
            ->assertDontSee('Choose an eligible replacement')
            ->assertViewHas('products', function ($products) use ($original, $replacement, $unavailable) {
                $byId = $products->keyBy('id');

                return (float) $byId[$original->id]['price'] === 150.0
                    && $byId[$replacement->id]['stock'] === 3 && ! $byId->has($unavailable->id);
            });
        $this->actingAs($user)->get(route('exchange.index'))->assertOk()->assertDontSee('id="replacementGrid"', false);
    }

    public function test_idle_logout_redirects_to_login(): void
    {
        $this->actingAs($this->cashier())->post(route('logout'), ['session_expired' => true])
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_multiple_replacements_and_partial_returns_are_recorded_per_exchange(): void
    {
        $user = $this->cashier();
        $original = $this->product(100);
        $sale = $this->sale($user, $original, 3);
        $a = $this->product(100);
        $b = $this->product(100);
        $service = app(ExchangeService::class);
        $returns = [$sale->items->first()->id => ['quantity' => 2, 'condition' => 'good']];
        $exchange = $service->process($user, $sale, $returns, [
            ['sale_item_id' => $sale->items->first()->id, 'product_id' => $a->id, 'quantity' => 1], ['sale_item_id' => $sale->items->first()->id, 'product_id' => $b->id, 'quantity' => 1],
        ], 'Wrong size');

        $this->assertSame(12, $original->fresh()->p_quantity);
        $this->assertSame(9, $a->fresh()->p_quantity);
        $this->assertSame(1, $service->returnableLines($sale)[0]['left']);
        $second = $service->process($user, $sale, [$sale->items->first()->id => ['quantity' => 1]], [
            ['sale_item_id' => $sale->items->first()->id, 'product_id' => $a->id, 'quantity' => 1],
        ], null);
        $this->assertCount(2, StockMovement::where('exchange_id', $exchange->id)->get());
        $this->assertCount(1, StockMovement::where('exchange_id', $second->id)->get());
        $this->actingAs($user)->get(route('exchange.memo', $exchange))->assertOk()->assertSee('x1')
            ->assertViewHas('givenItems', fn ($items) => $items->count() === 2 && abs($items->sum('quantity_change')) === 2);
    }

    public function test_returning_and_replacing_the_same_product_preserves_stock(): void
    {
        $user = $this->cashier();
        $product = $this->product(100);
        $sale = $this->sale($user, $product, 1);
        $product->update(['selling_price' => 150]);
        app(ExchangeService::class)->process($user, $sale, [$sale->items->first()->id => ['quantity' => 1]], [
            ['sale_item_id' => $sale->items->first()->id, 'product_id' => $product->id, 'quantity' => 1],
        ], null, ['method' => 'cash', 'amount' => 50]);
        $this->assertSame(10, $product->fresh()->p_quantity);
    }

    public function test_duplicate_replacement_rows_cannot_bypass_stock_limits(): void
    {
        $user = $this->cashier();
        $original = $this->product(100);
        $sale = $this->sale($user, $original, 2);
        $replacement = $this->product(100, 1);
        try {
            app(ExchangeService::class)->process($user, $sale, [$sale->items->first()->id => ['quantity' => 2]], [
                ['sale_item_id' => $sale->items->first()->id, 'product_id' => $replacement->id, 'quantity' => 1], ['sale_item_id' => $sale->items->first()->id, 'product_id' => $replacement->id, 'quantity' => 1],
            ], null);
            $this->fail('Insufficient stock should fail.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Not enough stock', $e->getMessage());
        }
        $this->assertSame(1, $replacement->fresh()->p_quantity);
        $this->assertSame(0, Exchange::count());
    }

    public function test_multiple_return_lines_can_be_exchanged_together_with_damaged_stock_kept_out(): void
    {
        $user = $this->cashier();
        $original = $this->product(50);
        $damaged = $this->product(50);
        $sale = $this->sale($user, $original, 1);
        $sale->update(['subtotal' => 100, 'total' => 100]);
        $second = $sale->items()->create(['product_id' => $damaged->id, 'p_name' => $damaged->p_name,
            'quantity' => 1, 'unit_price' => 50, 'unit_cost' => 0, 'discount' => 0, 'line_total' => 50]);
        $replacement = $this->product(50);
        app(ExchangeService::class)->process($user, $sale, [
            $sale->items->first()->id => ['quantity' => 1, 'condition' => 'good'],
            $second->id => ['quantity' => 1, 'condition' => 'damaged'],
        ], [['sale_item_id' => $sale->items->first()->id, 'product_id' => $replacement->id, 'quantity' => 1],
            ['sale_item_id' => $second->id, 'product_id' => $replacement->id, 'quantity' => 1]], null);

        $this->assertSame(11, $original->fresh()->p_quantity);
        $this->assertSame(10, $damaged->fresh()->p_quantity);
        $this->assertSame(8, $replacement->fresh()->p_quantity);
        $this->assertDatabaseHas('damaged_items', ['product_id' => $damaged->id, 'quantity' => 1]);
        $this->assertSame([], app(ExchangeService::class)->returnableLines($sale->fresh('items')));
    }

    public function test_different_product_matches_discounted_paid_price_and_receipt_shows_rules(): void
    {
        $user = $this->cashier();
        $original = $this->product(100);
        $sale = $this->sale($user, $original, 1);
        $sale->update(['discount' => 20, 'total' => 80]);
        $replacement = $this->product(80);
        app(ExchangeService::class)->process($user, $sale, [$sale->items->first()->id => ['quantity' => 1]], [
            ['sale_item_id' => $sale->items->first()->id, 'product_id' => $replacement->id, 'quantity' => 1],
        ], null);
        $this->assertSame(9, $replacement->fresh()->p_quantity);
        $this->actingAs($user)->get(route('pos.receipt', $sale))->assertOk()
            ->assertSee('No refunds or unused credit')->assertSee('Pay any difference in value')
            ->assertSee('Current prices apply to all replacements');
        $user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin', 'web'));
        $this->get(route('receipts.index'))->assertOk()->assertSee($sale->receipt_no)
            ->assertDontSee('data-sale-id="'.$sale->id.'"', false);
    }

    public function test_equal_value_basket_allows_different_replacement_quantities(): void
    {
        $user = $this->cashier();
        $sale = $this->sale($user, $this->product(100), 1);
        $a = $this->product(40);
        $b = $this->product(60);
        app(ExchangeService::class)->process($user, $sale, [$sale->items->first()->id => ['quantity' => 1]], [
            ['sale_item_id' => $sale->items->first()->id, 'product_id' => $a->id, 'quantity' => 1],
            ['sale_item_id' => $sale->items->first()->id, 'product_id' => $b->id, 'quantity' => 1],
        ], null);
        $this->assertEquals(0, Exchange::firstOrFail()->top_up_amount);
        $this->assertSame(2, Exchange::firstOrFail()->replacements->sum('quantity'));
    }

    public function test_higher_value_basket_requires_topup_payment(): void
    {
        $user = $this->cashier();
        $sale = $this->sale($user, $this->product(100), 1);
        $replacement = $this->product(100);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('payment method for the exchange top-up');
        app(ExchangeService::class)->process($user, $sale, [$sale->items->first()->id => ['quantity' => 1]], [
            ['sale_item_id' => $sale->items->first()->id, 'product_id' => $replacement->id, 'quantity' => 2],
        ], null);
    }

    public function test_basket_replacements_do_not_need_per_line_mapping(): void
    {
        $user = $this->cashier();
        $sale = $this->sale($user, $this->product(100), 1);
        $replacement = $this->product(100);
        app(ExchangeService::class)->process($user, $sale, [$sale->items->first()->id => ['quantity' => 1]], [
            ['product_id' => $replacement->id, 'quantity' => 1],
        ], null);
        $this->assertSame(1, Exchange::count());
    }

    public function test_unequal_totals_roll_back_the_exchange(): void
    {
        $user = $this->cashier();
        $original = $this->product(100);
        $sale = $this->sale($user, $original, 1);
        $replacement = $this->product(90);
        try {
            app(ExchangeService::class)->process($user, $sale, [$sale->items->first()->id => ['quantity' => 1]], [
                ['sale_item_id' => $sale->items->first()->id, 'product_id' => $replacement->id, 'quantity' => 1],
            ], null);
            $this->fail('Unequal totals should fail.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('at least the original amount paid', $e->getMessage());
        }
        $this->assertSame(10, $original->fresh()->p_quantity);
        $this->assertSame(0, Exchange::count());
    }
}
