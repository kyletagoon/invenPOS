<?php

namespace Tests\Feature;

use App\Models\ExpenseRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExpenseNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role));
        return $user;
    }

    public function test_expense_notifications_are_scoped_and_readable(): void
    {
        $admin = $this->user('admin');
        $otherAdmin = $this->user('admin');
        $staff = $this->user('employee');
        $other = $this->user('employee');
        $this->actingAs($staff)->post(route('expense-requests.store'), [
            'request_id' => (string) Str::uuid(), 'amount' => 500,
            'expense_category' => 'Other', 'description' => 'Parcel payment',
        ])->assertSessionHasNoErrors();
        $row = ExpenseRequest::sole();
        $this->actingAs($admin)->getJson('/notifications')->assertJsonPath('unread', 1)
            ->assertJsonPath('items.0.title', 'Expense approval needed')
            ->assertJsonPath('items.0.url', route('admin.expense-approvals.index'));
        $item = $this->getJson('/notifications')->json('items.0');
        $this->postJson('/notifications/seen', ['dynamic_reads' => [
            ['unique_id' => $item['unique_id'], 'version' => $item['version']],
        ]])->assertOk();
        $this->getJson('/notifications')->assertJsonPath('unread', 0);
        $this->actingAs($otherAdmin)->getJson('/notifications')->assertJsonPath('unread', 1);
        $this->actingAs($other)->getJson('/notifications')->assertJsonCount(0, 'items');
        $this->actingAs($admin)->patch(route('expense-requests.reject', $row), ['review_note' => 'Not needed'])->assertSessionHasNoErrors();
        $this->getJson('/notifications')->assertJsonCount(0, 'items');
        $this->actingAs($staff)->getJson('/notifications')->assertJsonPath('items.0.title', 'Expense request Rejected')
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('items.0.url', route('expense-requests.index'));
        $this->postJson('/notifications/seen', ['all' => true])->assertOk();
        $this->getJson('/notifications')->assertJsonPath('unread', 0);
        $this->actingAs($other)->getJson('/notifications')->assertJsonCount(0, 'items');
    }
    public function test_expense_feed_limits_items_but_mark_all_covers_older_requests(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user('employee');
        for ($i = 0; $i < 25; $i++) {
            ExpenseRequest::create([
                'request_id' => (string) Str::uuid(), 'requested_by' => $staff->id,
                'amount' => 500, 'expense_category' => 'Other',
                'description' => 'Parcel '.$i, 'status' => 'pending',
            ]);
        }
        $this->actingAs($admin)->getJson('/notifications')->assertJsonCount(20, 'items')->assertJsonPath('unread', 20);
        $this->postJson('/notifications/seen', ['all' => true])->assertOk();
        $this->getJson('/notifications')->assertJsonPath('unread', 0);
        $this->actingAs($staff)->post(route('expense-requests.store'), [
            'request_id' => (string) Str::uuid(), 'amount' => 50,
            'expense_category' => 'Other', 'description' => 'New parcel',
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->getJson('/notifications')->assertJsonPath('unread', 1);
    }
}

