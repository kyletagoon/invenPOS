<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductArchiveService
{
    public function archive(Product $product, User $admin): void
    {
        abort_unless($admin->hasRole('admin'), 403);
        DB::transaction(function () use ($product) {
            $locked = Product::lockForUpdate()->findOrFail($product->id);
            if ($locked->archived_at) {
                return;
            }
            if ((int) $locked->p_quantity !== 0) {
                throw ValidationException::withMessages(['archive' => 'Account for all remaining stock through a stock adjustment before archiving this product.']);
            }
            if (StockRequest::where('product_id', $locked->id)->where('status', StockRequest::PENDING)->exists()) {
                throw ValidationException::withMessages(['archive' => 'Review pending stock requests before archiving this product.']);
            }
            $locked->archived_at = now();
            $locked->is_active = false;
            $locked->save();
        }, 5);
    }

    public function restore(Product $product, User $admin): void
    {
        abort_unless($admin->hasRole('admin'), 403);
        DB::transaction(function () use ($product) {
            $locked = Product::lockForUpdate()->findOrFail($product->id);
            if ($locked->archived_at) {
                \App\Models\Category::ensureCurrent([$locked->category_id], 'archive');
                $locked->archived_at = null;
                $locked->is_active = false;
                $locked->save();
            }
        }, 5);
    }
}
