<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Sale;
use App\Models\User;
use App\Support\ReceiptPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReceiptPaymentFiltersTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role));

        return $user;
    }

    private function sale(User $user, array $payments, string $status = 'completed'): Sale
    {
        $sale = Sale::create(['user_id' => $user->id, 'receipt_no' => 'R-'.str_pad((string) (Sale::count() + 1), 6, '0', STR_PAD_LEFT),
            'subtotal' => 100, 'total' => 100, 'status' => $status]);
        foreach ($payments as [$method, $reference, $amount]) {
            Payment::create(['sale_id' => $sale->id, 'm_payment' => $method, 'reference_no' => $reference, 'amount' => $amount]);
        }

        return $sale;
    }

    public function test_admin_added_types_appear_and_archived_types_keep_completed_and_voided_receipts_searchable(): void
    {
        $admin = $this->user();
        $this->actingAs($admin)->post('/account/payment-types', ['payment_type' => 'Shopee Pay'])->assertRedirect();
        $this->post('/account/payment-types', ['payment_type' => 'Maya'])->assertRedirect();
        $sale = $this->sale($admin, [['other', 'Shopee Pay · 123456789', 100]]);
        $void = $this->sale($admin, [['other', 'Shopee Pay · 223456789', 100]], 'voided');
        $page = $this->get('/receipts?period=all_time&payment=type:SHOPEEPAY')->assertOk();
        $this->assertArrayHasKey('type:SHOPEEPAY', $page->viewData('paymentFilters'));
        $this->assertArrayHasKey('maya', $page->viewData('paymentFilters'));
        $this->assertSame([$sale->id], $page->viewData('sales')->modelKeys());
        $this->assertEquals(100, $page->viewData('totals')['sum']);
        DB::table('payment_types')->where('name_key', 'SHOPEEPAY')->update(['archived_at' => now()]);
        $page = $this->get('/receipts?period=all_time&payment=type:SHOPEEPAY')->assertOk();
        $this->assertArrayNotHasKey('type:SHOPEEPAY', $page->viewData('paymentFilters'));
        $this->assertArrayHasKey('type:SHOPEEPAY', $page->viewData('archivedPaymentFilters'));
        $this->assertSame([$sale->id], $page->viewData('sales')->modelKeys());
        $page = $this->get('/receipts?period=all_time&tab=archive&payment=type:SHOPEEPAY')->assertOk();
        $this->assertSame([$void->id], $page->viewData('sales')->modelKeys());
        DB::table('payment_types')->where('name_key', 'SHOPEEPAY')->update(['archived_at' => null]);
        $this->assertArrayHasKey('type:SHOPEEPAY', $this->get('/receipts')->viewData('paymentFilters'));
    }

    public function test_custom_types_are_distinguished_in_single_and_mixed_payments(): void
    {
        $admin = $this->user();
        DB::table('payment_types')->insert([
            ['name_key' => 'SHOPEEPAY', 'name' => 'Shopee Pay'],
            ['name_key' => 'GRABPAY', 'name' => 'Grab Pay'],
        ]);
        $single = $this->sale($admin, [['other', 'Shopee Pay · 123456', 50], ['other', 'Shopee Pay · 234567', 50], ['cash', null, 0]]);
        $mixed = $this->sale($admin, [['other', 'Shopee Pay · 345678', 50], ['other', 'Grab Pay · 456789', 50]]);
        $this->sale($admin, [['other', 'Grab Pay · 567890', 100]]);
        $this->actingAs($admin);
        $this->assertSame([$single->id], $this->get('/receipts?period=all_time&payment=type:SHOPEEPAY&arrangement=single')->assertOk()->viewData('sales')->modelKeys());
        $this->assertSame([$mixed->id], $this->get('/receipts?period=all_time&payment=mixed')->assertOk()->viewData('sales')->modelKeys());
        $this->assertSame('SHOPEE PAY', ReceiptPayment::label($single->payments));
        $this->assertSame('MIXED: SHOPEE PAY + GRAB PAY', ReceiptPayment::label($mixed->payments));
        $this->assertSame('M', ReceiptPayment::code($mixed->payments));
        $this->getJson('/receipts?payment=type:UNKNOWN')->assertUnprocessable();
        $this->getJson('/receipts?payment='.urlencode("type:' OR 1=1 --"))->assertUnprocessable();
    }

    public function test_one_payment_dropdown_groups_options_and_only_explains_selected_archived_types(): void
    {
        $this->actingAs($this->user());
        DB::table('payment_types')->where('name_key', 'GCASH')->update(['archived_at' => now()]);
        $note = 'This payment type is no longer available at checkout. Its past receipts are still searchable.';
        foreach (['all', 'cash', 'gcash'] as $selected) {
            $page = $this->get('/receipts?payment='.$selected)->assertOk();
            $html = $page->getContent();
            $document = new \DOMDocument;
            $previous = libxml_use_internal_errors(true);
            $document->loadHTML($html);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $xpath = new \DOMXPath($document);
            $this->assertSame(1, $xpath->query('//select[@name="payment"]')->length);
            $this->assertSame(1, $xpath->query('//select[@name="arrangement"]')->length);
            $this->assertSame(0, $xpath->query('//select[@name="payment"]//option[@value="mixed"]')->length);
            $this->assertSame(0, $xpath->query('//input[@name="payment"]')->length);
            $this->assertSame(1, $xpath->query('//select[@name="payment"]/option[@value="all"]')->length);
            $this->assertSame(1, $xpath->query('//optgroup[@label="Active"]/option[@value="cash"]')->length);
            $this->assertSame(1, $xpath->query('//optgroup[@label="No longer used"]/option[@value="gcash"]')->length);
            $this->assertSame($selected, $xpath->evaluate('string(//select[@name="payment"]//option[@selected]/@value)'));
            $this->assertSame($selected === 'gcash', str_contains($html, $note));
            $page->assertDontSee('Select an archived payment type');
        }
    }

    public function test_method_and_arrangement_filters_combine_without_losing_staff_scope_or_archives(): void
    {
        $staff = $this->user('employee');
        $admin = $this->user();
        $cash = $this->sale($staff, [['cash', null, 100]]);
        $gcash = $this->sale($staff, [['gcash', '111111', 100]]);
        $split = $this->sale($staff, [['cash', null, 50], ['gcash', '222222', 50]]);
        $repeat = $this->sale($staff, [['gcash', '333333', 50], ['gcash', '444444', 50], ['cash', null, 0]]);
        $void = $this->sale($staff, [['cash', null, 50], ['gcash', '555555', 50]], 'voided');
        $foreign = $this->sale($admin, [['cash', null, 50], ['gcash', '666666', 50]]);
        DB::table('payment_types')->where('name_key', 'GCASH')->update(['archived_at' => now()]);
        $this->actingAs($staff);
        foreach ([
            ['gcash', 'all', [$gcash->id, $split->id, $repeat->id, $void->id]],
            ['gcash', 'single', [$gcash->id, $repeat->id]],
            ['gcash', 'split', [$split->id, $void->id]],
            ['cash', 'single', [$cash->id]],
            ['all', 'split', [$split->id, $void->id]],
        ] as [$method, $arrangement, $expected]) {
            $page = $this->get('/receipts?period=all_time&payment='.$method.'&arrangement='.$arrangement)->assertOk();
            $this->assertEqualsCanonicalizing($expected, $page->viewData('sales')->modelKeys());
            $this->assertNotContains($foreign->id, $page->viewData('sales')->modelKeys());
        }
        $this->getJson('/receipts?arrangement=invalid')->assertUnprocessable();
        $this->actingAs($admin);
        $page = $this->get('/receipts?period=all_time&tab=archive&payment=gcash&arrangement=split')->assertOk();
        $this->assertSame([$void->id], $page->viewData('sales')->modelKeys());
        $this->assertEquals(100, $page->viewData('totals')['sum']);
        $legacy = $this->get('/receipts?period=all_time&payment=mixed')->assertOk();
        $this->assertEqualsCanonicalizing([$split->id, $foreign->id], $legacy->viewData('sales')->modelKeys());
    }

    public function test_generic_other_history_is_not_offered_but_its_receipts_remain_visible(): void
    {
        $admin = $this->user();
        $sale = $this->sale($admin, [['other', null, 100]]);
        $page = $this->actingAs($admin)->get('/receipts?period=all_time')->assertOk();
        $this->assertArrayNotHasKey('other', $page->viewData('archivedPaymentFilters'));
        $page->assertDontSee('OTHER (historical)')->assertSee($sale->receipt_no);
    }

    public function test_archived_payment_filters_preserve_staff_ownership(): void
    {
        $staff = $this->user('employee');
        $other = $this->user();
        DB::table('payment_types')->where('name_key', 'GCASH')->update(['archived_at' => now()]);
        $own = $this->sale($staff, [['gcash', '123456', 100]]);
        $foreign = $this->sale($other, [['gcash', '234567', 100]]);
        $this->actingAs($staff);
        $page = $this->get('/receipts?period=all_time&payment=gcash')->assertOk();
        $this->assertSame([$own->id], $page->viewData('sales')->modelKeys());
        $this->assertArrayHasKey('gcash', $page->viewData('archivedPaymentFilters'));
        $this->get('/receipts?tab=archive&payment=gcash')->assertForbidden();
        $this->get('/receipts?payment=gcash&q='.$foreign->receipt_no)->assertOk()->assertSee($foreign->receipt_no);
    }
}
