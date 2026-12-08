<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NotificationReadTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role));

        return $user;
    }

    private function notice(User $user, string $title = 'New notice', bool $read = false): string
    {
        $id = (string) Str::uuid();
        $user->notifications()->create([
            'id' => $id, 'type' => 'test', 'data' => ['title' => $title],
            'read_at' => $read ? now() : null,
        ]);

        return $id;
    }

    private function low(): Product
    {
        return Product::create(['p_name' => 'Low shirt', 'p_quantity' => 2, 'reorder_level' => 5, 'is_active' => true]);
    }

    public function test_admin_mark_all_persists_dynamic_reads_without_resolving_stock_or_requests(): void
    {
        $admin = $this->user();
        $other = $this->user();
        $staff = $this->user('employee');
        $product = $this->low();
        $request = StockRequest::create(['product_id' => $product->id, 'requested_by' => $staff->id,
            'quantity_change' => 3, 'status' => 'pending']);
        $this->notice($admin);
        $this->notice($other);
        $this->actingAs($admin)->getJson('/notifications')->assertJsonPath('unread', 3);
        $this->postJson('/notifications/seen', ['all' => true])->assertOk();
        $this->travel(1)->hours();
        $this->getJson('/notifications')->assertJsonPath('unread', 0)->assertJsonCount(3, 'items');
        $this->assertSame(2, $product->fresh()->p_quantity);
        $this->assertSame('pending', $request->fresh()->status);
        $this->actingAs($other)->getJson('/notifications')->assertJsonPath('unread', 3);
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_newest_real_events_are_above_old_stock_alerts_and_unread_precedes_read(): void
    {
        $admin = $this->user();
        $product = $this->low();
        $product->forceFill(['updated_at' => now()->subDays(5)])->saveQuietly();
        $id = $this->notice($admin, 'Recent notice');
        $feed = $this->actingAs($admin)->getJson('/notifications')->assertOk()->json('items');
        $this->assertSame('db_'.$id, $feed[0]['unique_id']);
        $this->postJson('/notifications/seen', ['notification_ids' => [$id]])->assertOk();
        $feed = $this->getJson('/notifications')->assertOk()->json('items');
        $this->assertSame('low_'.$product->id, $feed[0]['unique_id']);
        $this->assertTrue($feed[0]['unread']);
        $this->assertFalse($feed[1]['unread']);
        $this->assertSame(2, $feed[0]['priority']);
    }

    public function test_changed_stock_becomes_unread_again_and_stale_read_cannot_hide_the_change(): void
    {
        $admin = $this->user();
        $product = $this->low();
        $old = $this->actingAs($admin)->getJson('/notifications')->json('items.0');
        $this->postJson('/notifications/seen', ['all' => true])->assertOk();
        $this->travel(2)->seconds();
        $product->update(['p_quantity' => 0]);
        $this->postJson('/notifications/seen', ['dynamic_reads' => [
            ['unique_id' => $old['unique_id'], 'version' => $old['version']],
        ]])->assertOk();
        $current = $this->getJson('/notifications')->assertJsonPath('unread', 1)->json('items.0');
        $this->assertSame('out', $current['type']);
        $this->assertSame(3, $current['priority']);
        $this->postJson('/notifications/seen', ['dynamic_reads' => [
            ['unique_id' => $current['unique_id'], 'version' => $current['version']],
        ]])->assertOk();
        $this->getJson('/notifications')->assertJsonPath('unread', 0);
    }

    public function test_staff_mark_all_updates_all_own_decisions_and_keeps_new_updates_unread(): void
    {
        $staff = $this->user('employee');
        $other = $this->user('employee');
        $product = $this->low();
        for ($i = 0; $i < 25; $i++) {
            StockRequest::create(['product_id' => $product->id, 'requested_by' => $staff->id,
                'quantity_change' => 1, 'status' => 'approved', 'reviewed_at' => now()]);
            $this->notice($staff);
        }
        $foreign = StockRequest::create(['product_id' => $product->id, 'requested_by' => $other->id,
            'quantity_change' => 1, 'status' => 'approved', 'reviewed_at' => now()]);
        $this->actingAs($staff)->postJson('/notifications/seen', ['all' => true])->assertOk();
        $this->assertSame(0, $staff->unreadNotifications()->count());
        $this->assertSame(0, StockRequest::where('requested_by', $staff->id)->whereNull('requester_read_at')->count());
        $this->assertNull($foreign->fresh()->requester_read_at);
        $this->getJson('/notifications')->assertJsonPath('unread', 0);
        $this->travel(2)->seconds();
        $this->notice($staff, 'Later notice');
        StockRequest::create(['product_id' => $product->id, 'requested_by' => $staff->id,
            'quantity_change' => 1, 'status' => 'rejected', 'reviewed_at' => now()]);
        $this->getJson('/notifications')->assertJsonPath('unread', 2);
    }

    public function test_staff_cannot_mark_admin_alerts_or_another_users_notifications(): void
    {
        $admin = $this->user();
        $product = $this->low();
        $notice = $this->notice($admin);
        $item = $this->actingAs($admin)->getJson('/notifications')->json('items.0');
        $this->actingAs($this->user('employee'))->postJson('/notifications/seen', [
            'notification_ids' => [$notice],
            'dynamic_reads' => [['unique_id' => $item['unique_id'], 'version' => str_repeat('a', 64)]],
        ])->assertOk();
        $this->assertSame(1, $admin->unreadNotifications()->count());
        $this->assertDatabaseCount('notification_reads', 0);
    }
}
