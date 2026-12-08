<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockRequest;
use App\Models\User;
use App\Support\PaymentReference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffAccessTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'employee'): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role, 'web'));

        return $user;
    }

    private function product(): Product
    {
        return Product::create(['p_name' => 'Sample', 'cost_price' => 37, 'selling_price' => 100,
            'p_quantity' => 10, 'reorder_level' => 5, 'is_active' => true]);
    }

    private function sale(User $user, string $receipt): Sale
    {
        return Sale::create(['user_id' => $user->id, 'receipt_no' => $receipt,
            'subtotal' => 100, 'discount' => 0, 'total' => 100, 'status' => 'completed']);
    }

    public function test_staff_cannot_manage_catalog_even_through_direct_requests(): void
    {
        $product = $this->product();
        $category = Category::create(['category_name' => 'Original']);
        $this->actingAs($this->user());
        foreach (['/products/'.$product->id.'/edit', '/categories/create', '/categories/'.$category->id.'/edit'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->put('/products/'.$product->id, ['p_name' => 'Changed'])->assertForbidden();
        $this->delete('/products/'.$product->id)->assertForbidden();
        $this->post('/categories', ['category_name' => 'New'])->assertForbidden();
        $this->put('/categories/'.$category->id, ['category_name' => 'Changed'])->assertForbidden();
        $this->delete('/categories/'.$category->id)->assertForbidden();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'p_name' => 'Sample']);
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'category_name' => 'Original']);
        $this->get('/products')->assertOk()->assertSee('Add product')->assertDontSee(route('products.edit', $product), false);
        $this->get('/categories')->assertOk()->assertDontSee('Add category')->assertDontSee('category-edit');
    }

    public function test_staff_can_create_product_but_opening_stock_requires_approval(): void
    {
        $staff = $this->user();
        $this->actingAs($staff)->get('/products/create')->assertOk()->assertDontSee('name="cost_price"', false);
        $this->post('/products', [
            'p_name' => 'Staff product', 'selling_price' => 150, 'cost_price' => 99,
            'p_quantity' => 4, 'reorder_level' => 99, 'is_active' => 1,
        ])->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
        $product = Product::where('p_name', 'Staff product')->sole();
        $this->assertSame(0, $product->p_quantity);
        $this->assertSame('0.00', $product->cost_price);
        $this->assertSame('150.00', $product->selling_price);
        $this->assertSame(5, $product->reorder_level);
        $this->assertDatabaseHas('stock_requests', [
            'product_id' => $product->id, 'requested_by' => $staff->id,
            'quantity_change' => 4, 'status' => 'pending',
        ]);
        $this->assertDatabaseMissing('stock_movements', ['product_id' => $product->id]);
        $admin = $this->user('admin');
        $requestId = StockRequest::where('product_id', $product->id)->sole()->id;
        $this->actingAs($admin)->patch('/stock-requests/'.$requestId.'/approve', [
            'selling_price' => 150, 'cost_price' => 30, 'quantity' => 4, 'reorder_level' => 5,
        ])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(4, $product->fresh()->p_quantity);
    }

    public function test_lookup_hides_cost_from_staff_but_preserves_admin_access(): void
    {
        $product = $this->product();
        $this->actingAs($this->user());
        foreach (['id='.$product->id, 'q='.$product->sku] as $query) {
            $json = $this->getJson('/products/lookup?'.$query)->assertOk()->assertJsonPath('id', $product->id)->json();
            $this->assertArrayNotHasKey('cost_price', $json);
        }
        $this->actingAs($this->user('admin'))->getJson('/products/lookup?id='.$product->id)
            ->assertOk()->assertJsonPath('cost_price', '37.00');
    }

    public function test_staff_history_is_private_but_exact_search_finds_other_cashiers_old_receipt(): void
    {
        $staff = $this->user();
        $own = $this->sale($staff, 'R-000001');
        $other = $this->sale($this->user(), 'R-000002');
        $other->forceFill(['created_at' => now()->subDays(10)])->save();
        $this->actingAs($staff);
        $this->get('/receipts?period=all_time')->assertOk()->assertSee($own->receipt_no)->assertDontSee($other->receipt_no);
        foreach (['R-', '%', 'R-00000'] as $partial) {
            $this->get('/receipts?period=all_time&q='.urlencode($partial))->assertOk()->assertDontSee($other->receipt_no);
        }
        foreach (['R-000002', '2'] as $exact) {
            $response = $this->get('/receipts?q='.$exact)->assertOk()->assertSee($other->receipt_no);
            $this->assertSame([$other->id], $response->viewData('sales')->pluck('id')->all());
        }
        $this->get('/pos/receipts/'.$other->id)->assertForbidden();
        $this->get('/pos/receipts/'.$own->id)->assertOk();
    }

    public function test_cross_cashier_receipt_links_require_signature_correct_viewer_and_unexpired_time(): void
    {
        $staff = $this->user();
        $sale = $this->sale($this->user(), 'R-000010');
        $this->actingAs($staff);
        $response = $this->get('/receipts?q=R-000010')->assertOk();
        $html = $response->getContent();
        preg_match('~href="([^"]*/pos/receipts/'.$sale->id.'\?[^"]+)"~', $html, $matches);
        $this->assertNotEmpty($matches);
        $link = html_entity_decode($matches[1]);
        $this->get($link)->assertOk();
        $this->actingAs($this->user())->get($link)->assertForbidden();
        $this->actingAs($staff)->get($link.'x')->assertForbidden();
        $this->travel(11)->minutes();
        $this->get($link)->assertForbidden();
    }

    public function test_staff_receipt_masks_references_and_admin_retains_full_reference(): void
    {
        $staff = $this->user();
        $sale = $this->sale($staff, 'R-000100');
        $sale->payments()->create(['m_payment' => 'gcash', 'amount' => 100, 'reference_no' => '1234567890123']);
        $this->actingAs($staff)->get(route('pos.receipt', $sale))->assertOk()
            ->assertSee('****0123')->assertDontSee('1234567890123');
        $this->actingAs($this->user('admin'))->get(route('pos.receipt', $sale))->assertOk()->assertSee('1234567890123');
        $this->assertSame('Bank · ****0123', PaymentReference::masked('Bank · 1234567890123'));
        $this->assertSame('****', PaymentReference::masked('1234'));
    }
}
