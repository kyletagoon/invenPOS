<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockRequest;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Repeatable profiling fixtures, never a production database benchmark. */
class BaselineReadPagesTest extends TestCase
{
    use RefreshDatabase;

    public static function sizes(): array
    {
        return ['small' => [20], 'larger' => [200]];
    }

    #[DataProvider('sizes')]
    public function test_key_pages_render_with_small_and_larger_datasets(int $size): void
    {
        Role::findOrCreate('admin', 'web');
        $user = User::factory()->create();
        $user->assignRole('admin');
        $category = Category::create(['category_name' => 'Baseline category']);
        for ($i = 0; $i < $size; $i++) {
            $product = Product::create([
                'p_name' => 'Baseline item '.$i, 'category_id' => $category->id,
                'cost_price' => 40, 'selling_price' => 100,
                'p_quantity' => $i % 5 === 0 ? 2 : 30, 'reorder_level' => 5, 'is_active' => true,
            ]);
            $sale = Sale::create([
                'receipt_no' => 'BASE-'.str_pad((string) $i, 6, '0', STR_PAD_LEFT),
                'user_id' => $user->id, 'subtotal' => 100, 'total' => 100, 'status' => 'completed',
            ]);
            $sale->items()->create([
                'product_id' => $product->id, 'p_name' => $product->p_name,
                'quantity' => 1, 'unit_price' => 100, 'unit_cost' => 40, 'discount' => 0, 'line_total' => 100,
            ]);
            if ($i % 10 === 0) {
                StockRequest::create([
                    'product_id' => $product->id, 'requested_by' => $user->id,
                    'quantity_change' => 5, 'status' => 'pending',
                ]);
            }
        }
        $this->actingAs($user);
        $queries = 0;
        $databaseMs = 0;
        DB::listen(function (QueryExecuted $query) use (&$queries, &$databaseMs) {
            $queries++;
            $databaseMs += $query->time;
        });
        foreach (['/dashboard', '/pos', '/products', '/exchange', '/receipts', '/activity', '/reports', '/notifications',
            '/categories', '/low-stock', '/stock-requests', '/damaged', '/expenses', '/discounts', '/events',
            '/admin/users', '/account', '/products/create', '/categories/create', '/admin/users/create'] as $path) {
            $samples = [];
            for ($sample = 0; $sample < 3; $sample++) {
                $queries = 0;
                $databaseMs = 0;
                $start = hrtime(true);
                $response = $this->get($path);
                $response->assertOk();
                $samples[] = [
                    'elapsed_ms' => round((hrtime(true) - $start) / 1e6, 2),
                    'queries' => $queries, 'database_ms' => round($databaseMs, 2),
                    'response_bytes' => strlen($response->getContent()),
                ];
            }
            if (getenv('POS_QA_PROFILE') === '1') {
                fwrite(STDOUT, 'PROFILE '.json_encode(['size' => $size, 'path' => $path, 'samples' => $samples]).PHP_EOL);
            }
        }
    }
}
