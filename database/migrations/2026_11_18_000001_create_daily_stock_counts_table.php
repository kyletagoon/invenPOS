<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_stock_counts', function (Blueprint $table) {
            $table->date('count_date')->primary();
            $table->json('quantities');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_stock_counts');
    }
};
