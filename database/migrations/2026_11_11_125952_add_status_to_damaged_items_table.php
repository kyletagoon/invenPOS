<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('damaged_items', function (Blueprint $table) {
            // Values will be: 'logged', 'deducted', 'pending'
            $table->string('status', 20)->default('logged')->after('reason');
        });
    }

    public function down(): void
    {
        Schema::table('damaged_items', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};