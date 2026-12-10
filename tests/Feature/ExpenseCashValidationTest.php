<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\User;
use App\Services\CashService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExpenseCashValidationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($admin);
        return $admin;
    }

    private function payload(string $amount, ?string $date = null): array
    {
        return ['expense_date' => $date ?? today()->toDateString(), 'expense_category' => 'Other',
            'description' => 'Parcel payment', 'amount' => $amount];
    }

    public function test_expense_limit_includes_exact_balance_and_rejects_one_cent_over(): void
    {
        $this->admin();
        $this->post(route('cash.open'), ['opening_amount' => 1000])->assertSessionHasNoErrors();
        $this->get(route('expenses.index'))->assertOk()->assertViewHas('cashOnHand', 1000.0)
            ->assertSee('Available cash on hand');
        foreach (['1000.01', '1500', '0', '-1', '0.001'] as $invalid) {
            $this->post(route('expenses.store'), $this->payload($invalid))->assertSessionHasErrors('amount');
        }
        $this->assertDatabaseCount('expense', 0);
        $this->assertEquals(1000, app(CashService::class)->figures(today())['on_hand']);
        $this->post(route('expenses.store'), $this->payload('999.99'))->assertSessionHasNoErrors();
        $this->assertEquals(0.01, app(CashService::class)->figures(today())['on_hand']);
        $this->post(route('expenses.store'), $this->payload('0.01'))->assertSessionHasNoErrors();
        $this->assertEquals(0, app(CashService::class)->figures(today())['on_hand']);
        $this->post(route('expenses.store'), $this->payload('0.01'))->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('expense', 2);
    }

    public function test_stale_form_is_rechecked_after_remittance(): void
    {
        $this->admin();
        $this->post(route('cash.open'), ['opening_amount' => 1000])->assertSessionHasNoErrors();
        $this->get(route('expenses.index'))->assertViewHas('cashOnHand', 1000.0);
        $this->post(route('cash.remit'), ['request_id' => (string) Str::uuid(), 'amount' => 750])->assertSessionHasNoErrors();
        $this->post(route('expenses.store'), $this->payload('500'))->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('expense', 0);
        $this->post(route('expenses.store'), $this->payload('250'))->assertSessionHasNoErrors();
        $this->assertEquals(0, app(CashService::class)->figures(today())['on_hand']);
    }

    public function test_backdate_cannot_bypass_available_cash_and_staff_cannot_record_directly(): void
    {
        $this->admin();
        $this->post(route('cash.open'), ['opening_amount' => 1000])->assertSessionHasNoErrors();
        $this->post(route('expenses.store'), $this->payload('500', today()->subDay()->toDateString()))
            ->assertSessionHasErrors('amount');
        $staff = User::factory()->create();
        $staff->assignRole(Role::findOrCreate('employee', 'web'));
        $this->actingAs($staff)->post(route('expenses.store'), $this->payload('10'))->assertForbidden();
        $this->assertDatabaseCount('expense', 0);
    }
}
