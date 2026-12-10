<?php

namespace Tests\Feature;

use App\Models\DamagedItem;
use App\Models\Expense;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\DailyStockCounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RemarksVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role));
        return $user;
    }

    public function test_stock_rejection_notes_are_visible_without_changing_stock(): void
    {
        $staff = $this->user('employee');
        $admin = $this->user('admin');
        $product = Product::create(['p_name' => 'Test shirt', 'selling_price' => 100, 'p_quantity' => 5]);
        $this->actingAs($staff)->post('/products/'.$product->id.'/add-stock', ['quantity' => 2, 'notes' => 'Supplier delivery'])->assertSessionHasNoErrors();
        $request = StockRequest::sole();
        $this->actingAs($admin)->patch('/stock-requests/'.$request->id.'/reject', ['review_note' => 'Count mismatch'])->assertSessionHasNoErrors();
        $this->get('/stock-requests')->assertOk()->assertSee('Reason / Remarks')->assertSee('Supplier delivery')->assertSee('Count mismatch');
        $this->actingAs($staff)->get('/stock-requests')->assertOk()->assertSee('Count mismatch');
        $this->get('/activity')->assertOk()->assertSee('Count mismatch');
        $this->assertEquals(5, $product->fresh()->p_quantity);
    }

    public function test_damage_notes_persist_without_changing_log_only_stock(): void
    {
        $admin = $this->user('admin');
        $product = Product::create(['p_name' => 'Test bag', 'selling_price' => 100, 'p_quantity' => 5]);
        $data = ['product_id' => $product->id, 'quantity' => 1, 'reason' => 'Torn',
            'received_date' => today()->toDateString(), 'stock_action' => 'log_only'];
        $this->actingAs($admin)->post('/damaged', $data + ['notes' => 'Found in storage'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('damaged_items', ['notes' => 'Found in storage']);
        $this->get('/damaged')->assertOk()->assertSee('Found in storage');
        $this->get('/activity')->assertOk()->assertSee('Found in storage');
        $this->patch('/damaged/'.DamagedItem::sole()->id.'/archive')->assertSessionHasNoErrors();
        $this->get('/damaged?tab=archive')->assertOk()->assertSee('Found in storage');
        $this->postJson('/damaged', $data + ['notes' => str_repeat('x', 201)])->assertUnprocessable()->assertJsonValidationErrors('notes');
        $this->assertEquals(5, $product->fresh()->p_quantity);
    }

    public function test_expense_and_report_remarks_are_visible(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin);
        $expense = Expense::create(['description' => 'Taxi', 'expense_date' => today(), 'amount' => 75, 'user_id' => $admin->id]);
        $this->patch(route('expenses.void', $expense), ['void_reason' => 'Duplicate expense', 'cash_restored' => '1'])->assertSessionHasNoErrors();
        $this->get('/expenses')->assertOk()->assertSee('Reason / Remarks')->assertSee('Duplicate expense');
        $this->post('/cash/open', ['opening_amount' => 1000, 'note' => 'Opening counted'])->assertSessionHasNoErrors();
        $counts = app(DailyStockCounts::class);
        $counts->save(today(), [], 1000, 0, null, $admin);
        $counts->save(today(), [], 1000, 1, 'Recount verified', $admin);
        $this->get('/reports?period=today')->assertOk()->assertSee('Opening counted')->assertSee('Recount verified')->assertSee('Correction reason (optional)');
        $this->assertDatabaseHas('stock_count_corrections', ['reason' => 'Recount verified']);
    }
}

