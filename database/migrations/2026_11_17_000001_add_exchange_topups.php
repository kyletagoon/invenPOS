<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exchanges', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->unique();
            $table->decimal('return_credit', 12, 2)->nullable();
            $table->decimal('replacement_total', 12, 2)->nullable();
            $table->index('created_at');
            foreach (['top_up_amount', 'amount_received', 'change_amount', 'cost_adjustment'] as $column) {
                $table->decimal($column, 12, 2)->default(0);
            }
        });
        Schema::table('exchange_items', fn (Blueprint $table) => $table->decimal('credit_amount', 12, 2)->nullable());
        Schema::create('exchange_replacements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exchange_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->string('sku')->nullable();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('unit_cost', 12, 2);
            $table->decimal('line_total', 12, 2);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('sale_id')->nullable()->change();
            $table->foreignId('exchange_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('payments')->whereNotNull('exchange_id')->exists()) {
            throw new RuntimeException('Paid exchanges exist. Retain this schema to preserve their payment history.');
        }
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('exchange_id');
            $table->unsignedBigInteger('sale_id')->nullable(false)->change();
        });
        Schema::dropIfExists('exchange_replacements');
        Schema::table('exchange_items', fn (Blueprint $table) => $table->dropColumn('credit_amount'));
        Schema::table('exchanges', function (Blueprint $table) {
            $table->dropUnique(['client_uuid']);
            $table->dropIndex(['created_at']);
            $table->dropColumn(['client_uuid', 'return_credit', 'replacement_total', 'top_up_amount', 'amount_received', 'change_amount', 'cost_adjustment']);
        });
    }
};
