<?php

namespace Tests\Feature;

use App\Models\ExpenseRequest;
use App\Models\User;
use App\Services\CashService;
use App\Services\DailySheetExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExpenseRequestTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role, 'web'));
        return $user;
    }

    private function payload(float $amount = 500): array
    {
        return ['request_id' => (string) Str::uuid(), 'amount' => $amount, 'expense_category' => 'Other', 'description' => 'Payment for delivered parcel'];
    }

    public function test_approval_releases_cash_once_and_updates_reports(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user('employee');
        $this->actingAs($admin)->post(route('cash.open'), ['opening_amount' => 1000])->assertSessionHasNoErrors();
        $data = $this->payload();
        $this->actingAs($staff)->get(route('expense-requests.index'))->assertOk();
        $this->post(route('expense-requests.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('expense-requests.store'), $data)->assertSessionHasNoErrors();
        $row = ExpenseRequest::sole();
        $this->assertDatabaseCount('expense', 0);
        $this->assertEquals(1000, app(CashService::class)->figures(today())['on_hand']);
        $this->patch(route('expense-requests.approve', $row))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.expense-approvals.index'))->assertSee($data['description']);
        $this->patch(route('expense-requests.approve', $row))->assertSessionHasNoErrors();
        $this->patch(route('expense-requests.approve', $row))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('expense', 1);
        $this->assertEquals(500, app(CashService::class)->figures(today())['on_hand']);
        $this->post(route('cash.remit'), ['request_id' => (string) Str::uuid(), 'amount' => 501])->assertSessionHasErrors(['amount'], null, 'remit');
        $this->post(route('cash.remit'), ['request_id' => (string) Str::uuid(), 'amount' => 100])->assertSessionHasNoErrors();
        $this->assertEquals(400, app(CashService::class)->figures(today())['on_hand']);
        $sheet = app(DailySheetExport::class)->build(today(), now()->endOfDay(), 400)->getSheet(0);
        $rows = array_column($sheet->rangeToArray('A1:A'.$sheet->getHighestRow()), 0);
        $index = array_search('opening balance', $rows, true);
        $this->assertNotFalse($index);
        $this->assertEquals(400, $sheet->getCell('B'.($index + 1))->getCalculatedValue());
        $this->actingAs($staff)->get('/activity')->assertOk()->assertSee('Expense request approved');
    }

    public function test_rejection_insufficient_cash_and_privacy(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user('employee');
        $payload = array_replace($this->payload(), ['description' => 'Private expense for invoice '.Str::uuid()]);
        $this->actingAs($staff)->post(route('expense-requests.store'), $payload)->assertSessionHasNoErrors();
        $row = ExpenseRequest::sole();
        $this->get(route('expense-requests.index'))->assertOk()->assertSee($row->description);
        $this->actingAs($this->user('employee'))->get(route('expense-requests.index'))->assertOk()
            ->assertDontSee($row->description)
            ->assertViewHas('requests', fn ($requests) => $requests->total() === 0);
        $this->actingAs($admin)->patch(route('expense-requests.approve', $row))->assertSessionHasErrors('amount');
        $this->assertSame('pending', $row->fresh()->status);
        $this->patch(route('expense-requests.reject', $row), ['review_note' => 'Not required'])->assertSessionHasNoErrors();
        $this->patch(route('expense-requests.approve', $row))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('expense', 0);
        $this->actingAs($staff)->get(route('expense-requests.index'))->assertSee('Not required');
        foreach ([0, -5, 1.234] as $amount) {
            $this->post(route('expense-requests.store'), $this->payload($amount))->assertSessionHasErrors('amount');
        }
    }
    public function test_only_owner_can_cancel_pending_request_without_releasing_cash(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user('employee');
        $other = $this->user('employee');
        $this->actingAs($admin)->post(route('cash.open'), ['opening_amount' => 1000])->assertSessionHasNoErrors();
        $this->actingAs($staff)->post(route('expense-requests.store'), $this->payload())->assertSessionHasNoErrors();
        $row = ExpenseRequest::sole();
        $url = route('expense-requests.cancel', $row);
        $this->actingAs($other)->patch($url)->assertForbidden();
        $this->actingAs($admin)->patch($url)->assertForbidden();
        $this->actingAs($staff)->patch($url)->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $row->fresh()->status);
        $this->actingAs($admin)->patch(route('expense-requests.approve', $row))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $row->fresh()->status);
        $this->assertDatabaseCount('expense', 0);
        $this->assertEquals(1000, app(CashService::class)->figures(today())['on_hand']);
        $this->getJson('/notifications')->assertJsonPath('unread', 0);
        $this->get('/activity')->assertOk()->assertSee('Expense request cancelled');
    }

    public function test_void_requires_cash_return_confirmation_and_restores_cash_once(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('cash.open'), ['opening_amount' => 1000])->assertSessionHasNoErrors();
        $this->post(route('expenses.store'), [
            'expense_date' => today()->toDateString(), 'expense_category' => 'Other',
            'description' => 'Parcel', 'amount' => 500,
        ])->assertSessionHasNoErrors();
        $expense = \App\Models\Expense::sole();
        $url = route('expenses.void', $expense);
        $this->patch($url, ['void_reason' => 'Entered twice'])->assertSessionHasErrors('cash_restored');
        $this->assertEquals(500, app(CashService::class)->figures(today())['on_hand']);
        $this->patch($url, ['void_reason' => 'Entered twice', 'cash_restored' => '1'])->assertSessionHasNoErrors();
        $this->patch($url, ['void_reason' => 'Repeated', 'cash_restored' => '1'])->assertSessionHasNoErrors();
        $this->assertEquals(1000, app(CashService::class)->figures(today())['on_hand']);
        $this->assertSame('Entered twice', $expense->fresh()->void_reason);
    }
    public function test_expense_pages_are_role_specific_and_links_follow_the_viewer(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user('employee');
        $adminUrl = route('admin.expense-approvals.index');
        $staffUrl = route('expense-requests.index');

        $this->get($adminUrl)->assertRedirect(route('login'));
        $this->get($staffUrl)->assertRedirect(route('login'));

        $this->actingAs($staff)->get($adminUrl)->assertForbidden();
        $this->get($staffUrl)->assertOk()->assertViewHas('admin', false);
        $this->get(route('dashboard'))->assertOk()->assertSee($staffUrl);
        $this->post(route('expense-requests.store'), $this->payload())->assertRedirect($staffUrl);
        $row = ExpenseRequest::sole();
        $this->patch(route('expense-requests.approve', $row))->assertForbidden();
        $this->patch(route('expense-requests.reject', $row), ['review_note' => 'Denied'])->assertForbidden();
        $this->get('/activity')->assertOk()->assertSee($staffUrl)->assertDontSee($adminUrl)
            ->assertViewHas('feed', fn ($feed) => collect($feed->items())->firstWhere('title', 'Expense request submitted')['url'] === $staffUrl);

        $this->actingAs($admin)->get($staffUrl)->assertForbidden();
        $this->get($adminUrl)->assertOk()->assertViewHas('admin', true)->assertSee($row->description);
        $this->get(route('dashboard'))->assertOk()->assertSee($adminUrl);
        $this->get('/activity?user_id='.$staff->id)->assertOk()->assertSee($adminUrl)->assertDontSee($staffUrl)
            ->assertViewHas('feed', fn ($feed) => collect($feed->items())->firstWhere('title', 'Expense request submitted')['url'] === $adminUrl);
        $this->post(route('expense-requests.store'), $this->payload())->assertForbidden();
        $this->patch(route('expense-requests.cancel', $row))->assertForbidden();
        $this->assertSame('pending', $row->fresh()->status);
        $this->assertDatabaseCount('expense', 0);
    }

}

