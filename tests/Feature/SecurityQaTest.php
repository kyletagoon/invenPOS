<?php

namespace Tests\Feature;

use App\Models\DiscountPreset;
use App\Models\PaymentEvidence;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\ProductApprovalService;
use App\Services\StockApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Regression coverage for direct-request security boundaries. */
#[Group('security-audit')]
class SecurityQaTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'employee'): User
    {
        Role::findOrCreate('admin');
        $user = User::factory()->create();
        if ($role !== 'none') {
            $user->assignRole(Role::findOrCreate($role));
        }

        return $user;
    }

    private function product(string $name = 'QA product'): Product
    {
        return Product::create(['p_name' => $name, 'p_quantity' => 5, 'selling_price' => 100,
            'cost_price' => 40, 'is_active' => true]);
    }

    private function cart(Product $product): array
    {
        return ['items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 100]]];
    }

    public function test_sql_payloads_do_not_expand_results_or_authenticate(): void
    {
        $staff = $this->user();
        $other = $this->user('admin');
        $this->product();
        Sale::create(['receipt_no' => 'R-PRIVATE-UNIQUE', 'user_id' => $other->id, 'subtotal' => 100, 'total' => 100, 'status' => 'completed']);
        foreach (["' OR 1=1 --", "' UNION SELECT 1,2,3 --", "'; DROP TABLE users; --", '1 OR 1=1'] as $payload) {
            $this->post('/login', ['username' => $payload, 'password' => 'invalid'])->assertSessionHasErrors('username');
            $this->assertGuest();
            $this->actingAs($staff);
            $this->get('/products?'.http_build_query(['q' => $payload]))->assertOk()->assertViewHas('products', fn ($products) => $products->isEmpty());
            $this->get('/receipts?'.http_build_query(['q' => $payload]))->assertOk()->assertDontSee('R-PRIVATE-UNIQUE');
            $this->getJson('/products?'.http_build_query(['category_id' => $payload]))->assertUnprocessable();
            $this->getJson('/receipts?'.http_build_query(['payment' => $payload]))->assertUnprocessable();
            auth()->logout();
        }
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_staff_direct_requests_cannot_reach_admin_management_actions(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user();
        $this->actingAs($staff);
        foreach (['/admin/users', '/admin/users/create', '/reports', '/reports/export', '/reports/daily-sheet', '/events', '/discounts', '/expenses'] as $url) {
            $this->get($url)->assertForbidden();
        }
        foreach ([['POST', '/admin/users'], ['PATCH', '/admin/users/'.$admin->id.'/toggle'],
            ['PATCH', '/admin/users/'.$admin->id.'/archive'], ['PATCH', '/admin/users/'.$admin->id.'/restore'],
            ['POST', '/events'], ['POST', '/discounts'], ['POST', '/expenses'], ['POST', '/account/payment-types']] as [$method, $url]) {
            $this->json($method, $url, [])->assertForbidden();
        }
        $this->assertTrue($admin->fresh()->is_active);
        $this->assertNull($admin->fresh()->archived_at);
    }

    public function test_foreign_receipt_ids_and_tampered_receipt_signatures_are_blocked(): void
    {
        $other = $this->user('admin');
        $staff = $this->user();
        $sale = Sale::create(['receipt_no' => 'R-20261208-C-9999', 'user_id' => $other->id, 'subtotal' => 100, 'total' => 100, 'status' => 'completed']);
        $this->actingAs($staff)->get('/pos/receipts/'.$sale->id)->assertForbidden();
        $url = URL::temporarySignedRoute('pos.receipt', now()->addMinutes(10), ['sale' => $sale->id, 'copy' => 1, 'viewer' => $staff->id]);
        $this->get($url)->assertOk();
        $this->get($url.'&changed=1')->assertForbidden();
        $this->actingAs($this->user())->get($url)->assertForbidden();
        $this->actingAs($staff)->get('/receipts?q='.$sale->receipt_no)->assertOk()->assertSee($sale->receipt_no);
    }

    public function test_mass_assignment_cannot_promote_staff_or_skip_product_approval(): void
    {
        $staff = $this->user();
        $this->actingAs($staff)->patch('/profile', ['name' => 'Still staff', 'email' => $staff->email,
            'is_active' => true, 'role' => 'admin', 'roles' => ['admin'], 'archived_at' => null])->assertSessionHasNoErrors();
        $this->assertFalse($staff->fresh()->hasRole('admin'));
        $this->post('/products', ['p_name' => 'Pending QA product', 'selling_price' => 100, 'cost_price' => 999,
            'p_quantity' => 10, 'reorder_level' => 999, 'is_active' => true, 'archived_at' => null])->assertSessionHasNoErrors();
        $product = Product::where('p_name', 'Pending QA product')->sole();
        $this->assertFalse($product->is_active);
        $this->assertEquals(0, $product->p_quantity);
        $this->assertEquals(0, $product->cost_price);
        $this->assertDatabaseHas('stock_requests', ['product_id' => $product->id, 'status' => 'pending', 'is_new_product' => true]);
    }

    public function test_staff_cannot_apply_a_custom_discount_not_in_approved_presets(): void
    {
        $staff = $this->user();
        $product = $this->product();
        DiscountPreset::create(['name' => 'Approved 10 percent', 'type' => 'percent', 'value' => 10, 'is_active' => true]);
        $cart = $this->cart($product);
        $cart['order_discount_type'] = 'percent';
        $cart['order_discount_value'] = 50;
        $cart['payments'][0]['amount'] = 50;
        $this->actingAs($staff)->postJson('/pos/checkout', $cart)->assertUnprocessable();
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_staff_damage_creation_cannot_publish_a_product_without_price_approval(): void
    {
        $staff = $this->user();
        $this->actingAs($staff)->post('/damaged', ['new_product_name' => 'Unapproved damage product',
            'quantity' => 1, 'reason' => 'Defective on Arrival', 'received_date' => today()->toDateString(),
            'stock_action' => 'log_only'])->assertRedirect();
        $product = Product::where('p_name', 'Unapproved damage product')->sole();
        $this->assertFalse($product->is_active, 'A staff-created defect record must not create an active sellable product.');
    }

    public function test_staff_can_use_active_approved_discounts_but_not_inactive_or_item_custom_discounts(): void
    {
        $staff = $this->user();
        $product = $this->product();
        $preset = DiscountPreset::create(['name' => 'Approved', 'type' => 'percent', 'value' => 10, 'is_active' => true]);
        $cart = $this->cart($product);
        $cart['items'][0]['discount_type'] = 'percent';
        $cart['items'][0]['discount_value'] = 20;
        $this->actingAs($staff)->postJson('/pos/checkout', $cart)->assertUnprocessable();
        $cart['items'][0]['discount_value'] = 10;
        $preset->update(['is_active' => false]);
        $this->postJson('/pos/checkout', $cart)->assertUnprocessable();
        $preset->update(['is_active' => true]);
        $this->postJson('/pos/checkout', $cart)->assertOk();
        $this->assertDatabaseHas('sales', ['user_id' => $staff->id, 'total' => 90]);
    }

    public function test_admin_can_still_apply_a_custom_discount(): void
    {
        $admin = $this->user('admin');
        $cart = $this->cart($this->product());
        $cart['order_discount_type'] = 'percent';
        $cart['order_discount_value'] = 25;
        $this->actingAs($admin)->postJson('/pos/checkout', $cart)->assertOk();
        $this->assertDatabaseHas('sales', ['user_id' => $admin->id, 'total' => 75]);
    }

    public function test_damage_product_requires_special_approval_before_stock_or_activation(): void
    {
        $staff = $this->user();
        $admin = $this->user('admin');
        $this->actingAs($staff)->post('/damaged', ['new_product_name' => 'Damage approval workflow',
            'quantity' => 1, 'reason' => 'Defective on Arrival', 'received_date' => today()->toDateString(),
            'stock_action' => 'log_only'])->assertSessionHasNoErrors()->assertRedirect();
        $product = Product::where('p_name', 'Damage approval workflow')->sole();
        $approval = StockRequest::where('product_id', $product->id)->sole();
        $this->assertTrue($approval->is_new_product);
        $this->assertSame('pending', $approval->status);
        $ordinary = app(StockApprovalService::class)->submit($product, $staff, 5, 'Restock');
        try {
            app(StockApprovalService::class)->approve($ordinary, $admin);
            $this->fail('Ordinary restock approval must not bypass product approval.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Review the new product price', $exception->getMessage());
        }
        $this->assertFalse($product->fresh()->is_active);
        $this->assertEquals(0, $product->fresh()->p_quantity);
        app(ProductApprovalService::class)->approve($approval, $admin, [
            'selling_price' => 100, 'cost_price' => 40, 'quantity' => 0, 'reorder_level' => 5,
        ]);
        $this->assertTrue($product->fresh()->is_active);
        $this->assertEquals(100, $product->fresh()->selling_price);
    }

    public function test_unassigned_role_account_cannot_checkout(): void
    {
        $user = $this->user('none');
        $product = $this->product();
        $this->actingAs($user)->postJson('/pos/checkout', $this->cart($product))->assertForbidden();
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_legacy_profile_email_change_requires_current_password(): void
    {
        $staff = $this->user();
        $response = $this->actingAs($staff)->patchJson('/profile', [
            'name' => $staff->name, 'email' => 'changed-without-password@example.test',
        ]);
        $this->assertSame($staff->email, $staff->fresh()->email, 'The legacy route changed email without checking the current password.');
        $response->assertUnprocessable();
    }

    public function test_csrf_is_enforced_when_test_bypass_is_disabled(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->withSession(['_token' => 'qa-valid-token']);
        $this->app->instance('env', 'local');
        try {
            $this->postJson('/cash/open', ['opening_amount' => 100])->assertStatus(419);
            $this->postJson('/cash/open', ['opening_amount' => 100, '_token' => 'wrong-token'])->assertStatus(419);
            $this->assertDatabaseCount('cash_openings', 0);
            $this->postJson('/cash/open', ['opening_amount' => 100, '_token' => 'qa-valid-token'])->assertSessionHasNoErrors();
            $this->assertDatabaseCount('cash_openings', 1);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_login_rate_limit_blocks_repeated_wrong_passwords(): void
    {
        $user = $this->user();
        $key = Str::transliterate(Str::lower($user->username).'|127.0.0.1');
        RateLimiter::clear($key);
        for ($i = 0; $i < 6; $i++) {
            $response = $this->post('/login', ['username' => $user->username, 'password' => 'wrong']);
        }
        $response->assertSessionHasErrors('username');
        $this->assertTrue(RateLimiter::tooManyAttempts($key, 5));
        $this->assertGuest();
        RateLimiter::clear($key);
    }

    public function test_private_evidence_cannot_be_read_by_another_staff_member(): void
    {
        $owner = $this->user();
        $proof = PaymentEvidence::create(['id' => (string) Str::uuid(), 'user_id' => $owner->id,
            'method' => 'gcash', 'image_path' => 'private-test.jpg', 'image_hash' => str_repeat('a', 64)]);
        $this->actingAs($this->user())->get('/payment-evidence/'.$proof->id)->assertForbidden();
    }
}
