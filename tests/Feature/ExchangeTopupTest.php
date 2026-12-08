<?php

namespace Tests\Feature;

use App\Contracts\PaymentReferenceRepository;
use App\Exports\SalesCsvExporter;
use App\Models\CashOpening;
use App\Models\Exchange;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\CashService;
use App\Services\DailySheetExport;
use App\Services\EPaymentReport;
use App\Services\ExchangeService;
use App\Services\ReportService;
use App\Support\PaymentReference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExchangeTopupTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin', 'web');
        $this->user = User::factory()->create();
        $this->user->assignRole('admin');
        $this->actingAs($this->user);
    }

    private function product(float $price, float $cost = 40): Product
    {
        return Product::create(['p_name' => 'Product '.Str::random(6), 'selling_price' => $price,
            'cost_price' => $cost, 'p_quantity' => 10, 'is_active' => true]);
    }

    private function sale(Product $product, int $qty = 2, ?float $total = null): Sale
    {
        $subtotal = (float) $product->selling_price * $qty;
        $total ??= $subtotal;
        $sale = Sale::create(['receipt_no' => 'R-'.Str::random(10), 'user_id' => $this->user->id,
            'subtotal' => $subtotal, 'discount' => $subtotal - $total, 'total' => $total, 'status' => 'completed']);
        $sale->items()->create(['product_id' => $product->id, 'p_name' => $product->p_name,
            'quantity' => $qty, 'unit_price' => $product->selling_price, 'unit_cost' => $product->cost_price,
            'discount' => 0, 'line_total' => $subtotal]);
        $sale->payments()->create(['m_payment' => 'cash', 'amount' => $total]);

        return $sale;
    }

    private function data(Sale $sale, Product $replacement, int $returnQty = 2, int $replaceQty = 1): array
    {
        return ['client_uuid' => (string) Str::uuid(), 'original_sale_id' => $sale->id,
            'returns' => [$sale->items->first()->id => ['quantity' => $returnQty, 'condition' => 'good']],
            'items' => [['product_id' => $replacement->id, 'quantity' => $replaceQty]]];
    }

    private function exchange(Sale $sale, array $data): Exchange
    {
        return app(ExchangeService::class)->process($this->user, $sale, $data['returns'], $data['items'],
            $data['reason'] ?? null, $data['payment'] ?? null, $data['client_uuid'] ?? null);
    }

    public function test_two_returned_items_can_buy_one_higher_value_item_and_cash_is_counted_once(): void
    {
        $old = $this->product(100);
        $sale = $this->sale($old);
        $new = $this->product(250, 90);
        $data = $this->data($sale, $new) + ['payment' => ['method' => 'cash', 'amount' => 100]];
        $this->post(route('exchange.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
        $exchange = Exchange::firstOrFail();
        $this->assertEquals(200, $exchange->return_credit);
        $this->assertEquals(250, $exchange->replacement_total);
        $this->assertEquals(50, $exchange->top_up_amount);
        $this->assertEquals(100, $exchange->amount_received);
        $this->assertEquals(50, $exchange->change_amount);
        $this->assertEquals(10, $exchange->cost_adjustment);
        $this->assertSame(1, Sale::count());
        $this->assertNull($exchange->exchange_sale_id);
        $this->assertEquals(50, $exchange->payments->sum('amount'));
        $this->assertNull($exchange->payments->first()->sale_id);
        $this->assertSame(12, $old->fresh()->p_quantity);
        $this->assertSame(9, $new->fresh()->p_quantity);
        $this->assertSame(250.0, app(CashService::class)->cashSales(today()->startOfDay(), today()->endOfDay()));
        $summary = app(ReportService::class)->summary(today()->startOfDay(), today()->endOfDay());
        $this->assertSame(250.0, $summary['total']);
        $this->assertSame(50.0, $summary['exchange_topups']);
        $this->assertSame(90.0, $summary['cost']);
        $this->assertSame(160.0, $summary['gross_profit']);
        $this->assertSame(1, $summary['transactions']);
        $this->assertSame(250.0, (float) app(ReportService::class)->dailySales(today()->startOfDay(), today()->endOfDay())->first()->total);
        $this->get(route('exchange.memo', $exchange))->assertOk()->assertSee('ADDITIONAL PAYMENT: ₱50.00')->assertSee($new->p_name);
    }

    public function test_electronic_topup_requires_full_reference_and_manual_confirmation(): void
    {
        $sale = $this->sale($this->product(100));
        $new = $this->product(250);
        $data = $this->data($sale, $new) + ['payment' => ['method' => 'gcash', 'amount' => 50, 'reference_no' => '00123456789', 'manually_verified' => false]];
        $this->post(route('exchange.store'), $data)->assertSessionHasErrors();
        $this->assertSame(0, Exchange::count());
        $this->assertSame(10, $new->fresh()->p_quantity);
        $data['payment']['manually_verified'] = true;
        $invalid = $data;
        $invalid['payment']['reference_no'] = 'ABC123456789';
        $this->post(route('exchange.store'), $invalid)->assertSessionHasErrors();
        $this->post(route('exchange.store'), $data)->assertSessionHasNoErrors();
        $payment = Exchange::firstOrFail()->payments->firstOrFail();
        $this->assertSame('00123456789', $payment->reference_no);
        $this->assertSame($this->user->id, $payment->manually_verified_by);
        $this->assertNotNull($payment->manually_verified_at);
        $this->assertSame(200.0, app(CashService::class)->cashSales(today()->startOfDay(), today()->endOfDay()));
        $rows = app(EPaymentReport::class)->rows(today()->startOfDay(), today()->endOfDay());
        $this->assertSame('00123456789', $rows->first()->reference_no);
        $this->assertEquals(50, $rows->first()->amount);
        $sheet = app(DailySheetExport::class)->build(today(), today()->endOfDay(), 200)->getSheet(0);
        $labels = array_column($sheet->rangeToArray('A1:A'.$sheet->getHighestRow()), 0);
        foreach (['Exchange top-ups received' => 50, 'Total Sales' => 250, 'GCASH' => 50] as $label => $amount) {
            $index = array_search($label, $labels, true);
            $this->assertNotFalse($index);
            $this->assertEquals($amount, $sheet->getCell('B'.($index + 1))->getCalculatedValue());
        }
        $total = array_search('Total Sales', $labels, true) + 1;
        $this->assertSame('EQUAL', $sheet->getCell('C'.$total)->getCalculatedValue());
        $this->get('/reports')->assertOk()->assertSee('00123456789')->assertSee('Exchange EX-');
        $feed = app(ActivityService::class)->feed($this->user, today()->startOfDay(), today()->endOfDay())->firstWhere('type', 'exchange');
        $this->assertStringContainsString('Top-up: 50.00', $feed['detail']);
        $this->assertStringContainsString('00123456789', $feed['detail']);
    }

    public function test_cheaper_basket_insufficient_cash_and_electronic_overpayment_roll_back(): void
    {
        $sale = $this->sale($this->product(100));
        $cheap = $this->product(199);
        $this->post(route('exchange.store'), $this->data($sale, $cheap))->assertSessionHasErrors();
        $new = $this->product(250);
        $data = $this->data($sale, $new);
        foreach ([['method' => 'cash', 'amount' => 49], ['method' => 'gcash', 'amount' => 60,
            'reference_no' => '0123456789', 'manually_verified' => true]] as $payment) {
            $this->post(route('exchange.store'), $data + ['payment' => $payment])->assertSessionHasErrors();
        }
        $this->assertSame(0, Exchange::count());
        $this->assertSame(10, $new->fresh()->p_quantity);
        $this->assertSame(1, Payment::count());
    }

    public function test_references_cannot_be_reused_between_sale_and_exchange_even_when_precheck_misses(): void
    {
        $sale = $this->sale($this->product(100));
        $existing = $sale->payments->first();
        $existing->update(['m_payment' => 'gcash', 'reference_no' => '00123987654',
            'reference_key' => PaymentReference::key('gcash', '00123987654')]);
        $new = $this->product(250);
        $data = $this->data($sale, $new) + ['payment' => ['method' => 'gcash', 'amount' => 50,
            'reference_no' => '00123987654', 'manually_verified' => true]];
        $this->post(route('exchange.store'), $data)->assertSessionHasErrors();
        app()->instance(PaymentReferenceRepository::class, new class implements PaymentReferenceRepository
        {
            public function receiptUsing(string $method, string $reference): ?string
            {
                return null;
            }
        });
        $this->post(route('exchange.store'), $data)->assertSessionHasErrors();
        $this->assertSame(0, Exchange::count());
        $this->assertSame(1, Payment::count());
        $this->assertSame(10, $new->fresh()->p_quantity);
    }

    public function test_retry_does_not_charge_twice_or_move_stock_twice(): void
    {
        $old = $this->product(100);
        $sale = $this->sale($old);
        $new = $this->product(250);
        $data = $this->data($sale, $new) + ['payment' => ['method' => 'cash', 'amount' => 50]];
        $a = $this->exchange($sale, $data);
        $b = $this->exchange($sale, $data);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Exchange::count());
        $this->assertSame(2, Payment::count());
        $this->assertSame(12, $old->fresh()->p_quantity);
        $this->assertSame(9, $new->fresh()->p_quantity);
    }

    public function test_partial_return_credit_allocates_every_original_cent_once(): void
    {
        $old = $this->product(3.34, 1);
        $sale = $this->sale($old, 3, 10.00);
        $new = $this->product(3.34, 1);
        $credits = [];
        foreach ([0.01, 0.00, 0.01] as $topup) {
            $data = $this->data($sale, $new, 1);
            if ($topup > 0) {
                $data['payment'] = ['method' => 'cash', 'amount' => $topup];
            }
            $exchange = $this->exchange($sale, $data);
            $credits[] = (float) $exchange->return_credit;
        }
        $this->assertSame([3.33, 3.34, 3.33], $credits);
        $this->assertEquals(10, array_sum($credits));
        $this->assertSame([], app(ExchangeService::class)->returnableLines($sale));
    }

    public function test_damaged_returns_keep_original_cost_and_stock_out_of_saleable_inventory(): void
    {
        $old = $this->product(100);
        $sale = $this->sale($old);
        $new = $this->product(250, 90);
        $data = $this->data($sale, $new) + ['payment' => ['method' => 'cash', 'amount' => 50]];
        $data['returns'][$sale->items->first()->id]['condition'] = 'damaged';
        $this->exchange($sale, $data);
        $this->assertSame(10, $old->fresh()->p_quantity);
        $this->assertDatabaseHas('damaged_items', ['product_id' => $old->id, 'quantity' => 2]);
        $summary = app(ReportService::class)->summary(today()->startOfDay(), today()->endOfDay());
        $this->assertSame(170.0, $summary['cost']);
        $this->assertSame(80.0, $summary['gross_profit']);
    }

    public function test_custom_payment_reference_requires_digits_for_exchange_topups(): void
    {
        $sale = $this->sale($this->product(100));
        $new = $this->product(250);
        $data = $this->data($sale, $new) + ['payment' => [
            'method' => 'other', 'other_type' => 'Store Wallet', 'amount' => 50,
            'reference_no' => '00123456789', 'manually_verified' => true,
        ]];
        foreach (['WALLET123', '123-456', '123 456', '12345', str_repeat('1', 41)] as $reference) {
            $invalid = $data;
            $invalid['payment']['reference_no'] = $reference;
            $this->post(route('exchange.store'), $invalid)->assertSessionHasErrors('payments');
        }
        $this->assertSame(0, Exchange::count());
        $this->assertSame(10, $new->fresh()->p_quantity);
        $this->post(route('exchange.store'), $data)->assertSessionHasNoErrors();
        $this->assertSame('Store Wallet · 00123456789', Exchange::firstOrFail()->payments->firstOrFail()->reference_no);
    }

    public function test_maya_reference_requires_digits_for_exchange_topups(): void
    {
        $sale = $this->sale($this->product(100));
        $new = $this->product(250);
        $data = $this->data($sale, $new) + ['payment' => [
            'method' => 'maya', 'amount' => 50,
            'reference_no' => '00123456789', 'manually_verified' => true,
        ]];
        foreach (['MAYA1234', '123-456', '123 456', '12345', str_repeat('1', 41)] as $reference) {
            $invalid = $data;
            $invalid['payment']['reference_no'] = $reference;
            $this->post(route('exchange.store'), $invalid)->assertSessionHasErrors('payments');
        }
        $this->assertSame(0, Exchange::count());
        $this->assertSame(10, $new->fresh()->p_quantity);
        $this->post(route('exchange.store'), $data)->assertSessionHasNoErrors();
        $this->assertSame('00123456789', Exchange::firstOrFail()->payments->firstOrFail()->reference_no);
    }

    public function test_all_supported_electronic_methods_share_reference_registry_with_pos(): void
    {
        foreach (['maya', 'card', 'bank_transfer', 'other'] as $index => $method) {
            $sale = $this->sale($this->product(100));
            $payment = ['method' => $method, 'amount' => 50, 'reference_no' => in_array($method, ['maya', 'other'], true) ? '00123456789' : 'PROVIDER123456'.$index, 'manually_verified' => true];
            if ($method === 'other') {
                $payment['other_type'] = 'PayPal';
            }
            $exchange = $this->exchange($sale, $this->data($sale, $this->product(250)) + ['payment' => $payment]);
            $this->assertSame($method, $exchange->payments->first()->m_payment);
            $product = $this->product(50);
            $this->postJson('/pos/checkout', ['items' => [['product_id' => $product->id, 'quantity' => 1]], 'payments' => [$payment]])->assertStatus(422);
            $this->assertSame(10, $product->fresh()->p_quantity);
        }
        $this->assertSame(4, Sale::count());
    }

    public function test_cash_days_and_foreign_cashier_access_are_correct(): void
    {
        $sale = $this->sale($this->product(100));
        $exchange = $this->exchange($sale, $this->data($sale, $this->product(250)) + ['payment' => ['method' => 'cash', 'amount' => 50]]);
        CashOpening::create(['business_date' => today()->toDateString(), 'opening_amount' => 100, 'user_id' => $this->user->id]);
        $day = app(CashService::class)->daysBetween(today()->startOfDay(), today()->endOfDay())->first();
        $this->assertSame(250.0, $day['sales']);
        $this->assertSame(350.0, $day['on_hand']);
        Role::findOrCreate('cashier', 'web');
        $other = User::factory()->create();
        $other->assignRole('cashier');
        $this->actingAs($other)->get(route('exchange.memo', $exchange))->assertForbidden();
    }

    public function test_topup_is_reported_on_exchange_date_and_exports_keep_original_receipt(): void
    {
        $sale = $this->sale($this->product(100));
        $sale->forceFill(['created_at' => now()->subDays(2)])->save();
        $new = $this->product(250, 90);
        $exchange = $this->exchange($sale, $this->data($sale, $new) + ['payment' => ['method' => 'cash', 'amount' => 50]]);
        $from = today()->startOfDay();
        $to = today()->endOfDay();
        $summary = app(ReportService::class)->summary($from, $to);
        $this->assertSame(50.0, $summary['total']);
        $this->assertSame(0, $summary['transactions']);
        $this->assertSame(50.0, app(CashService::class)->cashSales($from, $to));
        $this->assertEquals(50, app(ReportService::class)->byStaff($from, $to)->first()->total);
        $this->assertEquals(50, app(ActivityService::class)->summary($this->user, $from, $to)['sales_total']);
        $book = app(DailySheetExport::class)->build($from, $to, null, 'this_month');
        $this->assertEquals(50, $book->getSheetByName('Exchanges')->getCell('J2')->getValue());
        $this->assertSame($sale->receipt_no, $book->getSheetByName('Exchanges')->getCell('C2')->getValue());
        $this->assertEquals(50, $book->getSheetByName('Report summary')->getCell('B3')->getValue());
        ob_start();
        app(SalesCsvExporter::class)->export($from, $to)->sendContent();
        $csv = ob_get_clean();
        $this->assertStringContainsString('EXCHANGE TOP-UPS RECEIVED', $csv);
        $this->assertStringContainsString($sale->receipt_no, $csv);
        $this->assertSame(1, Sale::count());
        $book->disconnectWorksheets();
        $new->update(['p_name' => 'Changed later', 'selling_price' => 999]);
        $this->get(route('exchange.memo', $exchange))->assertOk()->assertDontSee('Changed later')->assertSee('₱250.00');
    }
}
