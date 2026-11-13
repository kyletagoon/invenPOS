<?php

namespace Tests\Feature;

use App\Exports\SalesCsvExporter;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\DailySheetExport;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NonVatSalesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin', 'web');
        $user = User::factory()->create();
        $user->assignRole('admin');
        $this->actingAs($user);
    }

    private function checkout(): Sale
    {
        $product = Product::create(['p_name' => 'Non VAT shirt', 'cost_price' => 20,
            'selling_price' => 112, 'p_quantity' => 10, 'is_active' => true]);
        $this->postJson('/pos/checkout', [
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'discount_type' => 'fixed', 'discount_value' => 12]],
            'order_discount_type' => 'fixed', 'order_discount_value' => 20,
            'payments' => [['method' => 'cash', 'amount' => 200]],
            'vat_rate' => 12, 'vat_amount' => 21.6,
        ])->assertOk();

        return Sale::latest('id')->firstOrFail();
    }

    private function csv(string $period): array
    {
        ob_start();
        app(SalesCsvExporter::class)->export(today()->startOfMonth(), today()->endOfDay(), $period)->sendContent();
        $csv = ob_get_clean();

        return array_map('str_getcsv', array_filter(explode("\n", trim($csv))));
    }

    public function test_new_checkout_never_adds_or_extracts_vat_despite_legacy_configuration(): void
    {
        foreach ([true, false] as $inclusive) {
            config(['vat.rate' => 12, 'vat.inclusive' => $inclusive]);
            $sale = $this->checkout();
            $this->assertEquals(200, $sale->subtotal);
            $this->assertEquals(20, $sale->discount);
            $this->assertEquals(180, $sale->total);
            $this->assertEquals(0, $sale->vat_rate);
            $this->assertEquals(0, $sale->vat_amount);
            $this->assertEquals(180, $sale->payments->sum('amount'));
            $this->get(route('pos.receipt', $sale))->assertOk()->assertDontSee('VATable')->assertDontSee('VAT (');
        }
        $this->get('/pos')->assertOk()->assertDontSee('VATable')->assertDontSee('vatAmount')->assertDontSee('VAT_RATE');
    }

    public function test_non_vat_reports_and_csv_keep_discounts_totals_and_profit_without_tax_columns(): void
    {
        $this->checkout();
        $summary = app(ReportService::class)->summary(today()->startOfMonth(), today()->endOfDay());
        $this->assertSame(0.0, $summary['vat']);
        $this->assertSame(44.0, $summary['discounts']);
        $this->assertSame(140.0, $summary['gross_profit']);
        $this->get('/reports')->assertOk()->assertDontSee('VAT included')->assertDontSee('Historical VAT')->assertSee('Gross profit = sales − cost of items.');
        $daily = $this->csv('today');
        $this->assertSame(['Receipt', 'Date', 'Cashier', 'Subtotal', 'Discount', 'Total', 'Payments'], $daily[0]);
        $this->assertEquals(224, $daily[1][3]);
        $this->assertEquals(44, $daily[1][4]);
        $this->assertEquals(180, $daily[1][5]);
        $this->assertStringContainsString('cash: 180', $daily[1][6]);
        $monthly = $this->csv('this_month');
        $this->assertSame(['Month', 'Transactions', 'Subtotal', 'Discount', 'Total'], $monthly[0]);
        $this->assertEquals(180, $monthly[1][4]);
        $this->assertEquals(44, $monthly[2][3]);
        $this->assertEquals(180, $monthly[2][4]);
    }

    public function test_non_vat_workbooks_have_correct_columns_and_sum_formulas(): void
    {
        $this->checkout();
        foreach (['today', 'this_month'] as $period) {
            $book = app(DailySheetExport::class)->build(today()->startOfMonth(), today()->endOfDay(), null, $period);
            $list = $book->getSheetByName('Sales list');
            $this->assertSame('Total', $list->getCell('G1')->getValue());
            $this->assertSame('Payments', $list->getCell('H1')->getValue());
            $this->assertEquals(180, $list->getCell('G2')->getValue());
            $this->assertEquals(180, $list->getCell('G4')->getCalculatedValue());
            $this->assertEquals(44, $list->getCell('F4')->getCalculatedValue());
            $this->assertStringContainsString('Cash: 180', $list->getCell('H2')->getValue());
            if ($period === 'this_month') {
                $this->assertSame('Cost of goods', $book->getSheetByName('Report summary')->getCell('A5')->getValue());
            }
            $book->disconnectWorksheets();
        }
    }

    public function test_historical_tax_values_and_receipt_rate_are_preserved(): void
    {
        $sale = $this->checkout();
        $sale->update(['subtotal' => 115, 'discount' => 0, 'total' => 115, 'vat_rate' => 15, 'vat_amount' => 15]);
        $this->get(route('pos.receipt', $sale))->assertOk()->assertSee('VAT (15%)')->assertDontSee('VAT (12%)');
        $daily = $this->csv('today');
        $this->assertSame('Historical VAT', $daily[0][5]);
        $this->assertEquals(15, $daily[1][5]);
        $this->assertEquals(115, $daily[1][6]);
        $monthly = $this->csv('this_month');
        $this->assertSame('Historical VAT', $monthly[0][4]);
        $this->assertEquals(15, $monthly[1][4]);
        $this->assertEquals(115, $monthly[1][5]);
        $book = app(DailySheetExport::class)->build(today()->startOfMonth(), today()->endOfDay(), null, 'this_month');
        $list = $book->getSheetByName('Sales list');
        $this->assertSame('Historical VAT', $list->getCell('G1')->getValue());
        $this->assertEquals(15, $list->getCell('G2')->getValue());
        $this->assertEquals(115, $list->getCell('H4')->getCalculatedValue());
        $this->assertEquals(15, $list->getCell('G4')->getCalculatedValue());
        $this->assertSame('Historical VAT', $book->getSheetByName('Report summary')->getCell('A5')->getValue());
        $this->assertEquals(15, $sale->fresh()->vat_amount);
        $book->disconnectWorksheets();
    }
}
