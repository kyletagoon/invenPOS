<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PaymentTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_added_maya_requires_digits_at_checkout(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin'));
        $employee = User::factory()->create();
        $employee->assignRole(Role::findOrCreate('employee'));
        $this->actingAs($admin)->post('/account/payment-types', ['payment_type' => 'Maya'])->assertRedirect('/dashboard');
        $this->assertDatabaseHas('payment_types', ['name_key' => 'MAYA', 'name' => 'Maya']);
        $this->actingAs($employee)->get('/pos')->assertOk()->assertSee('Maya')->assertSee('paymentTypes');
        $product = Product::create(['p_name' => 'Bag', 'selling_price' => 100, 'p_quantity' => 2, 'is_active' => true]);
        $payload = [
            'client_uuid' => (string) Str::uuid(), 'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'maya', 'amount' => 100,
                'reference_no' => 'MAYA123456', 'manually_verified' => true]],
        ];
        $this->postJson('/pos/checkout', $payload)->assertUnprocessable()->assertJsonValidationErrors('payments');
        $this->assertSame(0, Sale::count());
        $this->assertSame(2, $product->fresh()->p_quantity);
        $payload['payments'][0]['reference_no'] = '001234567890';
        $this->postJson('/pos/checkout', $payload)->assertOk();
        $this->assertDatabaseHas('payments', ['m_payment' => 'maya', 'reference_no' => '001234567890']);
    }

    public function test_admin_adds_a_choice_for_employee_checkout_and_exchanges(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin'));
        $employee = User::factory()->create();
        $employee->assignRole(Role::findOrCreate('employee'));
        $this->actingAs($admin)->get('/dashboard')->assertSee('Add payment')->assertSee('id="addPaymentType"', false)
            ->assertSee('Archive Cash')->assertSee('Archive GCash');
        $this->post('/account/payment-types', ['payment_type' => 'Store Wallet'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertSee('Mode of payment successfully added');
        foreach (['store wallet', 'G-Cash'] as $duplicate) {
            $this->post('/account/payment-types', ['payment_type' => $duplicate])->assertSessionHasErrors('payment_type');
        }
        $this->assertDatabaseCount('payment_types', 3);
        $this->delete('/account/payment-types/CASH')->assertRedirect('/dashboard');
        $this->delete('/account/payment-types/GCASH')->assertRedirect('/dashboard');
        $this->assertDatabaseCount('payment_types', 3);
        $this->actingAs($employee)->post('/account/payment-types', ['payment_type' => 'Another'])->assertForbidden();
        $this->get('/pos')->assertOk()->assertSee('Store Wallet')->assertSee('paymentTypes');
        $product = Product::create(['p_name' => 'Bag', 'selling_price' => 100, 'p_quantity' => 2, 'is_active' => true]);
        foreach (['WALLET123', '123-456', '123 456', '12345', str_repeat('1', 41)] as $invalidReference) {
            $this->postJson('/pos/checkout', [
                'client_uuid' => (string) Str::uuid(), 'items' => [['product_id' => $product->id, 'quantity' => 1]],
                'payments' => [['method' => 'other', 'other_type' => 'Store Wallet', 'amount' => 100,
                    'reference_no' => $invalidReference, 'manually_verified' => true]],
            ])->assertUnprocessable()->assertJsonValidationErrors('payments');
        }
        $this->assertSame(0, Sale::count());
        $this->assertSame(2, $product->fresh()->p_quantity);
        $this->postJson('/pos/checkout', [
            'client_uuid' => (string) Str::uuid(), 'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'other', 'other_type' => 'Store Wallet', 'amount' => 100,
                'reference_no' => '001234567890', 'manually_verified' => true]],
        ])->assertOk();
        $this->assertDatabaseHas('payments', ['m_payment' => 'other', 'reference_no' => 'Store Wallet · 001234567890']);
        $this->get('/exchange?receipt='.Sale::sole()->receipt_no)->assertOk()->assertSee('<option value="Store Wallet">', false);
        $export = app(\App\Services\DailySheetExport::class);
        $day = today();
        $used = $export->build($day, $day->copy()->endOfDay(), 0)->getSheet(0);
        $rows = array_column($used->rangeToArray('A1:A'.$used->getHighestRow()), 0);
        $index = array_search('Store Wallet', $rows, true);
        $this->assertNotFalse($index);
        $this->assertEquals(100, $used->getCell('B'.($index + 1))->getCalculatedValue());
        $this->assertNotContains('GCASH', $rows);
        $next = $day->copy()->addDay();
        $unused = $export->build($next, $next->copy()->endOfDay())->getSheet(0);
        $this->assertNotContains('Store Wallet', array_column($unused->rangeToArray('A1:A'.$unused->getHighestRow()), 0));
    }
}
