<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar_path')->nullable();
            $table->string('avatar_style', 10)->default('initials'); // initials or photo
            $table->string('avatar_color', 7)->default('#212529');
            $table->string('theme', 5)->default('light');            // light or dark
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['avatar_path', 'avatar_style', 'avatar_color', 'theme']);
        });
    }
};