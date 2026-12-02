<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('payment_types')->insertOrIgnore([
            ['name_key' => 'CASH', 'name' => 'Cash'],
            ['name_key' => 'GCASH', 'name' => 'GCash'],
        ]);
    }

    public function down(): void
    {
        DB::table('payment_types')->whereIn('name_key', ['CASH', 'GCASH'])->delete();
    }
};
