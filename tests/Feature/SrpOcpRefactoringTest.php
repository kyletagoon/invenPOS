<?php

namespace Tests\Feature;

use App\Discounts\DiscountCreator;
use App\Discounts\DiscountFactory;
use App\Discounts\DiscountRule;
use App\Discounts\FixedDiscount;
use App\Discounts\NoDiscount;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\DashboardDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SrpOcpRefactoringTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        Role::findOrCreate($role, 'web');
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_registered_discount_types_preserve_money_boundaries_and_fallback(): void
    {
        $factory = app(DiscountFactory::class);
        $this->assertSame(15.0, $factory->make('fixed', 15)->calculate(100));
        $this->assertSame(25.0, $factory->make('percent', 25)->calculate(100));
        $this->assertSame(100.0, $factory->make('fixed', 1000)->calculate(100));
        $this->assertSame(100.0, $factory->make('percent', 200)->calculate(100));
        $this->assertSame(0.0, $factory->make('fixed', -10)->calculate(100));
        $this->assertSame(0.0, $factory->make('percent', -10)->calculate(100));
        $this->assertSame(3.33, $factory->make('percent', 10)->calculate(33.33));
        $this->assertSame(0.0, $factory->make('fixed', 10)->calculate(-100));
        foreach ([null, '', 'unknown'] as $type) {
            $this->assertInstanceOf(NoDiscount::class, $factory->make($type, 100));
            $this->assertSame(0.0, $factory->make($type, 100)->calculate(100));
        }
    }

    public function test_new_creator_can_be_registered_without_changing_discount_dispatch(): void
    {
        $this->app->instance('test.extra-discount-creator', new class implements DiscountCreator
        {
            public function type(): string
            {
                return 'test-double-fixed';
            }

            public function create(float $value): DiscountRule
            {
                return new FixedDiscount($value * 2);
            }
        });
        $this->app->tag(['test.extra-discount-creator'], 'discount.creators');

        $factory = app(DiscountFactory::class);
        $this->assertSame(20.0, $factory->make('test-double-fixed', 10)->calculate(100));
        $this->assertSame(100.0, $factory->make('test-double-fixed', 90)->calculate(100));
        $this->assertSame(10.0, $factory->make('fixed', 10)->calculate(100));
        $this->assertSame(10.0, $factory->make('percent', 10)->calculate(100));
    }

    public function test_employee_dashboard_contains_only_own_activity_and_pending_totals(): void
    {
        $employee = $this->user('employee');
        $other = $this->user('employee');
        $product = Product::create([
            'p_name' => 'Dashboard fixture', 'p_quantity' => 8, 'reorder_level' => 3,
            'is_active' => true, 'cost_price' => 40, 'selling_price' => 100,
        ]);
        foreach ([[$employee, 100], [$other, 900]] as [$user, $total]) {
            Sale::create([
                'receipt_no' => 'SRP-'.$user->id, 'user_id' => $user->id,
                'subtotal' => $total, 'total' => $total, 'status' => 'completed',
            ]);
            StockRequest::create([
                'product_id' => $product->id, 'requested_by' => $user->id,
                'quantity_change' => 2, 'status' => 'pending',
            ]);
        }

        $data = app(DashboardDataService::class)->for($employee);
        $this->assertFalse($data['isAdmin']);
        $this->assertSame(1, $data['mine']['sales_count']);
        $this->assertSame(100.0, $data['mine']['sales_total']);
        $this->assertSame(1, $data['myPending']);
        $this->assertSame(8, $data['stockUnits']);
        $this->assertArrayNotHasKey('team', $data);
        $this->assertArrayNotHasKey('today', $data);
        $this->assertArrayNotHasKey('recentReceipts', $data);
        $this->actingAs($employee)->get('/dashboard')->assertOk()->assertViewIs('dashboard')
            ->assertViewHas('myPending', 1)->assertViewMissing('team');
    }

    public function test_admin_dashboard_keeps_store_and_team_metrics(): void
    {
        $admin = $this->user('admin');
        $this->user('employee');
        Sale::create([
            'receipt_no' => 'SRP-ADMIN', 'user_id' => $admin->id,
            'subtotal' => 250, 'total' => 250, 'status' => 'completed',
        ]);
        $data = app(DashboardDataService::class)->for($admin);
        $this->assertTrue($data['isAdmin']);
        $this->assertSame(250.0, $data['today']['total']);
        $this->assertCount(2, $data['team']);
        $this->assertCount(1, $data['recentReceipts']);
        $this->assertArrayNotHasKey('mine', $data);
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertViewIs('dashboard')
            ->assertViewHas('isAdmin', true)->assertViewHas('team')->assertViewMissing('mine');
    }
}
