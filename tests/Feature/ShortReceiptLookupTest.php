<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ShortReceiptLookupTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role));

        return $user;
    }

    private function sale(User $user, string $receipt, string $status = 'completed', bool $old = false): Sale
    {
        $product = Product::create(['p_name' => 'Short code shirt', 'p_quantity' => 5, 'selling_price' => 100, 'cost_price' => 40, 'is_active' => true]);
        $sale = Sale::create(['user_id' => $user->id, 'receipt_no' => $receipt, 'subtotal' => 100, 'total' => 100, 'status' => $status]);
        $sale->items()->create(['product_id' => $product->id, 'p_name' => $product->p_name,
            'quantity' => 1, 'unit_price' => 100, 'unit_cost' => 40, 'discount' => 0, 'line_total' => 100]);
        if ($old) {
            $sale->forceFill(['created_at' => now()->subDays(3)])->save();
        }

        return $sale;
    }

    public function test_short_codes_find_the_matching_method_and_sequence_without_changing_receipt_numbers(): void
    {
        $user = $this->user();
        $this->actingAs($user);
        foreach (['C', 'E', 'M', 'CARD', 'BANK', 'O', 'N'] as $code) {
            $receipt = 'R-20261210-'.$code.'-0001';
            $sale = $this->sale($user, $receipt);
            foreach ([$code.'-1', strtolower($code).'-0001', $receipt] as $input) {
                $page = $this->get(route('exchange.index', ['receipt' => $input]))->assertOk();
                $this->assertSame($sale->id, $page->viewData('sale')->id);
            }
            $this->assertSame($receipt, $sale->fresh()->receipt_no);
        }
        $legacy = $this->sale($user, 'R-000123');
        $this->assertSame($legacy->id, $this->get('/exchange?receipt=123')->assertOk()->viewData('sale')->id);
    }

    public function test_collisions_require_explicit_selection_and_matches_are_paginated(): void
    {
        $user = $this->user();
        $sales = [];
        for ($day = 1; $day <= 12; $day++) {
            $sales[] = $this->sale($user, 'R-202612'.str_pad((string) $day, 2, '0', STR_PAD_LEFT).'-E-0001');
        }
        $this->actingAs($user);
        $page = $this->get('/exchange?receipt=E-1')->assertOk()->assertSee('Choose the correct receipt');
        $this->assertNull($page->viewData('sale'));
        $this->assertEmpty($page->viewData('lines'));
        $this->assertSame(12, $page->viewData('receiptMatches')->total());
        $this->assertCount(10, $page->viewData('receiptMatches'));
        $this->assertStringContainsString('receipt=E-1', $page->viewData('receiptMatches')->nextPageUrl());
        $this->assertSame($sales[0]->id, $this->get(route('exchange.index', ['receipt' => $sales[0]->receipt_no]))->assertOk()->viewData('sale')->id);
        $this->get('/exchange?receipt=E-2')->assertOk()->assertSee('No receipt found with that number.');
    }

    public function test_short_lookup_does_not_bypass_voided_sales_or_staff_exchange_window(): void
    {
        $staff = $this->user('employee');
        $old = $this->sale($staff, 'R-20261207-E-0002', 'completed', true);
        $this->sale($staff, 'R-20261210-C-0003', 'voided');
        $this->actingAs($staff);
        $this->get('/exchange?receipt=E-2')->assertOk()->assertViewHas('sale', null)->assertSee('Please ask an admin.');
        $this->get('/exchange?receipt=C-3')->assertOk()->assertViewHas('sale', null)->assertSee('This sale is not completed');
        $this->sale($staff, 'R-20261210-E-0002');
        $page = $this->get('/exchange?receipt=E-2')->assertOk()->assertViewHas('sale', null)->assertSee('Choose the correct receipt');
        $page->assertDontSee(route('exchange.index', ['receipt' => $old->receipt_no]));
        $this->getJson('/exchange?receipt[]=E-1')->assertUnprocessable();
        $this->get('/exchange?receipt='.urlencode("E-1' OR 1=1 --"))->assertOk()->assertViewHas('sale', null);
        $this->assertDatabaseCount('exchanges', 0);
    }
}
