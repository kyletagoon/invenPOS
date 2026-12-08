<?php

namespace Tests\Feature;

use App\Exports\SalesCsvExporter;
use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\DailySheetExport;
use App\Services\ExchangeService;
use App\Services\ReportService;
use App\Services\SalesLedger;
use App\Support\ReportPeriod;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PhpOffice\PhpSpreadsheet\Calculation\Calculation;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InstructorFixesTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'admin'): User
    {
        Role::findOrCreate($role, 'web');
        $u = User::factory()->create();
        $u->assignRole($role);

        return $u;
    }

    private function product(string $name = 'Audit product', float $price = 100): Product
    {
        return Product::create(['p_name' => $name, 'cost_price' => 20, 'selling_price' => $price, 'p_quantity' => 10, 'reorder_level' => 5, 'is_active' => true]);
    }

    private function sale(User $u, Product $p, int $qty = 1): Sale
    {
        $s = Sale::create(['receipt_no' => uniqid('R-'), 'user_id' => $u->id, 'subtotal' => $qty * 100, 'total' => $qty * 100, 'status' => 'completed']);
        $s->items()->create(['product_id' => $p->id, 'p_name' => $p->p_name, 'quantity' => $qty, 'unit_price' => 100, 'unit_cost' => 20, 'discount' => 0, 'line_total' => $qty * 100]);

        return $s;
    }

    private function editData(Product $p): array
    {
        return ['p_name' => $p->p_name, 'cost_price' => 20, 'selling_price' => 100, 'is_active' => 1];
    }

    public function test_daily_stock_export_saves_zero_and_carries_it_into_the_next_day(): void
    {
        $product = $this->product();
        $this->actingAs($this->user());
        $today = now()->startOfDay();
        $yesterday = $today->copy()->subDay();
        $dates = ['from' => $yesterday->toDateString(), 'to' => $yesterday->toDateString()];

        $this->postJson(route('reports.daily-sheet.counted'), $dates + ['counted' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('actual_stock');
        $response = $this->post(route('reports.daily-sheet.counted'), $dates + [
            'counted' => 0, 'actual_stock' => [$product->id => 0],
        ])->assertOk();
        $this->assertStringStartsWith('PK', $response->streamedContent());

        $report = $this->get(route('reports.index', ['period' => 'today']))->assertOk();
        $this->assertSame(0, $report->viewData('stockProducts')->first()->ending_stock);
        $this->assertSame(10, $product->fresh()->p_quantity);

        $workbook = app(DailySheetExport::class)->build($yesterday, $today->copy()->endOfDay());
        $this->assertSame(0, $workbook->getSheet(0)->getCell('J2')->getValue());
        $this->assertSame(0, $workbook->getSheet(1)->getCell('D2')->getValue());
        $this->assertNull($workbook->getSheet(1)->getCell('J2')->getValue());
    }

    public function test_period_dropdown_routes_render_for_all_requested_periods(): void
    {
        $this->actingAs($this->user());
        foreach (['today', '7_days', 'this_month', 'last_month', '3_months', '6_months', 'this_year'] as $period) {
            $this->get('/reports?period='.$period)->assertOk()->assertSee('Last Month');
            $this->get('/receipts?period='.$period)->assertOk()->assertSee('Last Month');
        }
        foreach (['today', 'week', 'month', 'last_month', '3_months', '6_months', 'this_year'] as $period) {
            $this->get('/activity?period='.$period)->assertOk()->assertSee('Last Month');
        }
    }

    public function test_product_edit_saves_without_hidden_reorder_and_preserves_stock(): void
    {
        $p = $this->product();
        $data = $this->editData($p);
        $data['p_name'] = 'Edited';
        $this->actingAs($this->user())->put('/products/'.$p->id, $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Edited', $p->fresh()->p_name);
        $this->assertSame(10, $p->fresh()->p_quantity);
        $this->assertSame(5, $p->fresh()->reorder_level);
    }

    public function test_sku_and_stock_cannot_be_changed_through_product_edit(): void
    {
        $p = $this->product();
        $sku = $p->sku;
        $this->actingAs($this->user());
        $this->putJson('/products/'.$p->id, $this->editData($p) + ['sku' => 'MANUAL-SKU'])->assertStatus(422)->assertJsonValidationErrors('sku');
        $this->putJson('/products/'.$p->id, $this->editData($p) + ['p_quantity' => 99])->assertStatus(422)->assertJsonValidationErrors('p_quantity');
        $this->assertSame($sku, $p->fresh()->sku);
        $this->assertSame(10, $p->fresh()->p_quantity);
    }

    public function test_restock_without_notes_updates_quantity_reorder_and_activity(): void
    {
        $p = $this->product();
        $u = $this->user();
        $this->actingAs($u)->post('/products/'.$p->id.'/add-stock', ['quantity' => 7, 'reorder_level' => 9])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(17, $p->fresh()->p_quantity);
        $this->assertSame(9, $p->fresh()->reorder_level);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $p->id, 'quantity_change' => 7, 'notes' => null]);
        $event = app(ActivityService::class)->feed($u, now()->startOfDay(), now()->endOfDay())->firstWhere('type', 'stock');
        $this->assertStringContainsString('Added stock (+7)', $event['title']);
    }

    public function test_failed_restock_history_rolls_back_quantity(): void
    {
        $p = $this->product();
        $this->actingAs($this->user());
        $event = 'eloquent.creating: '.StockMovement::class;
        Event::listen($event, fn () => throw new \RuntimeException('Simulated history failure'));
        try {
            $this->postJson('/products/'.$p->id.'/add-stock', ['quantity' => 2])->assertStatus(500);
        } finally {
            Event::forget($event);
        }
        $this->assertSame(10, $p->fresh()->p_quantity);
    }

    public function test_staff_restock_changes_quantity_only_after_admin_approval(): void
    {
        $staff = $this->user('employee');
        $admin = $this->user();
        $product = $this->product();
        $note = str_repeat('a', 255);

        $this->actingAs($staff)->post(route('products.add-stock', $product), [
            'quantity' => 3, 'notes' => $note,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $pending = StockRequest::sole();
        $this->assertSame(StockRequest::PENDING, $pending->status);
        $this->assertEquals($staff->id, $pending->requested_by);
        $this->assertSame($note, $pending->reason);
        $this->assertSame(10, $product->fresh()->p_quantity);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->patch(route('stock-requests.approve', $pending))->assertForbidden();

        $this->actingAs($admin)->get(route('stock-requests.index'))->assertOk()->assertSee($product->p_name);
        $this->patch(route('stock-requests.approve', $pending))->assertSessionHas('status');
        $this->patch(route('stock-requests.approve', $pending))->assertSessionHas('error');

        $this->assertSame(StockRequest::APPROVED, $pending->fresh()->status);
        $this->assertSame(13, $product->fresh()->p_quantity);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame(255, mb_strlen(StockMovement::sole()->notes));
    }

    public function test_employee_can_add_products_but_cannot_edit_existing_products(): void
    {
        $u = $this->user('employee');
        $p = $this->product();
        $this->actingAs($u)->post('/products', ['p_name' => 'New', 'selling_price' => 100, 'p_quantity' => 1, 'is_active' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $created = Product::where('p_name', 'New')->sole();
        $this->assertSame(0, $created->p_quantity);
        $this->assertDatabaseHas('stock_requests', [
            'product_id' => $created->id, 'requested_by' => $u->id, 'quantity_change' => 1, 'status' => StockRequest::PENDING,
        ]);
        $this->put('/products/'.$p->id, ['p_name' => $p->p_name, 'cost_price' => 1, 'selling_price' => 1, 'reorder_level' => 1, 'is_active' => 1])->assertForbidden();
        $this->assertSame('100.00', $p->fresh()->selling_price);
        $this->assertSame('20.00', $p->fresh()->cost_price);
        $this->post('/products/'.$p->id.'/add-stock', ['quantity' => 1, 'reorder_level' => 99])->assertRedirect();
        $this->assertSame(5, $p->fresh()->reorder_level);
    }

    public function test_admin_void_saves_reason_and_restores_stock_only_once(): void
    {
        $u = $this->user();
        $p = $this->product();
        $s = $this->sale($u, $p);
        $this->actingAs($u)->post('/pos/void/'.$s->id, ['void_reason' => 'Duplicate sale'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('voided', $s->fresh()->status);
        $this->assertSame('Duplicate sale', $s->fresh()->void_reason);
        $this->assertSame(11, $p->fresh()->p_quantity);
        $this->assertSame(1, StockMovement::count());
        $this->assertDatabaseHas('void_logs', ['p_name' => 'Sale '.$s->receipt_no, 'reason' => 'Duplicate sale', 'user_id' => $u->id]);
        $this->postJson('/pos/void/'.$s->id, ['void_reason' => 'Again'])->assertStatus(422);
        $this->assertSame(11, $p->fresh()->p_quantity);
    }

    public function test_void_requires_admin_and_reason_and_alternative_route_works(): void
    {
        $admin = $this->user();
        $p = $this->product();
        $s = $this->sale($admin, $p);
        $this->actingAs($this->user('employee'))->post('/pos/void/'.$s->id, ['void_reason' => 'Test'])->assertForbidden();
        $this->actingAs($admin)->postJson('/sales/'.$s->id.'/void', [])->assertStatus(422);
        $this->post('/sales/'.$s->id.'/void', ['void_reason' => 'Test'])->assertRedirect();
        $this->assertSame('voided', $s->fresh()->status);
    }

    public function test_report_discounts_include_item_and_order_and_ignore_current_price(): void
    {
        $u = $this->user();
        $p = $this->product();
        $s = $this->sale($u, $p, 2);
        $s->items()->first()->update(['discount' => 20, 'line_total' => 180]);
        $s->update(['subtotal' => 180, 'discount' => 10, 'total' => 170]);
        $this->assertSame(30.0, app(ReportService::class)->summary(now()->startOfMonth(), now()->endOfDay())['discounts']);
        ob_start();
        app(SalesCsvExporter::class)->export(now()->startOfMonth(), now()->endOfDay(), 'this_month')->sendContent();
        $csv = ob_get_clean();
        $this->assertStringContainsString('"TOTAL DISCOUNT GIVEN:",,,30', $csv);
        $p->update(['selling_price' => 200]);
        $book = app(DailySheetExport::class)->build(now()->startOfMonth(), now()->endOfDay(), null, 'this_month');
        $this->assertEquals(20, $book->getSheet(0)->getCell('E2')->getValue());
        $this->assertEquals(180, $book->getSheet(0)->getCell('F2')->getValue());
        $this->assertEquals(10, $book->getSheet(0)->getCell('E3')->getValue());
        $this->assertEquals(170, $book->getSheet(0)->getCell('F4')->getCalculatedValue());
        $this->assertEquals(100, $book->getSheet(0)->getCell('B2')->getValue());
        $day = app(DailySheetExport::class)->build(now()->startOfDay(), now()->endOfDay(), null, 'today')->getSheet(0);
        $this->assertEquals(200, $day->getCell('K2')->getCalculatedValue());
        $this->assertEquals(20, $day->getCell('L2')->getValue());
        $this->assertEquals(180, $day->getCell('M2')->getCalculatedValue());
        $this->assertEquals(10, $day->getCell('L3')->getValue());
        $this->assertEquals(170, $day->getCell('M4')->getCalculatedValue());
        $day->setCellValue('B2', 150);
        $day->setCellValue('C2', null);
        $day->setCellValue('H2', 3);
        Calculation::getInstance($day->getParent())->clearCalculationCache();
        $this->assertEquals(450, $day->getCell('K2')->getCalculatedValue());
        $this->assertEquals(420, $day->getCell('M4')->getCalculatedValue());
    }

    public function test_three_and_six_month_ranges_have_exactly_three_and_six_month_tabs(): void
    {
        $this->actingAs($this->user());
        foreach (['3_months' => 3, '6_months' => 6] as $period => $count) {
            $r = $this->get('/reports?period='.$period)->assertOk();
            $from = $r->viewData('from');
            $to = $r->viewData('to');
            $book = app(DailySheetExport::class)->build($from, $to, null, $period);
            $this->assertSame($count + 3, $book->getSheetCount());
        }
    }

    public function test_monthly_workbook_respects_start_and_end_dates(): void
    {
        $u = $this->user();
        $p = $this->product();
        $s = $this->sale($u, $p);
        $s->forceFill(['created_at' => now()->startOfMonth()->addDays(19)])->save();
        $book = app(DailySheetExport::class)->build(now()->startOfMonth(), now()->startOfMonth()->addDays(12), null, 'this_month');
        $this->assertSame('No sales for this month.', $book->getSheet(0)->getCell('A2')->getValue());
        $this->assertNull($book->getSheetByName('Sales list')->getCell('A2')->getValue());
    }

    public function test_exchange_activity_and_reports_isolate_each_exchange_and_preserve_sale_name(): void
    {
        $u = $this->user();
        $p = $this->product('Original');
        $s = $this->sale($u, $p, 2);
        $a = $this->product('Replacement Alpha');
        $b = $this->product('Replacement Beta');
        $service = app(ExchangeService::class);
        $line = $s->items->first()->id;
        $ex = $service->process($u, $s, [$line => ['quantity' => 1]], [['sale_item_id' => $line, 'product_id' => $a->id, 'quantity' => 1]], null);
        $service->process($u, $s, [$line => ['quantity' => 1]], [['sale_item_id' => $line, 'product_id' => $b->id, 'quantity' => 1]], null);
        $p->update(['p_name' => 'Renamed']);
        $feed = app(ActivityService::class)->feed($u, now()->startOfDay(), now()->endOfDay());
        $this->assertSame(1, Sale::count());
        $event = $feed->firstWhere('url', route('exchange.memo', $ex));
        $this->assertStringContainsString('Replacement Alpha', $event['detail']);
        $this->assertStringNotContainsString('Replacement Beta', $event['detail']);
        $this->assertStringContainsString('Original', $feed->firstWhere('type', 'sale')['detail']);
        $this->actingAs($u)->get('/dashboard')->assertOk();
        $this->get('/activity')->assertOk()->assertDontSee('View Receipt')->assertSee('View Exchange');
        $this->get('/reports')->assertOk()->assertSee('Replacement Alpha')->assertSee('Replacement Beta');
        $book = app(DailySheetExport::class)->build(now()->startOfDay(), now()->endOfDay(), null, 'today');
        $this->assertSame($s->receipt_no, $book->getSheetByName('Exchanges')->getCell('C2')->getValue());
        $this->postJson('/pos/void/'.$s->id, ['void_reason' => 'Test'])->assertStatus(422);
    }

    public function test_credit_history_is_excluded_and_employee_long_ranges_work(): void
    {
        $u = $this->user();
        $p = $this->product();
        $s = $this->sale($u, $p);
        $s->update(['status' => 'on_credit']);
        $r = $this->actingAs($u)->get('/receipts')->assertOk();
        $this->assertSame(0, $r->viewData('sales')->count());
        $cashier = $this->user('employee');
        $old = $this->sale($cashier, $p);
        $old->forceFill(['created_at' => now()->subDays(20)])->save();
        $r = $this->actingAs($cashier)->get('/receipts?period=6_months')->assertOk();
        $this->assertSame(1, $r->viewData('sales')->count());
        $this->getJson('/receipts?status=on_credit')->assertStatus(422);
    }

    public function test_csv_keeps_monthly_format_when_dates_match_selected_period(): void
    {
        $this->actingAs($this->user());
        $from = now()->startOfMonth()->toDateString();
        $to = now()->toDateString();
        $response = $this->get('/reports/export?period=this_month&from='.$from.'&to='.$to)->assertOk();
        $this->assertStringStartsWith('Month,Transactions', $response->streamedContent());
    }

    public function test_proportional_discount_allocation_preserves_cents_and_deleted_products(): void
    {
        $u = $this->user();
        $p = $this->product();
        $s = $this->sale($u, $p, 3);
        $s->update(['discount' => 10.01, 'total' => 289.99]);
        $line = $s->items->first();
        $line->update(['quantity' => 1, 'line_total' => 100]);
        $s->items()->create(['product_id' => $p->id, 'p_name' => $p->p_name, 'quantity' => 2, 'unit_price' => 100, 'unit_cost' => 20, 'discount' => 0, 'line_total' => 200]);
        $p->delete();
        $ledger = app(SalesLedger::class)->byProduct(now()->startOfDay(), now()->endOfDay());
        $this->assertEquals(10.01, $ledger->sum('discount'));
        $this->assertEquals(289.99, $ledger->sum('net'));
        $book = app(DailySheetExport::class)->build(now()->startOfDay(), now()->endOfDay(), null, 'today');
        $day = $book->getSheet(0);
        $this->assertNull($day->getCell('L2')->getValue());
        $this->assertEquals(300, $day->getCell('M2')->getCalculatedValue());
        $this->assertEquals(10.01, $day->getCell('L3')->getValue());
        $this->assertEquals(-10.01, $day->getCell('M3')->getCalculatedValue());
        $this->assertEquals(289.99, $day->getCell('M4')->getCalculatedValue());

        $line->update(['discount' => 20, 'line_total' => 80]);
        $s->update(['subtotal' => 280, 'total' => 269.99]);
        $month = app(DailySheetExport::class)->build(now()->startOfMonth(), now()->endOfDay(), null, 'this_month')->getSheet(0);
        $this->assertEquals(20, $month->getCell('E2')->getValue());
        $this->assertEquals(280, $month->getCell('F2')->getValue());
        $this->assertEquals(10.01, $month->getCell('E3')->getValue());
        $this->assertEqualsWithDelta(30.01, $month->getCell('E4')->getCalculatedValue(), 0.000001);
        $this->assertEqualsWithDelta(269.99, $month->getCell('F4')->getCalculatedValue(), 0.000001);
    }

    public function test_daily_stock_columns_reconcile_restock_sale_and_void(): void
    {
        $user = $this->user();
        $product = $this->product();
        $sale = $this->sale($user, $product, 2);
        $product->update(['p_quantity' => 8]);
        StockMovement::create(['product_id' => $product->id, 'user_id' => $user->id, 'movement_type' => 'sale',
            'quantity_change' => -2, 'reference' => $sale->receipt_no]);
        $this->actingAs($user)->post('/products/'.$product->id.'/add-stock', ['quantity' => 7])->assertRedirect();
        $day = app(DailySheetExport::class)->build(now()->startOfDay(), now()->endOfDay(), null, 'today')->getSheet(0);
        $this->assertEquals(10, $day->getCell('D2')->getValue());
        $this->assertEquals(7, $day->getCell('E2')->getValue());
        $this->assertEquals(15, $day->getCell('I2')->getCalculatedValue());
        $this->post('/pos/void/'.$sale->id, ['void_reason' => 'Duplicate'])->assertRedirect();
        $day = app(DailySheetExport::class)->build(now()->startOfDay(), now()->endOfDay(), null, 'today')->getSheet(0);
        $this->assertEquals(17, $day->getCell('I2')->getCalculatedValue());
        $this->assertEquals(0, $day->getCell('M2')->getCalculatedValue());
    }

    public function test_activity_paginates_without_losing_older_events(): void
    {
        $user = $this->user();
        $product = $this->product();
        for ($i = 0; $i < 60; $i++) {
            StockMovement::create(['product_id' => $product->id, 'user_id' => $user->id, 'movement_type' => 'purchase',
                'quantity_change' => 1, 'notes' => 'Delivery '.$i]);
        }
        $response = $this->actingAs($user)->get('/activity')->assertOk();
        $this->assertSame(60, $response->viewData('feed')->total());
        $this->assertSame(50, $response->viewData('feed')->count());
        $response = $this->get('/activity?page=2')->assertOk();
        $this->assertSame(10, $response->viewData('feed')->count());
    }

    public function test_calendar_ranges_work_at_month_end_and_category_change_keeps_sku(): void
    {
        $this->travelTo(Carbon::parse('2026-03-31 12:00:00'));
        [$from, $to] = ReportPeriod::range('3_months');
        $this->assertSame('2026-01-01', $from->toDateString());
        $this->assertSame('2026-03-31', $to->toDateString());
        [$from, $to] = ReportPeriod::range('last_month');
        $this->assertSame('2026-02-01', $from->toDateString());
        $this->assertSame('2026-02-28', $to->toDateString());
        $product = $this->product();
        $sku = $product->sku;
        $category = Category::create(['category_name' => 'Shirts']);
        $product->update(['category_id' => $category->id]);
        $this->assertSame($sku, $product->fresh()->sku);
    }

    public function test_all_time_activity_includes_stock_history_before_first_sale(): void
    {
        $user = $this->user();
        $product = $this->product();
        StockMovement::forceCreate(['product_id' => $product->id, 'user_id' => $user->id, 'movement_type' => 'purchase',
            'quantity_change' => 1, 'notes' => 'Early delivery', 'created_at' => now()->subMonths(8)]);
        $response = $this->actingAs($user)->get('/activity?period=all_time')->assertOk();
        $this->assertSame(1, $response->viewData('feed')->total());
        $response->assertSee('Early delivery');
    }
}
