<?php

namespace Tests\Feature;

use App\Models\DemoPayment;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PaymentSimulationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payment-demo.enabled' => true]);
    }

    private function admin(): User
    {
        Role::findOrCreate('admin', 'web');
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    private function createDemo(): array
    {
        return $this->actingAs($this->admin())->postJson(route('payment-demo.store'), ['amount' => 550, 'wallet' => 'qrph'])->assertCreated()->assertJsonPath('simulation', true)->json();
    }

    public function test_admin_can_create_request_and_qr_opens_only_the_mock_wallet(): void
    {
        $data = $this->createDemo();
        $this->assertSame('pending', $data['status']);
        $this->assertSame('550.00', $data['amount']);
        $this->assertStringStartsWith('DEMO-', $data['reference']);
        $this->get($data['qr_url'])->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->get($data['wallet_url'])->assertOk()->assertSee('SIMULATION')->assertSee('NO REAL MONEY')->assertSee('Simulate successful payment');
        $this->get($data['receipt_url'])->assertStatus(409);
    }

    public function test_success_is_idempotent_and_never_changes_real_store_records(): void
    {
        $product = Product::create(['p_name' => 'Real inventory', 'selling_price' => 100, 'p_quantity' => 25, 'is_active' => true]);
        $data = $this->createDemo();
        $this->postJson($data['simulate_url'], ['outcome' => 'succeeded', 'amount' => 1])->assertOk()->assertJsonPath('status', 'succeeded')->assertJsonPath('amount', '550.00');
        $this->postJson($data['simulate_url'], ['outcome' => 'succeeded'])->assertOk()->assertJsonPath('status', 'succeeded');
        $this->postJson($data['simulate_url'], ['outcome' => 'failed'])->assertOk()->assertJsonPath('status', 'succeeded');
        $this->getJson($data['status_url'])->assertOk()->assertJsonPath('status', 'succeeded');
        $this->get($data['receipt_url'])->assertOk()->assertSee('DEMONSTRATION RECEIPT')->assertSee('NOT A SALES RECEIPT')->assertSee('NO MONEY RECEIVED');
        $this->assertSame(25, $product->fresh()->p_quantity);
        $this->assertSame(0, Sale::count());
        $this->assertSame(0, Payment::count());
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(1, DemoPayment::count());
    }

    public function test_failed_cancelled_and_expired_outcomes_are_terminal(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        foreach (['failed', 'expired', 'cancelled'] as $outcome) {
            $data = $this->postJson(route('payment-demo.store'), ['amount' => 100, 'wallet' => 'gcash'])->assertCreated()->json();
            $this->postJson($data['simulate_url'], ['outcome' => $outcome])->assertOk()->assertJsonPath('status', $outcome);
            $this->postJson($data['simulate_url'], ['outcome' => 'succeeded'])->assertOk()->assertJsonPath('status', $outcome);
            $this->get($data['receipt_url'])->assertStatus(409);
        }
    }

    public function test_elapsed_requests_expire_and_cannot_later_succeed(): void
    {
        $data = $this->createDemo();
        $this->travel(121)->seconds();
        $this->getJson($data['status_url'])->assertOk()->assertJsonPath('status', 'expired');
        $this->postJson($data['simulate_url'], ['outcome' => 'succeeded'])->assertOk()->assertJsonPath('status', 'expired');
    }

    public function test_payment_attempt_after_expiry_is_expired_even_without_polling(): void
    {
        $data = $this->createDemo();
        $this->travel(121)->seconds();
        $this->postJson($data['simulate_url'], ['outcome' => 'succeeded'])->assertOk()->assertJsonPath('status', 'expired');
    }

    public function test_creator_requires_admin_but_guest_can_open_mock_wallet_token(): void
    {
        $this->get(route('payment-demo.index'))->assertRedirect(route('login'));
        $this->postJson(route('payment-demo.store'), ['amount' => 1, 'wallet' => 'maya'])->assertUnauthorized();
        Role::findOrCreate('cashier', 'web');
        $cashier = User::factory()->create();
        $cashier->assignRole('cashier');
        $this->actingAs($cashier)->get(route('payment-demo.index'))->assertForbidden();
        $this->postJson(route('payment-demo.store'), ['amount' => 1, 'wallet' => 'maya'])->assertForbidden();
        $data = $this->createDemo();
        $this->post(route('logout'));
        $this->get($data['wallet_url'])->assertOk();
        $this->postJson($data['simulate_url'], ['outcome' => 'succeeded'])->assertOk()->assertJsonPath('status', 'succeeded');
    }

    public function test_disabled_demo_is_inaccessible_including_existing_tokens(): void
    {
        $data = $this->createDemo();
        config(['payment-demo.enabled' => false]);
        $this->get(route('payment-demo.index'))->assertNotFound();
        $this->postJson(route('payment-demo.store'), ['amount' => 1, 'wallet' => 'maya'])->assertNotFound();
        foreach (['wallet_url', 'status_url', 'qr_url', 'receipt_url'] as $url) {
            $this->get($data[$url])->assertNotFound();
        }
        $this->postJson($data['simulate_url'], ['outcome' => 'succeeded'])->assertNotFound();
        $this->assertSame('pending', DemoPayment::first()->status);
        $this->get(route('pos.index'))->assertOk()->assertDontSee('Payment simulation — no real sale');
    }

    public function test_invalid_amount_wallet_or_outcome_does_not_change_demo_state(): void
    {
        $this->actingAs($this->admin());
        foreach ([['amount' => 0, 'wallet' => 'qrph'], ['amount' => 1.234, 'wallet' => 'maya'], ['amount' => 100000000, 'wallet' => 'gcash'], ['amount' => 100, 'wallet' => 'fake']] as $input) {
            $this->postJson(route('payment-demo.store'), $input)->assertStatus(422);
        }
        $this->assertSame(0, DemoPayment::count());
        $data = $this->createDemo();
        $this->postJson($data['simulate_url'], ['outcome' => 'paid'])->assertStatus(422);
        $this->assertSame('pending',DemoPayment::first()->status);
        $this->get('/payment-demo/00000000-0000-0000-0000-000000000000/status')->assertNotFound();
    }
}
