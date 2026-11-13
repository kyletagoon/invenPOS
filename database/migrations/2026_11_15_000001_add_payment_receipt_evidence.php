<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_evidence', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 24);
            $table->string('other_type', 40)->nullable();
            $table->string('image_path');
            $table->char('image_hash', 64)->index();
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->string('reference_no', 100)->nullable()->change();
            $table->uuid('receipt_evidence_id')->nullable()->unique();
            $table->foreign('receipt_evidence_id')->references('id')->on('payment_evidence')->restrictOnDelete();
            $table->char('reference_key', 64)->nullable()->unique();
            $table->char('receipt_image_hash', 64)->nullable()->unique();
            $table->foreignId('manually_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('manually_verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['receipt_evidence_id']);
            $table->dropConstrainedForeignId('manually_verified_by');
            $table->dropColumn(['receipt_evidence_id', 'reference_key', 'receipt_image_hash', 'manually_verified_at']);
        });
        Schema::dropIfExists('payment_evidence');
    }
};
