<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('damaged_items', function (Blueprint $table) {
            $table->foreignId('stock_request_id')->nullable()->unique()->constrained()->nullOnDelete();
        });

        // Older versions wrote both rows in one transaction without storing a link.
        DB::table('damaged_items')->where('status', 'pending')->chunkById(200, function ($items) {
            foreach ($items as $item) {
                $identity = ['product_id' => $item->product_id, 'created_at' => $item->created_at];
                $requests = DB::table('stock_requests')->where($identity)->where('requested_by', $item->user_id)
                    ->where('quantity_change', -$item->quantity)->where('reason', 'Damaged item: '.$item->reason)
                    ->limit(2)->get();
                $matches = DB::table('damaged_items')->where($identity)->where('user_id', $item->user_id)
                    ->where('quantity', $item->quantity)->where('reason', $item->reason)->where('status', 'pending')->count();
                if ($requests->count() !== 1 || $matches !== 1) {
                    continue;
                }
                $request = $requests->first();
                $status = match ($request->status) {
                    'approved' => 'deducted', 'rejected' => 'rejected', default => 'pending',
                };
                DB::table('damaged_items')->where('id', $item->id)->update(['stock_request_id' => $request->id, 'status' => $status]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('damaged_items', function (Blueprint $table) {
            $table->dropForeign(['stock_request_id']);
            $table->dropUnique(['stock_request_id']);
            $table->dropColumn('stock_request_id');
        });
    }
};
