<?php

namespace Tests\Feature;

use App\Models\Exchange;
use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardSalesOverviewTest extends TestCase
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

    private function user(string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role));

        return $user;
    }

    private function sale(User $user, string $day, float $total, string $status = 'completed'): Sale
    {
        $sale = Sale::create(['receipt_no' => 'OV-'.Str::ulid(), 'user_id' => $user->id,
            'subtotal' => $total, 'total' => $total, 'status' => $status]);
        $sale->forceFill(['created_at' => Carbon::parse($day.' 10:00:00')])->save();

        return $sale;
    }

    public function test_presets_custom_dates_zero_buckets_and_exchange_revenue_match_reports(): void
    {
        $admin = $this->user();
        $sale = $this->sale($admin, '2026-12-01', 100);
        $this->sale($admin, '2026-12-08', 200);
        $this->sale($admin, '2026-11-30', 999);
        $this->sale($admin, '2026-12-07', 500, 'voided');
        Exchange::create(['sale_id' => $sale->id, 'user_id' => $admin->id, 'top_up_amount' => 50]);
        $this->actingAs($admin);
        $week = $this->getJson('/dashboard?sales_chart=1&sales_period=week')->assertOk()->json();
        $this->assertSame(7, count($week['labels']));
        $this->assertEquals(250, $week['sum']);
        $this->assertEquals(0, $week['totals'][0]);
        $month = $this->getJson('/dashboard?sales_chart=1&sales_period=month')->assertOk()->json();
        $this->assertSame(8, count($month['labels']));
        $this->assertEquals(350, $month['sum']);
        $year = $this->getJson('/dashboard?sales_chart=1&sales_period=year')->assertOk()->json();
        $this->assertSame('monthly', $year['grouping']);
        $this->assertSame(12, count($year['labels']));
        $this->assertEquals(999, $year['totals'][10]);
        $this->assertEquals(350, $year['totals'][11]);
        $this->assertEquals(1349, $year['sum']);
        $custom = $this->getJson('/dashboard?sales_chart=1&sales_period=custom&sales_from=2026-12-01&sales_to=2026-12-02')->assertOk()->json();
        $this->assertEquals([100, 0], $custom['totals']);
        $page = $this->get('/dashboard?sales_period=year')->assertOk()->assertSee('id="salesPeriod"', false);
        $this->assertEquals(250, $page->viewData('today')['total']);
        $this->assertEquals(1349, $page->viewData('week')['sum']);
    }

    public function test_bad_dates_future_dates_and_overlong_ranges_are_rejected(): void
    {
        $this->actingAs($this->user());
        foreach ([
            'sales_period=invalid',
            'sales_period=custom&sales_from=2026-12-01',
            'sales_period=custom&sales_from=2026-12-08&sales_to=2026-12-01',
            'sales_period=custom&sales_from=2026-12-01&sales_to=2026-12-09',
            'sales_period=custom&sales_from=2025-01-01&sales_to=2026-12-01',
            'sales_period=custom&sales_from=2026-02-30&sales_to=2026-12-01',
        ] as $query) {
            $this->getJson('/dashboard?sales_chart=1&'.$query)->assertUnprocessable();
        }
    }

    public function test_employee_cannot_fetch_store_chart_and_dashboard_remains_private(): void
    {
        $this->actingAs($this->user('employee'));
        $this->getJson('/dashboard?sales_chart=1&sales_period=year')->assertForbidden();
        $this->get('/dashboard?sales_period=year')->assertOk()
            ->assertDontSee('id="salesPeriod"', false)->assertViewMissing('week');
    }
}
