<?php

namespace Tests\Feature;

use App\Exports\SalesCsvExporter;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\DailySheetExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FullSystemSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $name = 'QA admin'): User
    {
        Role::findOrCreate('admin', 'web');
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole('admin');

        return $user;
    }

    private function saleWithFormulaLikeNames(): Sale
    {
        $user = $this->admin('=2+2');
        $product = Product::create(['p_name' => '=1+1', 'cost_price' => 20, 'selling_price' => 100, 'p_quantity' => 10, 'is_active' => true]);
        $sale = Sale::create(['receipt_no' => 'R-QA-TEXT', 'user_id' => $user->id, 'subtotal' => 100, 'total' => 100, 'status' => 'completed']);
        $sale->items()->create(['product_id' => $product->id, 'p_name' => $product->p_name, 'quantity' => 1,
            'unit_price' => 100, 'unit_cost' => 20, 'line_total' => 100, 'discount' => 0]);

        return $sale;
    }

    public function test_deactivated_account_loses_existing_html_session(): void
    {
        $user = $this->admin();
        $this->actingAs($user)->get('/pos')->assertOk();
        $sessionId = session()->getId();
        $user->forceFill(['is_active' => false])->save();
        $this->get('/pos')->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertGuest();
        $this->assertNotSame($sessionId, session()->getId());
    }

    public function test_deactivated_account_cannot_complete_sale_using_existing_session(): void
    {
        $user = $this->admin();
        $product = Product::create(['p_name' => 'Session test', 'selling_price' => 100, 'cost_price' => 20, 'p_quantity' => 10, 'is_active' => true]);
        $this->actingAs($user);
        $user->forceFill(['is_active' => false])->save();
        $this->postJson('/pos/checkout', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 100]],
        ])->assertStatus(401)->assertJsonPath('redirect', route('login'));
        $this->assertGuest();
        $this->assertSame(0, Sale::count());
        $this->assertSame(10, $product->fresh()->p_quantity);
    }

    public function test_finished_accounts_cannot_bypass_current_password_through_setup_endpoint(): void
    {
        $user = $this->admin();
        $user->forceFill(['password' => 'OriginalPass12!', 'must_change_password' => false])->save();
        $this->actingAs($user)->get('/account/password')->assertRedirect(route('account.index'));
        $this->put('/account/password', ['password' => 'DifferentPass12!', 'password_confirmation' => 'DifferentPass12!'])
            ->assertForbidden();
        $this->assertTrue(Hash::check('OriginalPass12!', $user->fresh()->password));
    }

    public function test_initial_account_cannot_use_legacy_void_route_before_password_setup(): void
    {
        $user = $this->admin();
        $user->forceFill(['must_change_password' => true])->save();
        $sale = Sale::create(['receipt_no' => 'R-SETUP-GUARD', 'user_id' => $user->id,
            'subtotal' => 100, 'total' => 100, 'status' => 'completed']);
        $this->actingAs($user)->post('/sales/'.$sale->id.'/void', ['void_reason' => 'Test reason'])
            ->assertRedirect(route('account.password.edit'));
        $this->assertSame('completed', $sale->fresh()->status);
    }

    public function test_workbooks_keep_user_text_literal_and_keep_real_total_formulas(): void
    {
        $this->saleWithFormulaLikeNames();
        foreach (['today', 'this_month'] as $period) {
            $from = $period === 'today' ? today() : today()->startOfMonth();
            $book = app(DailySheetExport::class)->build($from, today()->endOfDay(), null, $period);
            $items = $book->getSheet(0);
            $this->assertSame('=1+1', $items->getCell('A2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $items->getCell('A2')->getDataType());
            $sales = $book->getSheetByName('Sales list');
            $this->assertSame('=2+2', $sales->getCell('C2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sales->getCell('C2')->getDataType());
            $this->assertSame(DataType::TYPE_FORMULA, $sales->getCell('G4')->getDataType());
            $this->assertEquals(100, $sales->getCell('G4')->getCalculatedValue());
            $path = tempnam(sys_get_temp_dir(), 'pos-qa-xlsx-');
            try {
                (new Xlsx($book))->save($path);
                $loaded = IOFactory::load($path);
                $this->assertSame(DataType::TYPE_STRING, $loaded->getSheet(0)->getCell('A2')->getDataType());
                $this->assertSame('=1+1', $loaded->getSheet(0)->getCell('A2')->getValue());
                $this->assertSame(DataType::TYPE_STRING, $loaded->getSheetByName('Sales list')->getCell('C2')->getDataType());
                $this->assertEquals(100, $loaded->getSheetByName('Sales list')->getCell('G4')->getCalculatedValue());
                $loaded->disconnectWorksheets();
            } finally {
                unlink($path);
                $book->disconnectWorksheets();
            }
        }
    }

    public function test_csv_neutralizes_formula_like_cashier_text_without_changing_money(): void
    {
        $this->saleWithFormulaLikeNames();
        ob_start();
        app(SalesCsvExporter::class)->export(today(), today()->endOfDay())->sendContent();
        $csv = ob_get_clean();
        $rows = array_map('str_getcsv', array_filter(explode("\n", trim($csv))));
        $this->assertSame("'=2+2", $rows[1][2]);
        $this->assertSame('100', $rows[1][3]);
        $this->assertSame('100.00', $rows[1][5]);
    }
}
