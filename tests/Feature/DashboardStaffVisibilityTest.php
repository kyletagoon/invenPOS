<?php

namespace Tests\Feature;

use App\Models\CashOpening;
use App\Models\Exchange;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Remittance;
use App\Models\Sale;
use App\Models\StockRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardStaffVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role));

        return $user;
    }

    private function sale(User $user, float $amount, string $status = 'completed', bool $yesterday = false): Sale
    {
        $sale = Sale::create(['user_id' => $user->id, 'receipt_no' => 'PRIVATE-'.Str::ulid(),
            'subtotal' => $amount, 'total' => $amount, 'status' => $status]);
        if ($yesterday) {
            $sale->forceFill(['created_at' => now()->subDay()])->save();
        }

        return $sale;
    }

    public function test_staff_dashboard_is_personal_even_when_another_user_or_chart_filter_is_requested(): void
    {
        $staff = $this->user('employee');
        $other = $this->user('admin');
        CashOpening::create(['business_date' => today()->toDateString(), 'opening_amount' => 13579,
            'user_id' => $other->id]);
        $mine = $this->sale($staff, 100);
        Payment::create(['sale_id' => $mine->id, 'm_payment' => 'cash', 'amount' => 60]);
        Payment::create(['sale_id' => $mine->id, 'm_payment' => 'gcash', 'amount' => 40]);
        $theirs = $this->sale($other, 9876);
        Payment::create(['sale_id' => $theirs->id, 'm_payment' => 'cash', 'amount' => 9876]);
        $voided = $this->sale($staff, 500, 'voided');
        Payment::create(['sale_id' => $voided->id, 'm_payment' => 'cash', 'amount' => 500]);
        $old = $this->sale($staff, 600, yesterday: true);
        Payment::create(['sale_id' => $old->id, 'm_payment' => 'cash', 'amount' => 600]);
        // Credit the cashier who processed the exchange, not the original sale's cashier.
        $myExchange = Exchange::create(['sale_id' => $theirs->id, 'user_id' => $staff->id, 'top_up_amount' => 40]);
        Payment::create(['exchange_id' => $myExchange->id, 'm_payment' => 'cash', 'amount' => 40]);
        $otherExchange = Exchange::create(['sale_id' => $mine->id, 'user_id' => $other->id, 'top_up_amount' => 80]);
        Payment::create(['exchange_id' => $otherExchange->id, 'm_payment' => 'cash', 'amount' => 80]);
        Remittance::create(['user_id' => $staff->id, 'amount' => 25, 'remitted_at' => now()]);
        Remittance::create(['user_id' => $other->id, 'amount' => 4321, 'remitted_at' => now()]);
        Remittance::create(['user_id' => $staff->id, 'amount' => 700, 'remitted_at' => now()->subDay()]);
        $product = Product::create(['p_name' => 'Low-stock shirt', 'p_quantity' => 2, 'reorder_level' => 5,
            'selling_price' => 100, 'cost_price' => 50, 'is_active' => true]);
        foreach ([$staff, $other, $other] as $requester) {
            StockRequest::create(['product_id' => $product->id, 'requested_by' => $requester->id,
                'quantity_change' => 5, 'status' => 'pending']);
        }

        $response = $this->actingAs($staff)->get('/dashboard?user_id='.$other->id.'&sales_period=year')->assertOk()
            ->assertSee('My sales today')->assertSee('Cash I collected')->assertSee('Low-stock shirt')
            ->assertDontSee('id="weekChart"', false)->assertDontSee('chart.umd.js')
            ->assertDontSee('Team today')->assertDontSee('Expenses today')->assertDontSee('13,579.00')
            ->assertDontSee('9,876.00')->assertDontSee('4,321.00');
        foreach (['week', 'today', 'team', 'teamFeed', 'recentReceipts', 'cashToday', 'expensesToday', 'pendingApprovals'] as $key) {
            $response->assertViewMissing($key);
        }
        $this->assertEquals(140, $response->viewData('mine')['sales_total']);
        $this->assertEquals(1, $response->viewData('mine')['sales_count']);
        $this->assertEquals(100, $response->viewData('myCashCollected'));
        $this->assertEquals(25, $response->viewData('myRemitted'));
        $this->assertEquals(1, $response->viewData('myPending'));
        $this->getJson('/dashboard?sales_chart=1&user_id='.$other->id)->assertForbidden();
        $this->get('/reports')->assertForbidden();
    }

    public function test_admin_keeps_the_store_overview_and_the_four_existing_periods(): void
    {
        $admin = $this->user('admin');
        $this->sale($admin, 200);
        $this->sale($this->user('employee'), 300);
        $response = $this->actingAs($admin)->get('/dashboard')->assertOk()
            ->assertSee('Sales overview')->assertSee('Team today')->assertSee('Cash on hand')
            ->assertSee('Last 7 days')->assertSee('This month')->assertSee('This year')->assertSee('Custom dates')
            ->assertDontSee('value="quarter"', false)->assertDontSee('value="all"', false);
        $this->assertEquals(500, $response->viewData('today')['total']);
        $response->assertViewHas('cashToday')->assertViewHas('team')->assertViewHas('week');
        $this->getJson('/dashboard?sales_chart=1&sales_period=week')->assertOk()->assertJsonPath('sum', 500);
    }
}
