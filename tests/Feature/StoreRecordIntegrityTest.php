<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\CashService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StoreRecordIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($admin);

        return $admin;
    }

    public function test_receipt_and_copy_use_saved_change_and_drawer_counts_only_net_cash(): void
    {
        $this->admin();
        $product = Product::create(['p_name' => 'Bag', 'selling_price' => 150, 'cost_price' => 80,
            'p_quantity' => 2, 'is_active' => true]);
        $cart = ['client_uuid' => (string) Str::uuid(), 'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 200]]];
        $url = $this->postJson('/pos/checkout', $cart)->assertOk()->json('receipt_url');
        $cart['payments'][0]['amount'] = 500;
        $this->postJson('/pos/checkout', $cart)->assertOk()->assertJsonPath('receipt_url', $url);
        $this->assertEquals(50, Sale::sole()->cash_change);
        foreach ([$url, route('pos.receipt', ['sale' => Sale::sole(), 'copy' => 1, 'change' => 999])] as $receipt) {
            $this->get($receipt)->assertOk()->assertSee('200.00')->assertSee('50.00')->assertSee('Change:')->assertDontSee('999.00');
        }
        $activeRoute = function (string $receipt): string {
            $html = $this->get($receipt)->assertOk()->getContent();
            $document = new \DOMDocument;
            $previous = libxml_use_internal_errors(true);
            $document->loadHTML($html);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $xpath = new \DOMXPath($document);
            $active = $xpath->query('//nav[@aria-label="Main navigation"]//a[@aria-current="page"]');
            $this->assertSame(1, $active->length);

            return $xpath->evaluate('string(//nav[@aria-label="Main navigation"]//a[@aria-current="page"]/@href)');
        };
        $this->assertSame(route('pos.index'), $activeRoute($url));
        $this->assertSame(route('receipts.index'), $activeRoute(route('pos.receipt', ['sale' => Sale::sole(), 'copy' => 1])));
        $this->assertEquals(150, app(CashService::class)->figures(today())['on_hand']);
    }

    public function test_opening_and_remittance_retries_keep_the_original_values(): void
    {
        $first = $this->admin();
        $this->post('/cash/open', ['opening_amount' => 1000])->assertSessionHasNoErrors();
        $this->admin();
        $this->post('/cash/open', ['opening_amount' => 900])->assertSessionHas('cash_status',
            fn ($message) => str_contains($message, '1,000.00') && str_contains($message, $first->name));
        $form = ['request_id' => (string) Str::uuid(), 'amount' => 700];
        $this->post('/cash/remit', $form)->assertSessionHasNoErrors();
        $this->post('/cash/remit', $form)->assertSessionHasNoErrors();
        $form['request_id'] = (string) Str::uuid();
        $this->post('/cash/remit', $form)->assertSessionHasErrorsIn('remit', 'amount');
        $this->assertDatabaseCount('remittances', 1);
        $this->assertEquals(300, app(CashService::class)->figures(today())['on_hand']);
    }

    public function test_expense_void_keeps_first_reason_and_restores_cash(): void
    {
        $user = $this->admin();
        $expense = Expense::create(['description' => 'Taxi', 'expense_date' => today()->toDateString(),
            'amount' => 75, 'user_id' => $user->id]);
        $url = route('expenses.void', $expense);
        $this->patch($url)->assertSessionHasErrors('void_reason');
        $this->patch($url, ['void_reason' => 'Duplicate entry', 'cash_restored' => '1'])->assertSessionHasNoErrors();
        $this->patch($url, ['void_reason' => 'Second reason', 'cash_restored' => '1'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('expense', ['id' => $expense->id, 'amount' => 75, 'voided_by' => $user->id, 'void_reason' => 'Duplicate entry']);
        $this->assertEquals(0, app(CashService::class)->expenses(today()));
        $this->get('/expenses')->assertOk()->assertSee('Duplicate entry')->assertSee('Voided');
    }

    public function test_skip_export_from_each_step_preserves_completed_counts(): void
    {
        $this->admin();
        $product = Product::create(['p_name' => 'Bag', 'selling_price' => 100, 'p_quantity' => 3]);
        $url = route('reports.daily-sheet');
        $this->get('/reports')->assertOk()->assertSee('data-export-without-counting', false)->assertSee('Export without counting cash');
        $this->get($url.'?period=today&skip_cash=1')->assertOk();
        $this->assertDatabaseCount('daily_stock_counts', 0);
        $form = ['period' => 'today', 'actual_stock' => [$product->id => 0]];
        $response = $this->post($url, $form + ['skip_cash' => 1])->assertOk();
        $this->assertStringStartsWith('PK', $response->streamedContent());
        $this->assertDatabaseHas('daily_stock_counts', ['revision' => 1, 'counted_cash' => null]);
        $this->post($url, $form + ['revision' => 1, 'correction_reason' => 'Counted drawer', 'counted' => 125])->assertOk();
        $this->post($url, $form + ['revision' => 2, 'correction_reason' => 'Stock recount', 'skip_cash' => 1])->assertOk();
        $download = $this->get($url.'?period=today&skip_cash=1')->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'pos-report-');
        try {
            file_put_contents($path, $download->streamedContent());
            $sheet = (new Xlsx)->load($path)->getSheet(0);
            $this->assertNull($sheet->getCell('J2')->getValue());
            $cashAndNotes = array_merge(...$sheet->rangeToArray('A1:H'.$sheet->getHighestDataRow(), null, false));
            $this->assertContains('Expected cash on hand', $cashAndNotes);
            $this->assertContains('Uncounted: cash figure is the system estimate.', $cashAndNotes);
        } finally {
            unlink($path);
        }

        $this->assertDatabaseHas('daily_stock_counts', ['revision' => 3, 'counted_cash' => 125]);
    }

    public function test_export_preserves_counts_until_an_explicit_current_revision_is_corrected(): void
    {
        $admin = $this->admin();
        $product = Product::create(['p_name' => 'Bag', 'selling_price' => 150, 'cost_price' => 80,
            'p_quantity' => 2, 'is_active' => true]);
        $form = ['period' => 'today', 'actual_stock' => [$product->id => 2], 'counted' => 150];
        $url = route('reports.daily-sheet.counted');
        $this->post($url, $form)->assertOk();
        $this->get('/reports')->assertOk()->assertSee('Export Reports')->assertDontSee('Reason for correcting the count');
        $this->get($url.'?period=today')->assertOk();
        $form['actual_stock'][$product->id] = 1;
        $this->post($url, $form)->assertSessionHasErrors('actual_stock');
        $form['revision'] = 1;
        $this->post($url, $form)->assertOk();
        $this->post($url, $form)->assertSessionHasErrors('actual_stock');
        $this->assertDatabaseHas('daily_stock_counts', ['revision' => 2, 'counted_cash' => 150]);
        $this->assertDatabaseHas('stock_count_corrections', ['user_id' => $admin->id, 'reason' => '']);
    }
}

