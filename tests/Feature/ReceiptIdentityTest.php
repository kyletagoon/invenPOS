<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\CheckoutService;
use App\Services\ReceiptNumberService;
use App\Support\ReceiptPayment;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReceiptIdentityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role));

        return $user;
    }

    public function test_codes_daily_sequence_and_transaction_rollback(): void
    {
        $cases = [
            'C' => [['method' => 'cash', 'amount' => 100]],
            'E' => [['method' => 'gcash', 'amount' => 100]],
            'M' => [['method' => 'gcash', 'amount' => 50], ['method' => 'maya', 'amount' => 50]],
            'CARD' => [['method' => 'card', 'amount' => 100]],
            'BANK' => [['method' => 'bank_transfer', 'amount' => 100]],
            'O' => [['method' => 'other', 'amount' => 100]],
            'N' => [['method' => 'cash', 'amount' => 0]],
        ];
        $sequence = app(ReceiptNumberService::class);
        $n = 0;
        foreach ($cases as $code => $payments) {
            $number = DB::transaction(fn () => $sequence->next(now(), $payments));
            $this->assertSame('R-20261208-'.$code.'-'.str_pad((string) ++$n, 4, '0', STR_PAD_LEFT), $number);
        }
        DB::beginTransaction();
        $sequence->next(now(), $cases['C']);
        DB::rollBack();
        $this->assertSame('R-20261208-C-0008', DB::transaction(fn () => $sequence->next(now(), $cases['C'])));
        $this->assertSame('R-20261209-C-0001', DB::transaction(fn () => $sequence->next(now()->addDay(), $cases['C'])));
        $this->assertSame('C', ReceiptPayment::code([['method' => 'cash', 'amount' => 50], ['method' => 'cash', 'amount' => 50]]));
        $this->assertSame('GCASH', ReceiptPayment::label([['method' => 'cash', 'amount' => 0], ['method' => 'gcash', 'amount' => 100]]));
    }

    public function test_checkout_retries_keep_the_number_and_failed_checkout_does_not_consume_it(): void
    {
        $user = $this->user();
        $product = Product::create(['p_name' => 'Receipt item', 'p_quantity' => 4, 'selling_price' => 100,
            'cost_price' => 50, 'is_active' => true]);
        $legacy = Sale::create(['user_id' => $user->id, 'receipt_no' => 'R-000777', 'total' => 50, 'subtotal' => 50, 'status' => 'completed']);
        $cart = ['client_uuid' => (string) Str::uuid(), 'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 200]]];
        $this->actingAs($user);
        $service = app(CheckoutService::class);
        $sale = $service->checkout($user, $cart);
        $this->assertSame('R-20261208-C-0001', $sale->receipt_no);
        $this->assertSame($sale->id, $service->checkout($user, $cart)->id);
        $this->assertEquals(1, DB::table('receipt_sequences')->value('last_number'));
        $this->get(route('pos.receipt', $sale))->assertOk()->assertSee('Payment: Cash')->assertSee($sale->receipt_no);
        $this->assertSame('R-000777', $legacy->fresh()->receipt_no);
        $this->get(route('pos.receipt', $legacy))->assertOk()->assertSee('R-000777');
        // The observer throws after numbering to verify rollback of the sequence and stock.
        $events = SaleItem::getEventDispatcher();
        $copy = clone $events;
        SaleItem::setEventDispatcher($copy);
        SaleItem::creating(fn () => throw new \RuntimeException('Simulated save failure'));
        try {
            $cart['client_uuid'] = (string) Str::uuid();
            $service->checkout($user, $cart);
            $this->fail('Checkout must fail.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Simulated save failure', $error->getMessage());
        } finally {
            SaleItem::setEventDispatcher($events);
        }
        $this->assertEquals(1, DB::table('receipt_sequences')->value('last_number'));
        $this->assertSame('R-20261208-C-0002', $service->checkout($user, $cart)->receipt_no);
    }

    public function test_payment_tabs_filter_actual_payments_preserve_archives_and_staff_scope(): void
    {
        $admin = $this->user();
        $staff = $this->user('employee');
        foreach (['cash' => [['cash', 100]], 'gcash' => [['gcash', 100]], 'mixed' => [['cash', 50], ['gcash', 50]],
            'maya' => [['maya', 100]], 'repeat' => [['cash', 50], ['cash', 50]], 'zero' => [['cash', 0], ['gcash', 100]]] as $key => $payments) {
            $sale = Sale::create(['user_id' => $staff->id, 'receipt_no' => 'R-20261208-'.($key === 'mixed' ? 'M' : 'C').'-'.str_pad((string) (Sale::count() + 1), 4, '0', STR_PAD_LEFT),
                'subtotal' => 100, 'total' => 100, 'status' => 'completed']);
            foreach ($payments as [$method, $amount]) {
                Payment::create(['sale_id' => $sale->id, 'm_payment' => $method, 'amount' => $amount]);
            }
        }
        $void = Sale::create(['user_id' => $admin->id, 'receipt_no' => 'R-000123', 'total' => 100, 'subtotal' => 100, 'status' => 'voided']);
        Payment::create(['sale_id' => $void->id, 'm_payment' => 'cash', 'amount' => 100]);
        $this->actingAs($admin);
        foreach (['all' => 6, 'cash' => 2, 'gcash' => 2, 'mixed' => 1] as $filter => $count) {
            $this->assertCount($count, $this->get('/receipts?payment='.$filter)->assertOk()->viewData('sales'));
        }
        $this->assertCount(1, $this->get('/receipts?tab=archive&payment=cash')->assertOk()->viewData('sales'));
        $this->assertCount(0, $this->get('/receipts?tab=archive&payment=mixed')->assertOk()->viewData('sales'));
        $this->get('/receipts?payment=invalid')->assertSessionHasErrors('payment');
        $this->actingAs($staff)->get('/receipts?payment=cash')->assertOk()->assertDontSee('R-000123');
        $this->get('/receipts?q=R-000123')->assertOk()->assertSee('R-000123');
    }

    public function test_printed_mixed_payment_summary_is_split_into_readable_lines(): void
    {
        $admin = $this->user();
        $sale = Sale::create(['user_id' => $admin->id, 'receipt_no' => 'R-20261208-M-0050',
            'subtotal' => 100, 'total' => 100, 'status' => 'completed']);
        Payment::create(['sale_id' => $sale->id, 'm_payment' => 'cash', 'amount' => 50]);
        Payment::create(['sale_id' => $sale->id, 'm_payment' => 'gcash', 'amount' => 50]);
        $this->actingAs($admin)->get(route('pos.receipt', $sale))->assertOk()
            ->assertSee('Payment: Mixed')->assertSee('Methods: Cash + GCash')
            ->assertDontSee('Payment: MIXED:')->assertSee('GCash:');
        $this->assertSame(['GCash'], ReceiptPayment::displayMethods([
            ['method' => 'cash', 'amount' => 0], ['method' => 'gcash', 'amount' => 50], ['method' => 'gcash', 'amount' => 50],
        ]));
        $this->assertSame(['Shopee Pay', 'Cash'], ReceiptPayment::displayMethods([
            ['m_payment' => 'other', 'reference_no' => 'Shopee Pay · 123456', 'amount' => 50],
            ['method' => 'cash', 'amount' => 50],
        ]));
    }

    public function test_staff_exact_lookup_supports_new_and_old_numbers_across_all_dates(): void
    {
        $admin = $this->user();
        $staff = $this->user('employee');
        $sale = Sale::create(['user_id' => $admin->id, 'receipt_no' => 'R-20261201-E-0001', 'total' => 100, 'subtotal' => 100, 'status' => 'completed']);
        $sale->forceFill(['created_at' => now()->subWeek()])->save();
        Payment::create(['sale_id' => $sale->id, 'm_payment' => 'gcash', 'amount' => 100]);
        $this->actingAs($staff)->get('/receipts?q=R-20261201-E-0001&payment=gcash')->assertOk()->assertSee($sale->receipt_no);
        $this->get('/receipts?q=R-20261201-E-0001&payment=cash')->assertOk()->assertDontSee('View Receipt');
        $this->get('/receipts?q=R-20261201-E-0001')->assertOk()->assertViewHas('exactLookup', true);
    }
}
