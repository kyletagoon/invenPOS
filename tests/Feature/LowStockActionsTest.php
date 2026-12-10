<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LowStockActionsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role));

        return $user;
    }

    private function product(): Product
    {
        return Product::create(['p_name' => 'Low stock shirt', 'p_quantity' => 2, 'reorder_level' => 5,
            'selling_price' => 100, 'cost_price' => 40, 'is_active' => true]);
    }

    public function test_staff_get_a_working_restock_request_without_edit_permission_or_immediate_stock_changes(): void
    {
        $staff = $this->user('employee');
        $product = $this->product();
        $url = route('products.index', ['q' => $product->sku, 'restock' => $product->id]);
        $this->actingAs($staff)->get('/low-stock')->assertOk()->assertSee('Request restock')
            ->assertSee($url)->assertDontSee(route('products.edit', $product), false)->assertDontSee('Edit product');
        $this->get($url)->assertOk()->assertSee('id="restockForm"', false)->assertSee('Request restock');
        $this->get(route('products.edit', $product))->assertForbidden();
        $this->from($url)->post(route('products.add-stock', $product), ['quantity' => 3, 'reorder_level' => 999, 'notes' => 'Supplier delivery'])
            ->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertEquals(2, $product->fresh()->p_quantity);
        $this->assertEquals(5, $product->fresh()->reorder_level);
        $this->assertDatabaseHas('stock_requests', ['product_id' => $product->id, 'requested_by' => $staff->id, 'quantity_change' => 3, 'status' => 'pending']);
    }

    public function test_admin_can_add_stock_and_has_a_secondary_edit_product_action(): void
    {
        $admin = $this->user('admin');
        $product = $this->product();
        $this->actingAs($admin)->get('/low-stock')->assertOk()->assertSee('Add stock')->assertSee('Edit product')
            ->assertSee(route('products.edit', $product), false)->assertDontSee('Request restock');
        $this->post(route('products.add-stock', $product), ['quantity' => 3, 'reorder_level' => 5])->assertSessionHasNoErrors();
        $this->assertEquals(5, $product->fresh()->p_quantity);
        $this->assertDatabaseCount('stock_requests', 0);
    }

    public function test_products_requiring_initial_approval_cannot_be_restocked_from_low_stock(): void
    {
        $staff = $this->user('employee');
        $product = $this->product();
        StockRequest::create(['product_id' => $product->id, 'requested_by' => $staff->id,
            'quantity_change' => 2, 'is_new_product' => true, 'status' => 'pending']);
        $this->actingAs($staff)->get('/low-stock')->assertOk()->assertSee('Awaiting approval')
            ->assertDontSee('>Request restock</a>', false)->assertDontSee(route('products.edit', $product), false);
        $this->post(route('products.add-stock', $product), ['quantity' => 3])->assertSessionHas('error');
        $this->assertEquals(2, $product->fresh()->p_quantity);
        $this->assertDatabaseCount('stock_requests', 1);
        $this->actingAs($this->user('admin'))->get('/low-stock')->assertOk()->assertSee('Review approvals');
    }
}
