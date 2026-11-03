<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** table => list of column sets that get an index */
    private array $indexes = [
        'sales'           => [['created_at'], ['status', 'created_at'], ['user_id']],
        'payments'        => [['sale_id'], ['m_payment', 'reference_no']],
        'sale_items'      => [['sale_id'], ['product_id']],
        'stock_movements' => [['product_id'], ['created_at']],
        'products'        => [['category_id'], ['p_quantity']],
        'expenses'        => [['expense_date']],
    ];

    public function up(): void
    {
        foreach ($this->indexes as $table => $sets) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($sets as $cols) {
                if (! Schema::hasColumns($table, $cols) || Schema::hasIndex($table, $cols)) {
                    continue;
                }
                Schema::table($table, fn (Blueprint $t) => $t->index($cols));
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as $table => $sets) {
            foreach ($sets as $cols) {
                try {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($cols));
                } catch (\Throwable $e) {
                    // index was not created by this migration
                }
            }
        }
    }
};