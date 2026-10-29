<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('expense', 'beneficiary_id')) {
            return;
        }

        Schema::table('expense', function (Blueprint $table) {
            $table->unsignedBigInteger('beneficiary_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('expense', function (Blueprint $table) {
            $table->dropColumn('beneficiary_id');
        });
    }
};