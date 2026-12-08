<?php

namespace App\Services;

use App\Contracts\StockAdjuster;
use App\Contracts\StockRequestSubmitter;
use App\Contracts\StockReviewer;
use App\Models\DamagedItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class StockApprovalService implements StockAdjuster, StockRequestSubmitter, StockReviewer
{
    /** An employee asks for a stock change. Nothing changes until an admin approves it. */
    public function submit(Product $product, User $by, int $delta, ?string $reason = null): StockRequest
    {
        return DB::transaction(function () use ($product, $by, $delta, $reason) {
            $locked = Product::lockForUpdate()->findOrFail($product->id);
            if ($locked->archived_at) {
                throw ValidationException::withMessages(['product' => 'Restore this product before requesting stock changes.']);
            }

            return StockRequest::create([
                'product_id' => $locked->id,
                'requested_by' => $by->id,
                'quantity_change' => $delta,
                'reason' => $reason,
                'status' => StockRequest::PENDING,
            ]);
        }, 5);
    }

    /** Changes the stock right away and logs it. Used for admins and for approved requests. */
    public function applyDirect(Product $product, User $by, int $delta, ?string $note = null, ?string $reference = null): void
    {
        if ($delta === 0) {
            return;
        }

        DB::transaction(function () use ($product, $by, $delta, $note, $reference) {
            $locked = Product::lockForUpdate()->findOrFail($product->id);
            if ($locked->archived_at) {
                throw ValidationException::withMessages(['product' => 'Restore this product before changing its stock.']);
            }

            if ($locked->p_quantity + $delta < 0) {
                throw new RuntimeException("Stock for {$locked->p_name} cannot go below zero.");
            }

            $locked->increment('p_quantity', $delta);

            StockMovement::create([
                'product_id' => $locked->id,
                'user_id' => $by->id,
                // Allowed words in the stock_movements table: purchase (stock in), adjustment (stock out/corrections)
                'movement_type' => $delta > 0 ? 'purchase' : 'adjustment',
                'quantity_change' => $delta,
                'reference' => $reference,
                'notes' => $note,
            ]);
        });
    }

    public function approve(StockRequest $stockRequest, User $admin): void
    {
        DB::transaction(function () use ($stockRequest, $admin) {
            $r = StockRequest::lockForUpdate()->findOrFail($stockRequest->id);

            if ($r->status !== StockRequest::PENDING) {
                throw new RuntimeException('This request was already reviewed.');
            }

            if ($r->is_new_product || StockRequest::productNeedsApproval($r->product_id)) {
                throw new RuntimeException('Review the new product price and starting stock before approval.');
            }

            $requester = $r->requester?->name ?? 'unknown';
            $this->applyDirect(
                $r->product,
                $admin,
                $r->quantity_change,
                mb_substr("Approved request #{$r->id} (requested by {$requester}). {$r->reason}", 0, 255),
                "Request #{$r->id}"
            );

            $r->update([
                'status' => StockRequest::APPROVED,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);
            if ($r->quantity_change < 0) {
                DamagedItem::where('stock_request_id', $r->id)->update(['status' => 'deducted']);
            }
        });
    }

    public function reject(StockRequest $stockRequest, User $admin, ?string $note = null): void
    {
        DB::transaction(function () use ($stockRequest, $admin, $note) {
            $r = StockRequest::lockForUpdate()->findOrFail($stockRequest->id);

            if ($r->status !== StockRequest::PENDING) {
                throw new RuntimeException('This request was already reviewed.');
            }

            $r->update([
                'status' => StockRequest::REJECTED,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ]);
            if ($r->quantity_change < 0) {
                DamagedItem::where('stock_request_id', $r->id)->update(['status' => 'rejected']);
            }
        });
    }
}
