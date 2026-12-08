<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\StockApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductArchiveTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role));

        return $user;
    }

    private function product(int $quantity = 0): Product
    {
        return Product::create(['p_name' => 'Retired shirt', 'selling_price' => 100, 'cost_price' => 50,
            'p_quantity' => $quantity, 'reorder_level' => 5, 'is_active' => true]);
    }

    private function sale(User $user, Product $product): Sale
    {
        $sale = Sale::create(['user_id' => $user->id, 'receipt_no' => 'R-ARCHIVE-'.uniqid(),
            'subtotal' => 100, 'total' => 100, 'status' => 'completed']);
        SaleItem::create(['sale_id' => $sale->id, 'product_id' => $product->id, 'p_name' => $product->p_name,
            'quantity' => 1, 'unit_price' => 100, 'unit_cost' => 50, 'discount' => 0, 'line_total' => 100]);

        return $sale;
    }

    public function test_archiving_preserves_photo_sales_and_movements_and_restore_is_inactive(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/history.jpg', 'photo');
        $admin = $this->user();
        $product = $this->product();
        $product->update(['image_path' => 'products/history.jpg']);
        $sale = $this->sale($admin, $product);
        StockMovement::create(['product_id' => $product->id, 'user_id' => $admin->id, 'movement_type' => 'sale', 'quantity_change' => -1]);
        $this->actingAs($admin)->patch('/products/'.$product->id.'/archive')->assertSessionHasNoErrors();
        $this->assertNotNull($product->fresh()->archived_at);
        $this->assertFalse($product->fresh()->is_active);
        Storage::disk('public')->assertExists('products/history.jpg');
        $this->assertSame($product->id, $sale->items()->first()->product_id);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertCount(0, $this->get('/products')->assertOk()->viewData('products'));
        $archive = $this->get('/products?tab=archive')->assertOk()->assertSee('Restore');
        $this->assertCount(1, $archive->viewData('products'));
        $this->get(route('pos.receipt', $sale))->assertOk()->assertSee('Retired shirt');
        $this->get('/products/'.$product->id.'/edit')->assertNotFound();
        $this->patch('/products/'.$product->id.'/restore')->assertSessionHas('success');
        $this->assertNull($product->fresh()->archived_at);
        $this->assertFalse($product->fresh()->is_active);
        $this->assertEquals(0, $product->fresh()->p_quantity);
        $product->fresh()->update(['is_active' => true]);
        $this->patch('/products/'.$product->id.'/restore');
        $this->assertTrue($product->fresh()->is_active);
    }

    public function test_remaining_stock_and_pending_requests_block_archive(): void
    {
        $admin = $this->user();
        $product = $this->product(3);
        $this->actingAs($admin)->patch('/products/'.$product->id.'/archive')->assertSessionHasErrors('archive');
        $this->assertEquals(3, $product->fresh()->p_quantity);
        $this->assertNull($product->fresh()->archived_at);
        $product->update(['p_quantity' => 0]);
        $request = StockRequest::create(['product_id' => $product->id, 'requested_by' => $admin->id, 'quantity_change' => 5, 'status' => 'pending']);
        $this->patch('/products/'.$product->id.'/archive')->assertSessionHasErrors('archive');
        $this->assertNull($product->fresh()->archived_at);
        $request->update(['status' => 'rejected']);
        $this->delete('/products/'.$product->id)->assertSessionHas('success');
        $this->assertNotNull($product->fresh()->archived_at);
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_staff_cannot_archive_restore_or_browse_archive(): void
    {
        $product = $this->product();
        $staff = $this->user('employee');
        $this->actingAs($staff)->get('/products?tab=archive')->assertForbidden();
        $this->patch('/products/'.$product->id.'/archive')->assertForbidden();
        $this->patch('/products/'.$product->id.'/restore')->assertForbidden();
        $this->delete('/products/'.$product->id)->assertForbidden();
        $this->get('/products')->assertOk()->assertDontSee('data-confirm-ok="Archive"', false);
    }

    public function test_archived_products_cannot_be_sold_or_restocked_even_if_active_flag_is_wrong(): void
    {
        $admin = $this->user();
        $staff = $this->user('employee');
        $product = $this->product(10);
        $product->forceFill(['archived_at' => now(), 'is_active' => true])->save();
        $this->actingAs($admin)->get('/products/lookup?id='.$product->id)->assertNotFound();
        $this->get('/pos/products?q='.$product->sku)->assertOk()->assertDontSee('Retired shirt');
        $this->postJson('/pos/checkout', ['items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 100]]])->assertUnprocessable();
        $this->post('/products/'.$product->id.'/add-stock', ['quantity' => 1])->assertNotFound();
        $this->actingAs($staff)->post('/products/'.$product->id.'/add-stock', ['quantity' => 1])->assertNotFound();
        try {
            app(StockApprovalService::class)->submit($product, $staff, 1);
            $this->fail('Archived product must reject new requests.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('product', $error->errors());
        }
        try {
            app(StockApprovalService::class)->applyDirect($product, $admin, 1);
            $this->fail('Archived product must reject direct stock changes.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('product', $error->errors());
        }
        $this->assertEquals(10, $product->fresh()->p_quantity);
        $this->assertDatabaseCount('stock_requests', 0);
    }

    public function test_historical_void_can_return_stock_without_reactivating_an_archived_product(): void
    {
        $admin = $this->user();
        $product = $this->product();
        $sale = $this->sale($admin, $product);
        $this->actingAs($admin)->patch('/products/'.$product->id.'/archive')->assertSessionHasNoErrors();
        $this->post('/pos/void/'.$sale->id, ['void_reason' => 'Cashier mistake'])->assertSessionHas('success');
        $this->assertEquals(1, $product->fresh()->p_quantity);
        $this->assertNotNull($product->fresh()->archived_at);
        $this->assertFalse($product->fresh()->is_active);
        $this->patch('/products/'.$product->id.'/restore')->assertSessionHas('success');
        $this->assertEquals(1, $product->fresh()->p_quantity);
        $this->assertFalse($product->fresh()->is_active);
        $this->assertDatabaseCount('stock_movements', 1);
    }
}
