<?php

namespace App\Services\Presentation;

use App\Models\CashOpening;
use App\Models\Category;
use App\Models\DiscountPreset;
use App\Models\Expense;
use App\Models\ExpenseRequest;
use App\Models\Product;
use App\Models\Remittance;
use App\Models\StockMovement;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\CheckoutService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class BoutiqueDataset
{
    /** Authentication, user profiles, migrations and physical uploaded files are retained. */
    public const TABLES = [
        'notification_reads', 'notifications', 'demo_payments', 'stock_count_corrections', 'daily_stock_counts',
        'expense_requests', 'expense', 'credit_ledger', 'payments', 'payment_evidence',
        'exchange_replacements', 'exchange_items', 'stock_movements', 'exchanges', 'void_logs',
        'sale_items', 'sales', 'damaged_items', 'stock_requests', 'receipt_sequences',
        'remittances', 'cash_openings', 'event_category', 'event_product', 'events',
        'discount_presets', 'products', 'categories', 'suppliers', 'customers', 'payment_types',
        'jobs', 'failed_jobs', 'job_batches',
    ];

    public function catalogue(): array
    {
        return json_decode(file_get_contents(database_path('data/boutique-presentation.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public function actor(): User
    {
        return User::role('admin')->where('is_active', true)->whereNull('archived_at')->orderBy('id')->first()
            ?? throw new RuntimeException('An existing active administrator is required. No accounts will be created or reset.');
    }

    public function counts(): array
    {
        $counts = [];
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table)) {
                $counts[$table] = DB::table($table)->count();
            }
        }

        return $counts;
    }

    /** Refresh an already prepared catalogue without replacing its inventory or history. */
    public function refreshImages(): array
    {
        $this->actor();
        $data = $this->catalogue();

        return DB::transaction(function () use ($data) {
            $products = Product::whereIn('sku', array_column($data, 'sku'))->orderBy('id')->lockForUpdate()->get()->keyBy('sku');
            if ($products->count() !== count($data)) {
                throw new RuntimeException('The complete presentation catalogue was not found. Run presentation:prepare without --refresh-images first. Nothing was changed.');
            }
            if (StockRequest::where('is_new_product', true)->exists()
                || DB::table('damaged_items')->where('status', 'pending')->whereNotNull('stock_request_id')->exists()) {
                throw new RuntimeException('Approvals are linked to new-product or pending damage workflows. Use the full presentation reset to replace those workflows together. Nothing was changed.');
            }
            foreach ($data as $row) {
                $products[$row['sku']]->forceFill(['image_path' => $row['image_path']])->saveQuietly();
            }
            $deleted = DB::table('stock_requests')->delete();

            return ['pictures_updated' => $products->count(), 'stock_approvals_removed' => $deleted];
        });
    }

    public function replace(): array
    {
        $admin = $this->actor();
        $data = $this->catalogue();
        $at = now()->toImmutable();
        // Materialise the deletion plan before writing, with constraints left enabled.
        $remaining = array_values(array_filter(self::TABLES, Schema::hasTable(...)));
        if (DB::getDriverName() === 'mysql' && DB::table('information_schema.tables')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())->whereIn('TABLE_NAME', $remaining)
            ->where('ENGINE', '!=', 'InnoDB')->exists()) {
            throw new RuntimeException('Business tables must use InnoDB for a transaction-safe replacement. Nothing was replaced.');
        }
        $foreign = [];
        foreach ($remaining as $table) {
            $foreign[$table] = array_column(Schema::getForeignKeys($table), 'foreign_table');
        }
        $order = [];
        while ($remaining) {
            $children = array_values(array_filter($remaining, fn ($parent) => ! collect($remaining)->contains(
                fn ($child) => $child !== $parent && in_array($parent, $foreign[$child], true)
            )));
            if (! $children) {
                throw new RuntimeException('Unexpected cyclic business-table references. Nothing was replaced.');
            }
            $order = array_merge($order, $children);
            $remaining = array_values(array_diff($remaining, $children));
        }
        $cashiers = User::role(['admin', 'employee'])->where('is_active', true)->whereNull('archived_at')->orderBy('id')->get();
        $staff = User::role('employee')->where('is_active', true)->whereNull('archived_at')->orderBy('id')->first();

        return Model::withoutEvents(fn () => DB::transaction(function () use ($order, $admin, $data, $at, $cashiers, $staff) {
            foreach ($order as $table) {
                DB::table($table)->delete();
            }
            DB::table('cash_drawer_locks')->insertOrIgnore(['id' => 1]);
            DB::table('payment_types')->insert([
                ['name_key' => 'CASH', 'name' => 'Cash'], ['name_key' => 'GCASH', 'name' => 'GCash'], ['name_key' => 'MAYA', 'name' => 'Maya'],
            ]);
            foreach ([['Loyalty discount', 'percent', 5], ['Promotional discount', 'percent', 10], ['Courtesy discount', 'fixed', 20]] as [$name, $type, $value]) {
                DiscountPreset::create(compact('name', 'type', 'value') + ['is_active' => true]);
            }
            $categories = [];
            foreach (array_unique(array_column($data, 'category')) as $name) {
                $categories[$name] = Category::create(['category_name' => $name])->id;
            }
            $products = [];
            // Reserve exactly the units sold by the fictional history, so final stock matches the catalogue.
            $plan = [];
            for ($day = 13; $day >= 0; $day--) {
                for ($sale = 0; $sale < 2; $sale++) {
                    $first = ($day * 5 + $sale * 7) % count($data);
                    $second = ($first + 9) % count($data);
                    $plan[] = ['day' => $day, 'slot' => $sale, 'lines' => [$first => 1 + ($day % 2), $second => 1]];
                }
            }
            $needed = array_fill(0, count($data), 0);
            foreach ($plan as $sale) {
                foreach ($sale['lines'] as $i => $quantity) {
                    $needed[$i] += $quantity;
                }
            }
            foreach ($data as $i => $row) {
                $product = Product::create([
                    'p_name' => $row['name'], 'sku' => $row['sku'], 'barcode' => $row['barcode'], 'unit' => $row['unit'],
                    'category_id' => $categories[$row['category']], 'image_path' => $row['image_path'], 'cost_price' => $row['cost_price'], 'selling_price' => $row['selling_price'],
                    'p_quantity' => $row['stock'] + $needed[$i], 'reorder_level' => $row['reorder_level'], 'is_active' => true,
                ]);
                $product->forceFill(['created_at' => $at->subDays(14)->startOfDay()->addHours(9)])->saveQuietly();
                $products[$i] = $product;
                $movement = StockMovement::create(['product_id' => $product->id, 'user_id' => $admin->id, 'movement_type' => 'purchase',
                    'quantity_change' => $product->p_quantity, 'reference' => 'PRESENTATION-OPENING', 'notes' => 'Fictional presentation opening stock']);
                $movement->forceFill(['created_at' => $at->subDays(14)->startOfDay()->addHours(9)])->saveQuietly();
            }
            $opening = 1000.0;
            for ($day = 13; $day >= 0; $day--) {
                $date = $at->subDays($day)->startOfDay();
                CashOpening::create(['business_date' => $date->toDateString(), 'expected_amount' => $day === 13 ? null : $opening,
                    'opening_amount' => $opening, 'note' => 'Fictional presentation cash float', 'user_id' => $admin->id]);
                $dailySales = 0;
                foreach (array_filter($plan, fn ($sale) => $sale['day'] === $day) as $sale) {
                    $seconds = $day === 0 ? (int) ($date->diffInSeconds($at) * ($sale['slot'] === 0 ? .3 : .7)) : (10 + $sale['slot'] * 5) * 3600;
                    $soldAt = $date->addSeconds($seconds);
                    $items = [];
                    $amount = 0;
                    foreach ($sale['lines'] as $i => $quantity) {
                        $items[] = ['product_id' => $products[$i]->id, 'quantity' => $quantity];
                        $amount += $quantity * $data[$i]['selling_price'];
                    }
                    $record = Carbon::withTestNow($soldAt, fn () => app(CheckoutService::class)->checkout(
                        $cashiers[($day + $sale['slot']) % $cashiers->count()],
                        ['client_uuid' => (string) Str::uuid(), 'items' => $items, 'payments' => [['method' => 'cash', 'amount' => $amount]]]
                    ));
                    $dailySales += (float) $record->total;
                }
                $expense = in_array($day, [10, 6, 2], true) ? 120.0 : 0.0;
                if ($expense) {
                    Expense::create(['user_id' => $admin->id, 'description' => 'Presentation sample: packaging supplies',
                        'expense_category' => 'Supplies', 'amount' => $expense, 'expense_date' => $date->toDateString()]);
                }
                if ($day > 0) {
                    Remittance::create(['user_id' => $admin->id, 'amount' => $dailySales - $expense,
                        'note' => 'Fictional presentation end-of-day remittance', 'remitted_at' => $date->addHours(18), 'request_id' => (string) Str::uuid()]);
                }
            }
            if ($staff) {
                ExpenseRequest::create(['request_id' => (string) Str::uuid(), 'requested_by' => $staff->id,
                    'amount' => 180, 'expense_category' => 'Supplies', 'description' => 'Presentation sample: shopping bags and garment tags', 'status' => 'pending']);
            }

            return ['categories' => count($categories), 'products' => count($products), 'units' => Product::sum('p_quantity'),
                'low_stock' => Product::lowStock()->count(), 'sales' => count($plan), 'cashier_accounts' => $cashiers->count()];
        }));
    }
}
