<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WorkflowClarityTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role));

        return $user;
    }

    public function test_approval_filters_counts_and_pagination_keep_staff_scope(): void
    {
        $staff = $this->user('employee');
        $admin = $this->user('admin');
        $product = Product::create(['p_name' => 'Scoped product', 'p_quantity' => 4, 'selling_price' => 100, 'cost_price' => 20, 'is_active' => true]);
        for ($i = 0; $i < 16; $i++) {
            StockRequest::create(['product_id' => $product->id, 'requested_by' => $staff->id,
                'quantity_change' => 2, 'status' => 'pending', 'is_new_product' => false]);
        }
        StockRequest::create(['product_id' => $product->id, 'requested_by' => $staff->id,
            'quantity_change' => -1, 'status' => 'rejected', 'reason' => 'Damaged']);
        StockRequest::create(['product_id' => $product->id, 'requested_by' => $admin->id,
            'quantity_change' => 20, 'status' => 'pending', 'reason' => 'Private admin request']);
        $this->actingAs($staff);
        $page = $this->get('/stock-requests?status=pending&kind=addition')->assertOk();
        $page->assertSee('Waiting for admin')->assertSee('No stock change yet.')->assertDontSee('Private admin request');
        $this->assertEquals(16, $page->viewData('statusCounts')['pending']);
        $this->assertEquals(1, $page->viewData('statusCounts')['rejected']);
        $this->assertEquals(16, $page->viewData('requests')->total());
        $this->assertStringContainsString('status=pending', $page->viewData('requests')->nextPageUrl());
        $this->assertStringContainsString('kind=addition', $page->viewData('requests')->nextPageUrl());
        $page = $this->get('/stock-requests?status=rejected&kind=removal')->assertOk();
        $this->assertEquals(1, $page->viewData('requests')->total());
        $page->assertSee('No stock change. Read the review note.');
        $this->getJson('/stock-requests?status=invalid')->assertUnprocessable();
        $this->getJson('/stock-requests?kind=invalid')->assertUnprocessable();
        $this->actingAs($admin);
        $this->assertEquals(17, $this->get('/stock-requests?status=pending')->assertOk()->viewData('requests')->total());
        $this->assertEquals(4, $product->fresh()->p_quantity);
    }

    public function test_receipt_filters_apply_together_and_clear_keeps_voided_context(): void
    {
        $this->actingAs($this->user('admin'));
        $page = $this->get('/receipts?tab=archive&payment=gcash&arrangement=split&period=7_days')->assertOk();
        $page->assertSee('Completed receipts')->assertSee('Voided receipts')->assertSee('Apply filters')->assertSee('Clear filters');
        $document = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($page->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new \DOMXPath($document);
        $this->assertSame(0, $xpath->query('//*[@id="rcForm"]//*[@data-change="submit"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="rcForm"]//select[@data-change="receipt-period-manual"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="rcForm"]//input[@name="tab" and @value="archive"]')->length);
        $this->assertSame(route('receipts.index', ['tab' => 'archive']), $xpath->evaluate('string(//*[@id="rcForm"]//a/@href)'));
    }

    public function test_archive_explanations_distinguish_restoration_from_stock_reversal_and_activation(): void
    {
        $this->actingAs($this->user('admin'));
        $this->get('/discounts?tab=archive')->assertOk()->assertSee('remain inactive.')->assertSee('activate them separately');
        $this->get('/events?tab=archive')->assertOk()->assertSee('remain inactive.');
        $this->get('/damaged?tab=archive')->assertOk()->assertSee('does not undo damage');
        $this->get('/admin/users?tab=archive')->assertOk()->assertSee('keeps it inactive until you activate it.');
    }
}
