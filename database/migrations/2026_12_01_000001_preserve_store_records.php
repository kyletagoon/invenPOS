<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('cash_change', 14, 2)->nullable();
        });
        Schema::table('expense', function (Blueprint $table) {
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('voided_by_name')->nullable();
            $table->string('void_reason')->nullable();
        });
        Schema::table('remittances', function (Blueprint $table) {
            $table->uuid('request_id')->nullable()->unique();
        });
        Schema::create('cash_drawer_locks', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
        });
        DB::table('cash_drawer_locks')->insert(['id' => 1]);
        Schema::table('daily_stock_counts', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(1);
            $table->decimal('counted_cash', 14, 2)->nullable();
        });
        Schema::create('stock_count_corrections', function (Blueprint $table) {
            $table->id();
            $table->date('count_date')->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name');
            $table->json('previous_quantities');
            $table->decimal('previous_cash', 14, 2)->nullable();
            $table->string('reason');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_count_corrections');
        Schema::table('daily_stock_counts', fn (Blueprint $t) => $t->dropColumn(['revision', 'counted_cash']));
        Schema::dropIfExists('cash_drawer_locks');
        Schema::table('remittances', function (Blueprint $t) {
            $t->dropUnique(['request_id']);
            $t->dropColumn('request_id');
        });
        Schema::table('expense', function (Blueprint $t) {
            $t->dropConstrainedForeignId('voided_by');
            $t->dropColumn(['voided_at', 'void_reason', 'voided_by_name']);
        });
        Schema::table('sales', fn (Blueprint $t) => $t->dropColumn('cash_change'));
    }
};
