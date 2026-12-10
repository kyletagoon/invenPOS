<?php

namespace Tests\Feature;

use App\Exports\SalesCsvExporter;
use App\Models\Category;
use App\Models\Event;
use App\Models\ExpenseRequest;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class QaFixesTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role, 'web'));

        return $user;
    }

    public function test_catalog_is_bounded_and_all_pages_keep_event_prices(): void
    {
        $this->actingAs($this->user('employee'));
        $category = Category::create(['category_name' => 'Clothing']);
        for ($i = 1; $i <= 95; $i++) {
            Product::create(['p_name' => sprintf('Item %03d', $i), 'category_id' => $category->id,
                'p_quantity' => 5, 'selling_price' => 100, 'is_active' => true]);
        }
        Event::create(['name' => 'Half price', 'scope' => 'all', 'price_type' => 'fixed_price', 'value' => 50, 'is_active' => true]);
        $this->get('/pos')->assertOk()->assertViewHas('products', fn ($products) => $products->count() === 40)
            ->assertViewHas('hasMoreProducts', true);
        $ids = [];
        foreach ([1 => 40, 2 => 40, 3 => 15] as $page => $count) {
            $response = $this->getJson('/pos/catalog?page='.$page)->assertOk()->assertJsonCount($count, 'products')
                ->assertJsonPath('hasMore', $page < 3);
            foreach ($response->json('products') as $product) {
                $ids[] = $product['id'];
                $this->assertEquals(50, $response->json('eventPrices.'.$product['id'].'.price'));
            }
        }
        $this->assertCount(95, array_unique($ids));
        $last = Product::orderByDesc('id')->first();
        $this->getJson('/pos/catalog?exact=1&q='.urlencode($last->sku))->assertOk()
            ->assertJsonCount(1, 'products')->assertJsonPath('products.0.id', $last->id);
        $this->getJson('/pos/catalog?q=095&category_id='.$category->id)->assertJsonCount(1, 'products');
        $this->getJson('/pos/catalog?q=095&category_id=999999')->assertJsonCount(0, 'products');
        $this->getJson('/pos/catalog?page=-1')->assertUnprocessable();
        $this->getJson('/pos/catalog?q='.str_repeat('x', 101))->assertUnprocessable();
    }

    public function test_catalog_requires_authentication_and_excludes_inactive_or_archived_products(): void
    {
        $this->getJson('/pos/catalog')->assertUnauthorized();
        $this->actingAs($this->user('employee'));
        $inactive = Product::create(['p_name' => 'Hidden', 'p_quantity' => 5, 'selling_price' => 100, 'is_active' => false]);
        $archived = Product::create(['p_name' => 'Archived', 'p_quantity' => 5, 'selling_price' => 100, 'is_active' => true]);
        $archived->forceFill(['archived_at' => now()])->save();
        $this->getJson('/pos/catalog')->assertJsonCount(0, 'products');
        foreach ([$inactive, $archived] as $product) {
            $this->getJson('/pos/catalog?exact=1&q='.urlencode($product->sku))->assertJsonCount(0, 'products');
        }
    }

    public function test_large_csv_keeps_all_rows_and_centavo_totals_using_bounded_reads(): void
    {
        $user = $this->user('admin');
        $product = Product::create(['p_name' => 'CSV item', 'p_quantity' => 1000, 'selling_price' => 100.01, 'is_active' => true]);
        for ($i = 0; $i < 425; $i++) {
            $sale = Sale::create(['receipt_no' => 'QA-CSV-'.$i, 'user_id' => $user->id, 'subtotal' => 100.01,
                'discount' => 0, 'total' => 100.01, 'status' => 'completed', 'created_at' => Carbon::parse($i < 225 ? '2026-01-15' : '2026-02-15')]);
            $sale->items()->create(['product_id' => $product->id, 'p_name' => $product->p_name, 'quantity' => 1,
                'unit_price' => 100.01, 'unit_cost' => 50, 'discount' => 0, 'line_total' => 100.01]);
        }
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            if (str_starts_with($query->sql, 'select * from "sales"')) {
                $queries[] = $query->sql;
            }
        });
        $csv = $this->csv('custom');
        $rows = array_values(array_filter($csv, fn ($row) => str_starts_with($row[0], 'QA-CSV-')));
        $this->assertCount(425, $rows);
        $this->assertEqualsWithDelta(42504.25, array_sum(array_column($rows, 5)), 0.00001);
        $this->assertGreaterThanOrEqual(3, count($queries));
        foreach ($queries as $sql) {
            $this->assertStringContainsString('limit 200', $sql);
        }
        $summary = $this->csv('this_year');
        $this->assertSame('January 2026', $summary[1][0]);
        $this->assertEquals(22502.25, $summary[1][4]);
        $this->assertSame('February 2026', $summary[2][0]);
        $this->assertEquals(20002, $summary[2][4]);
        $this->assertEquals(42504.25, $summary[3][4]);
    }

    private function csv(string $period): array
    {
        ob_start();
        app(SalesCsvExporter::class)->export(Carbon::parse('2026-01-01'), Carbon::parse('2026-02-28')->endOfDay(), $period)->sendContent();

        return array_map('str_getcsv', array_filter(explode("\n", trim(ob_get_clean()))));
    }

    public function test_approved_expense_identifies_both_requester_and_approver(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user('employee');
        $this->actingAs($admin)->post(route('cash.open'), ['opening_amount' => 1000])->assertSessionHasNoErrors();
        $this->actingAs($staff)->post(route('expense-requests.store'), ['request_id' => (string) Str::uuid(),
            'amount' => 50, 'expense_category' => 'Other', 'description' => 'QA parcel'])->assertSessionHasNoErrors();
        $row = ExpenseRequest::sole();
        $this->actingAs($admin)->patch(route('expense-requests.approve', $row))->assertSessionHasNoErrors();
        $this->get('/expenses')->assertOk()->assertSee('Approved by '.$admin->name)->assertSee('Requested by '.$staff->name);
    }
}
