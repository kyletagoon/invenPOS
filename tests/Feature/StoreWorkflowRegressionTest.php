<?php

namespace Tests\Feature;

use App\Models\DamagedItem;
use App\Models\Expense;
use App\Models\Product;
use App\Models\User;
use App\Support\ReportPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StoreWorkflowRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_blank_filters_use_the_existing_page_defaults(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin'));
        $this->actingAs($admin);

        foreach (['/receipts', '/reports', '/activity'] as $path) {
            $this->get($path.'?period=')->assertOk()->assertViewHas('period', 'today');
        }
        $this->get('/activity?user_id=')->assertOk()->assertViewHas('person', fn ($person) => $person === null);
        $response = $this->get('/reports/daily-sheet?period=')->assertOk();
        $this->assertSame($this->get('/reports/daily-sheet')->headers->get('Content-Disposition'),
            $response->headers->get('Content-Disposition'));
    }

    public function test_review_updates_only_the_matching_damage_record(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin'));
        $employee = User::factory()->create();
        $employee->assignRole(Role::findOrCreate('employee'));
        $product = Product::create(['p_name' => 'Shirt', 'selling_price' => 100, 'p_quantity' => 5]);
        $data = ['product_id' => $product->id, 'quantity' => 1, 'reason' => 'Torn',
            'received_date' => today()->toDateString(), 'stock_action' => 'deduct'];
        $this->actingAs($employee)->post('/damaged', $data)->assertSessionHasNoErrors();
        $this->post('/damaged', $data)->assertSessionHasNoErrors();
        [$first, $second] = DamagedItem::orderBy('id')->get()->all();
        $this->actingAs($admin)->patch("/stock-requests/{$first->stock_request_id}/approve")->assertSessionHasNoErrors();
        $this->assertSame('deducted', $first->fresh()->status);
        $this->assertSame('pending', $second->fresh()->status);
        $this->patch("/stock-requests/{$second->stock_request_id}/reject")->assertSessionHasNoErrors();
        $this->assertSame('rejected', $second->fresh()->status);
        $this->assertEquals(4, $product->fresh()->p_quantity);
    }

    public function test_all_time_includes_a_backdated_expense(): void
    {
        $day = today()->subMonths(2);
        Expense::create(['expense_date' => $day, 'description' => 'Rent', 'amount' => 100, 'user_id' => User::factory()->create()->id]);
        [$from] = ReportPeriod::range('all_time');
        $this->assertTrue($from->isSameDay($day));
    }

    public function test_log_only_mail_gives_admin_the_one_time_pin(): void
    {
        config(['mail.default' => 'log']);
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin'));
        Role::findOrCreate('employee');
        $this->actingAs($admin)->post('/admin/users', ['name' => 'Employee', 'username' => 'employee',
            'email' => 'employee@example.test', 'role' => 'employee'])
            ->assertSessionHas('new_pin', fn ($value) => preg_match('/^[0-9]{6}$/', $value['pin']) === 1)
            ->assertSessionHas('status', fn ($value) => str_contains($value, 'Email delivery is disabled'));
    }
}
