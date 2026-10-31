<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per day: the cash the drawer started with
        Schema::create('cash_openings', function (Blueprint $table) {
            $table->id();
            $table->date('business_date')->unique();
            $table->decimal('expected_amount', 12, 2)->nullable(); // yesterday's cash on hand
            $table->decimal('opening_amount', 12, 2);              // what the cashier confirmed
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        // Cash handed over to the owner or bank
        Schema::create('remittances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('note')->nullable();
            $table->dateTime('remitted_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remittances');
        Schema::dropIfExists('cash_openings');
    }
};