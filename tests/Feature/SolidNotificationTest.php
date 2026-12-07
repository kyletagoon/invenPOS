<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\NotificationFeedService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SolidNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        Role::findOrCreate($role, 'web');
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function notification(User $user, bool $read = false): string
    {
        $id = (string) Str::uuid();
        $user->notifications()->create([
            'id' => $id, 'type' => 'test-notification',
            'data' => ['title' => 'Test notice', 'body' => 'Test detail'],
            'read_at' => $read ? now() : null,
        ]);

        return $id;
    }

    public function test_admin_feed_keeps_json_fields_and_only_pending_stock_requests(): void
    {
        $admin = $this->user('admin');
        $employee = $this->user('employee');
        $product = Product::create(['p_name' => 'Low product', 'p_quantity' => 2, 'reorder_level' => 5, 'is_active' => true]);
        foreach (['pending', 'approved'] as $status) {
            StockRequest::create(['product_id' => $product->id, 'requested_by' => $employee->id, 'quantity_change' => 2, 'status' => $status]);
        }
        $this->notification($admin, true);
        $this->notification($employee);

        $response = $this->actingAs($admin)->getJson('/notifications')->assertOk()
            ->assertJsonCount(3, 'items')->assertJsonPath('unread', 2);
        $items = collect($response->json('items'));
        $this->assertEqualsCanonicalizing(['info', 'low', 'pending'], $items->pluck('type')->all());
        $this->assertSame('Requested +2 for Low product', $items->firstWhere('type', 'pending')['body']);
        foreach ($items as $item) {
            $this->assertArrayNotHasKey('time_raw', $item);
            foreach (['id', 'type', 'title', 'body', 'url', 'ago', 'unread', 'unique_id'] as $key) {
                $this->assertArrayHasKey($key, $item);
            }
        }
    }

    public function test_employee_feed_excludes_other_users_pending_requests_and_low_stock(): void
    {
        $employee = $this->user('employee');
        $other = $this->user('employee');
        $product = Product::create(['p_name' => 'Low product', 'p_quantity' => 1, 'reorder_level' => 5, 'is_active' => true]);
        foreach ([[$employee, 'approved'], [$employee, 'rejected'], [$employee, 'pending'], [$other, 'approved']] as [$user, $status]) {
            StockRequest::create(['product_id' => $product->id, 'requested_by' => $user->id, 'quantity_change' => 2, 'status' => $status]);
        }
        $ownId = $this->notification($employee);
        $this->notification($other);

        $feed = app(NotificationFeedService::class)->for($employee);
        $this->assertSame(3, $feed['unread']);
        $this->assertEqualsCanonicalizing(['info', 'approved', 'rejected'], $feed['items']->pluck('type')->all());
        $this->assertSame('db_'.$ownId, $feed['items']->firstWhere('type', 'info')['unique_id']);
        $this->actingAs($employee)->getJson('/notifications')->assertOk()->assertJsonCount(3, 'items');
    }

    public function test_employee_reads_visible_decisions_and_later_decisions_stay_unread(): void
    {
        $employee = $this->user('employee');
        $other = $this->user('employee');
        $product = Product::create(['p_name' => 'Bag', 'p_quantity' => 4]);
        $makeRequest = fn (User $user, string $status) => StockRequest::create([
            'product_id' => $product->id, 'requested_by' => $user->id,
            'quantity_change' => 1, 'status' => $status,
        ]);
        $approved = $makeRequest($employee, 'approved');
        $rejected = $makeRequest($employee, 'rejected');
        $pending = $makeRequest($employee, 'pending');
        $foreign = $makeRequest($other, 'approved');
        $notice = $this->notification($employee);
        $this->actingAs($employee)->getJson('/notifications')->assertJsonPath('unread', 3);

        $later = $makeRequest($employee, 'approved');
        $newNotice = $this->notification($employee);
        $seen = ['notification_ids' => [$notice], 'request_ids' => [
            $approved->id, $rejected->id, $pending->id, $foreign->id,
        ]];
        $this->postJson('/notifications/seen', $seen)->assertOk();
        $this->postJson('/notifications/seen', $seen)->assertOk();
        $items = collect($this->getJson('/notifications')->assertJsonPath('unread', 2)->json('items'));
        $this->assertEqualsCanonicalizing(['req_'.$later->id, 'db_'.$newNotice], $items->where('unread', true)->pluck('unique_id')->all());
        $this->assertNull($foreign->fresh()->requester_read_at);
        $pending->update(['status' => 'rejected', 'reviewed_at' => now()]);
        $this->getJson('/notifications')->assertJsonPath('unread', 3);
    }

    public function test_seen_marks_only_own_database_notifications_and_keeps_feed_cap(): void
    {
        $employee = $this->user('employee');
        $other = $this->user('employee');
        $this->notification($employee);
        $this->notification($other);
        $this->actingAs($employee)->postJson('/notifications/seen')->assertOk()->assertJson(['success' => true]);
        $this->assertSame(0, $employee->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
        for ($i = 0; $i < 20; $i++) {
            $this->notification($employee);
        }
        $this->assertCount(15, app(NotificationFeedService::class)->for($employee)['items']);
    }
}
