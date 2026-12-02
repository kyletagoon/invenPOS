<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DailySheetExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CashRemittanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_remitting_cash_updates_activity_drawer_and_daily_export(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($admin);
        $this->post(route('cash.open'), ['opening_amount' => 1000])->assertSessionHasNoErrors();
        $this->post(route('cash.remit'), ['request_id' => (string) \Illuminate\Support\Str::uuid(), 'amount' => 250, 'note' => 'Bank deposit'])
            ->assertSessionHasNoErrors()->assertSessionHas('cash_status');

        $this->get('/activity')->assertOk()->assertSee('Remitted cash')->assertSee('Bank deposit');
        $this->get('/dashboard')->assertOk()->assertSee('Remitted cash')
            ->assertViewHas('cashToday', fn ($cash) => $cash['on_hand'] === 750.0);
        $this->get('/reports')->assertOk()->assertSee('"expectedDrawer":750', false);

        foreach ([null, 750.0] as $counted) {
            $sheet = app(DailySheetExport::class)->build(today(), now()->endOfDay(), $counted)->getSheet(0);
            $rows = array_column($sheet->rangeToArray('A1:A'.$sheet->getHighestRow()), 0);
            foreach (['Cash on hand' => 750, 'remittance' => 250, 'Total Sales' => 0, 'opening balance' => 750] as $label => $expected) {
                $index = array_search($label, $rows, true);
                $this->assertNotFalse($index, $label);
                $this->assertEquals($expected, $sheet->getCell('B'.($index + 1))->getCalculatedValue(), $label);
            }
        }
    }
}
