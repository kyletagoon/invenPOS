<?php

namespace Tests\Feature;

use App\Models\DamagedItem;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'employee', array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole(Role::findOrCreate($role));

        return $user;
    }

    private function sale(User $user, string $number, string $status = 'completed'): Sale
    {
        return Sale::create(['user_id' => $user->id, 'receipt_no' => $number, 'subtotal' => 100,
            'total' => 100, 'status' => $status]);
    }

    private function damage(User $user, string $status = 'deducted'): DamagedItem
    {
        $product = Product::create(['p_name' => 'Archive sample', 'p_quantity' => 7, 'selling_price' => 100,
            'cost_price' => 50, 'is_active' => true]);

        return DamagedItem::create(['product_id' => $product->id, 'user_id' => $user->id,
            'quantity' => 2, 'reason' => 'Damaged', 'status' => $status, 'received_date' => today()]);
    }

    public function test_users_are_sorted_and_archive_restore_preserve_history_without_reactivating(): void
    {
        $admin = $this->user('admin', ['name' => 'Z Admin']);
        $inactive = $this->user(attributes: ['name' => 'A Inactive', 'is_active' => false]);
        $staff = $this->user(attributes: ['name' => 'B Active']);
        $sale = $this->sale($staff, 'R-900001');
        $this->actingAs($admin);
        $users = $this->get('/admin/users')->assertOk()->viewData('users');
        $this->assertSame([$staff->id, $admin->id, $inactive->id], $users->pluck('id')->all());
        $this->patch('/admin/users/'.$staff->id.'/archive')->assertSessionHasNoErrors();
        $this->assertNotNull($staff->fresh()->archived_at);
        $this->assertFalse($staff->fresh()->is_active);
        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'user_id' => $staff->id]);
        $this->assertFalse($this->get('/admin/users')->viewData('users')->contains('id', $staff->id));
        $this->get('/admin/users?tab=archive')->assertOk()->assertSee($staff->username)->assertSee('Restore');
        $this->patch('/admin/users/'.$staff->id.'/toggle')->assertSessionHasErrors('account');
        $this->patch('/admin/users/'.$staff->id.'/reset-pin')->assertForbidden();
        $this->patch('/admin/users/'.$staff->id.'/restore')->assertSessionHas('status');
        $this->assertNull($staff->fresh()->archived_at);
        $this->assertFalse($staff->fresh()->is_active);
        // Retrying Restore never deactivates a subsequently activated account.
        $this->patch('/admin/users/'.$staff->id.'/toggle')->assertSessionHas('status');
        $this->patch('/admin/users/'.$staff->id.'/restore')->assertSessionHas('status');
        $this->assertTrue($staff->fresh()->is_active);
    }

    public function test_old_delete_endpoint_archives_users_and_self_access_changes_are_blocked(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user();
        $this->actingAs($admin)->delete('/admin/users/'.$staff->id)->assertSessionHas('status');
        $this->assertDatabaseHas('users', ['id' => $staff->id, 'is_active' => false]);
        $this->assertNotNull($staff->fresh()->archived_at);
        foreach (['archive', 'toggle', 'restore'] as $action) {
            $this->patch('/admin/users/'.$admin->id.'/'.$action)->assertForbidden();
        }
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_archived_accounts_cannot_log_in_or_continue_a_session_even_if_active_flag_is_wrong(): void
    {
        $staff = $this->user(attributes: ['password' => 'Password123!', 'archived_at' => now(), 'is_active' => true]);
        $this->post('/login', ['username' => $staff->username, 'password' => 'Password123!'])->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->actingAs($staff)->getJson('/dashboard')->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_admin_receipt_archive_is_a_status_view_and_staff_permissions_are_preserved(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user();
        $complete = $this->sale($admin, 'R-900002');
        $void = $this->sale($admin, 'R-900003', 'voided');
        $this->actingAs($admin);
        $page = $this->get('/receipts')->assertOk();
        $this->assertSame([$complete->id], $page->viewData('sales')->pluck('id')->all());
        $archive = $this->get('/receipts?tab=archive')->assertOk();
        $this->assertSame([$void->id], $archive->viewData('sales')->pluck('id')->all());
        $this->assertEquals(100, $archive->viewData('totals')['sum']);
        $this->assertDatabaseHas('sales', ['id' => $void->id, 'status' => 'voided']);
        $this->assertEquals(100, $this->get('/dashboard')->viewData('today')['total']);
        $this->actingAs($staff)->get('/receipts?tab=archive')->assertForbidden();
        $this->get('/receipts?q=R-900003')->assertOk()->assertSee('R-900003');
        $this->get('/receipts')->assertOk()->assertDontSee('R-900002')->assertDontSee('R-900003');
    }

    public function test_damage_archive_and_restore_do_not_change_stock_status_or_history(): void
    {
        $admin = $this->user('admin');
        $item = $this->damage($admin);
        $this->actingAs($admin)->patch('/damaged/'.$item->id.'/archive')->assertSessionHas('status');
        $this->assertNotNull($item->fresh()->archived_at);
        $this->assertEquals(7, $item->product->fresh()->p_quantity);
        $this->assertSame('deducted', $item->fresh()->status);
        $this->assertCount(0, $this->get('/damaged')->assertOk()->viewData('items'));
        $this->assertCount(1, $this->get('/damaged?tab=archive')->assertOk()->viewData('items'));
        $this->patch('/damaged/'.$item->id.'/restore')->assertSessionHas('status');
        $this->assertNull($item->fresh()->archived_at);
        $this->assertEquals(7, $item->product->fresh()->p_quantity);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->delete('/damaged/'.$item->id)->assertSessionHas('status');
        $this->assertDatabaseCount('damaged_items', 1);
    }

    public function test_pending_damage_and_staff_archive_requests_are_blocked(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user();
        $pending = $this->damage($staff, 'pending');
        $this->actingAs($admin)->patch('/damaged/'.$pending->id.'/archive')->assertSessionHas('error');
        $this->assertNull($pending->fresh()->archived_at);
        $linked = $this->damage($staff, 'logged');
        $request = StockRequest::create(['product_id' => $linked->product_id, 'requested_by' => $staff->id,
            'quantity_change' => -2, 'status' => 'pending']);
        $linked->forceFill(['stock_request_id' => $request->id])->save();
        $this->patch('/damaged/'.$linked->id.'/archive')->assertSessionHas('error');
        $this->actingAs($staff)->get('/damaged?tab=archive')->assertForbidden();
        foreach (['archive', 'restore'] as $action) {
            $this->patch('/damaged/'.$linked->id.'/'.$action)->assertForbidden();
            $this->patch('/admin/users/'.$admin->id.'/'.$action)->assertForbidden();
        }
        $this->delete('/damaged/'.$linked->id)->assertForbidden();
        $this->assertNull($linked->fresh()->archived_at);
    }
}
