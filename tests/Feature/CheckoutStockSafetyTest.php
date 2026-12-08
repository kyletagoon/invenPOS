<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CheckoutStockSafetyTest extends TestCase
{
    use RefreshDatabase;

    private function cashier(): User
    {
        Role::findOrCreate('employee', 'web');
        $user = User::factory()->create();
        $user->assignRole('employee');

        return $user;
    }

    private function product(): Product
    {
        return Product::create(['p_name' => 'Last item', 'selling_price' => 100, 'cost_price' => 20,
            'p_quantity' => 1, 'is_active' => true]);
    }

    private function cart(Product $product): array
    {
        return ['items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 100]]];
    }

    public function test_checkout_receipt_numbers_fit_the_database_column(): void
    {
        $initial = null;
        Sale::creating(function (Sale $sale) use (&$initial) {
            $initial = $sale->receipt_no;
        });
        $this->actingAs($this->cashier())->postJson('/pos/checkout', $this->cart($this->product()))->assertOk();
        $this->assertNotNull($initial);
        $this->assertLessThanOrEqual(30, strlen($initial));
        $this->assertMatchesRegularExpression('/^R-\d{8}-C-\d{4,}$/', Sale::sole()->receipt_no);
    }

    public function test_repeated_cart_product_cannot_sell_last_unit_twice(): void
    {
        $user = $this->cashier();
        $product = $this->product();
        $cart = $this->cart($product);
        $cart['items'][] = $cart['items'][0];
        $cart['payments'][0]['amount'] = 200;
        $this->actingAs($user)->postJson('/pos/checkout', $cart)->assertUnprocessable();
        $this->assertSame(1, $product->fresh()->p_quantity);
        $this->assertSame(0, Sale::count());
        $this->assertSame(0, StockMovement::count());
    }

    public function test_checkout_service_also_rejects_duplicate_lines_before_changing_stock(): void
    {
        $user = $this->cashier();
        $product = $this->product();
        $cart = $this->cart($product);
        $cart['items'][] = $cart['items'][0];
        $cart['items'][1]['product_id'] = '0'.$product->id;
        $cart['payments'][0]['amount'] = 200;
        try {
            app(CheckoutService::class)->checkout($user, $cart);
            $this->fail('Duplicate product lines must be rejected.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('items', $error->errors());
        }
        $this->assertSame(1, $product->fresh()->p_quantity);
        $this->assertSame(0, Sale::count());
    }

    public function test_product_deactivated_after_loading_pos_cannot_be_sold(): void
    {
        $product = $this->product();
        $product->update(['is_active' => false]);
        $this->actingAs($this->cashier())->postJson('/pos/checkout', $this->cart($product))->assertUnprocessable();
        $this->assertSame(1, $product->fresh()->p_quantity);
        $this->assertSame(0, Sale::count());
    }

    public function test_second_cashier_with_stale_cart_cannot_buy_sold_out_item(): void
    {
        $first = $this->cashier();
        $second = $this->cashier();
        $product = $this->product();
        $cart = $this->cart($product);
        $this->actingAs($first)->postJson('/pos/checkout', $cart)->assertOk();
        $this->actingAs($second)->postJson('/pos/checkout', $cart)->assertUnprocessable();
        $this->assertSame(0, $product->fresh()->p_quantity);
        $this->assertSame(1, Sale::count());
        $this->assertSame(1, StockMovement::where('movement_type', 'sale')->count());
    }
}
