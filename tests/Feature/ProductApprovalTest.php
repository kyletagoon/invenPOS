<?php

namespace Tests\Feature;

use App\Contracts\StockReviewer;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'employee'): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role));

        return $user;
    }

    private function submit(User $staff, int $quantity = 5): StockRequest
    {
        $this->actingAs($staff)->post('/products', [
            'p_name' => 'Pending shirt', 'selling_price' => 150, 'cost_price' => 99,
            'p_quantity' => $quantity, 'reorder_level' => 99, 'is_active' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        return StockRequest::where('is_new_product', true)->latest('id')->firstOrFail();
    }

    public function test_staff_submission_cannot_activate_product_or_change_admin_settings(): void
    {
        $request = $this->submit($this->user());
        $product = $request->product;
        $this->assertFalse($product->is_active);
        $this->assertSame(0, $product->p_quantity);
        $this->assertSame('0.00', $product->cost_price);
        $this->assertSame(5, $product->reorder_level);
        $this->get('/pos')->assertOk()->assertDontSee('Pending shirt');
        $this->get('/products/create')->assertOk()->assertSee('Suggested selling price')
            ->assertDontSee('name="cost_price"', false)->assertDontSee('name="reorder_level"', false)
            ->assertDontSee('name="is_active"', false);
        $this->get('/stock-requests')->assertOk()->assertSee('New product')->assertDontSee('name="cost_price"', false);
        $this->postJson('/pos/checkout', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 150]],
        ])->assertUnprocessable();
    }

    public function test_admin_confirms_price_cost_and_stock_once(): void
    {
        $request = $this->submit($this->user());
        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/stock-requests')->assertOk()->assertSee('Final selling price')->assertSee('Cost price (admin only)');
        $details = ['selling_price' => 180, 'cost_price' => 50, 'quantity' => 3, 'reorder_level' => 2];
        $this->patch('/stock-requests/'.$request->id.'/approve', $details)->assertRedirect()->assertSessionHasNoErrors();
        $product = $request->product->fresh();
        $this->assertTrue($product->is_active);
        $this->assertSame('180.00', $product->selling_price);
        $this->assertSame('50.00', $product->cost_price);
        $this->assertSame(3, $product->p_quantity);
        $this->assertSame(2, $product->reorder_level);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'quantity_change' => 3]);
        $this->patch('/stock-requests/'.$request->id.'/approve', $details)->assertRedirect()->assertSessionHas('error');
        $this->assertSame(3, $product->fresh()->p_quantity);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->get('/pos')->assertOk()->assertSee('Pending shirt');
    }

    public function test_missing_review_details_or_staff_approval_cannot_change_inventory(): void
    {
        $staff = $this->user();
        $request = $this->submit($staff);
        $this->patch('/stock-requests/'.$request->id.'/approve', [])->assertForbidden();
        $this->actingAs($this->user('admin'))->patchJson('/stock-requests/'.$request->id.'/approve', [])
            ->assertUnprocessable()->assertJsonValidationErrors(['selling_price', 'cost_price', 'quantity', 'reorder_level']);
        $this->assertSame('pending', $request->fresh()->status);
        $this->assertFalse($request->product->fresh()->is_active);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_zero_quantity_product_still_needs_price_review(): void
    {
        $request = $this->submit($this->user(), 0);
        $this->assertTrue($request->is_new_product);
        $this->assertSame(0, $request->quantity_change);
        $this->actingAs($this->user('admin'))->patch('/stock-requests/'.$request->id.'/approve', [
            'selling_price' => 100, 'cost_price' => 40, 'quantity' => 0, 'reorder_level' => 5,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($request->product->fresh()->is_active);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_rejection_and_alternate_restock_cannot_activate_unapproved_product(): void
    {
        $staff = $this->user();
        $request = $this->submit($staff);
        foreach ([$staff, $this->user('admin')] as $user) {
            $this->actingAs($user)->post('/products/'.$request->product_id.'/add-stock', ['quantity' => 10])
                ->assertRedirect()->assertSessionHas('error');
        }
        $this->actingAs($user)->put('/products/'.$request->product_id, [
            'p_name' => 'Pending shirt', 'selling_price' => 150, 'cost_price' => 20, 'is_active' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse($request->product->fresh()->is_active);
        $this->patch('/stock-requests/'.$request->id.'/reject', ['review_note' => 'Not needed'])->assertRedirect();
        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertFalse($request->product->fresh()->is_active);
        $this->assertSame(0, $request->product->fresh()->p_quantity);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_normal_stock_service_cannot_bypass_new_product_price_review(): void
    {
        $request = $this->submit($this->user());
        $this->expectException(\RuntimeException::class);
        app(StockReviewer::class)->approve($request, $this->user('admin'));
    }

    public function test_submission_and_approval_notes_are_saved_and_visible_to_the_requester(): void
    {
        $staff = $this->user();
        $submission = "New delivery received.\nPlease verify the price.";
        $this->actingAs($staff)->post('/products', [
            'p_name' => 'Noted product', 'selling_price' => 150, 'p_quantity' => 5,
            'submission_note' => $submission,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $request = StockRequest::where('is_new_product', true)->sole();
        $this->assertSame($submission, $request->reason);
        $this->get('/stock-requests')->assertOk()->assertSee($submission);
        $admin = $this->user('admin');
        $note = "Price checked.\nCounted all pieces.";
        $this->actingAs($admin)->get('/stock-requests')->assertOk()->assertSee('Approval note (optional)');
        $this->patch('/stock-requests/'.$request->id.'/approve', [
            'selling_price' => 180, 'cost_price' => 50, 'quantity' => 4,
            'reorder_level' => 5, 'approval_note' => $note,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $saved = $request->fresh()->review_note;
        $this->assertStringContainsString('Approved starting stock: 4', $saved);
        $this->assertStringContainsString('180.00', $saved);
        $this->assertStringContainsString($note, $saved);
        $this->assertSame($submission, $request->fresh()->reason);
        $this->actingAs($staff)->get('/stock-requests')->assertOk()->assertSee($note)->assertDontSee('name="approval_note"', false);
        $this->assertSame(4, $request->product->fresh()->p_quantity);
    }

    public function test_note_limits_are_validated_without_changing_pending_inventory(): void
    {
        $staff = $this->user();
        $this->actingAs($staff)->postJson('/products', [
            'p_name' => 'Too long', 'selling_price' => 100, 'p_quantity' => 5,
            'submission_note' => str_repeat('x', 256),
        ])->assertUnprocessable()->assertJsonValidationErrors('submission_note');
        $this->assertDatabaseMissing('products', ['p_name' => 'Too long']);
        $request = $this->submit($staff);
        $admin = $this->user('admin');
        $data = ['selling_price' => 150, 'cost_price' => 20, 'quantity' => 5, 'reorder_level' => 5];
        $this->actingAs($admin)->patchJson('/stock-requests/'.$request->id.'/approve', $data + [
            'approval_note' => str_repeat('x', 161),
        ])->assertUnprocessable()->assertJsonValidationErrors('approval_note');
        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(0, $request->product->fresh()->p_quantity);
        $note = str_repeat('é', 160);
        $this->patch('/stock-requests/'.$request->id.'/approve', $data + ['approval_note' => $note])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertStringContainsString($note, $request->fresh()->review_note);
        $this->assertLessThanOrEqual(255, mb_strlen($request->fresh()->review_note));
    }

    public function test_admin_product_creation_and_existing_restock_keep_their_workflows(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post('/products', [
            'p_name' => 'Admin shirt', 'selling_price' => 100, 'cost_price' => 20,
            'p_quantity' => 2, 'reorder_level' => 5, 'is_active' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $product = Product::where('p_name', 'Admin shirt')->sole();
        $this->assertTrue($product->is_active);
        $this->assertSame(2, $product->p_quantity);
        $this->assertDatabaseCount('stock_requests', 0);
        $staff = $this->user();
        $this->actingAs($staff)->post('/products/'.$product->id.'/add-stock', ['quantity' => 3])->assertRedirect();
        $request = StockRequest::sole();
        $this->assertFalse($request->is_new_product);
        $this->assertSame(2, $product->fresh()->p_quantity);
        $this->actingAs($admin)->patch('/stock-requests/'.$request->id.'/approve')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(5, $product->fresh()->p_quantity);
        $this->assertSame('100.00', $product->fresh()->selling_price);
    }
}
