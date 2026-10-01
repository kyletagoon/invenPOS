<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('p_name', 100)->comment('Name at time of sale');
            $table->integer('quantity');
            $table->decimal('unit_price', 10, 2)->comment('Price at time of sale');
            $table->decimal('unit_cost', 10, 2)->default(0)->comment('Cost at time of sale, for profit reports');
            $table->decimal('discount', 10, 2)->default(0)->comment('Discount on this line item only');
            $table->decimal('line_total', 10, 2);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sale_items');
    }
};
