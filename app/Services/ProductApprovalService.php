<?php

namespace App\Services;

use App\Contracts\StockAdjuster;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class ProductApprovalService
{
    public function __construct(private StockAdjuster $stock) {}

    public function approve(StockRequest $request, User $admin, array $details): void
    {
        abort_unless($admin->hasRole('admin'), 403);

        $details = Validator::make($details, [
            'selling_price' => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
            'cost_price' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            'quantity' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'reorder_level' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'approval_note' => ['nullable', 'string', 'max:160'],
        ])->validate();

        DB::transaction(function () use ($request, $admin, $details) {
            $locked = StockRequest::lockForUpdate()->findOrFail($request->id);
            if (! $locked->is_new_product || $locked->status !== StockRequest::PENDING) {
                throw new RuntimeException('This new-product request is not pending approval.');
            }

            $product = Product::lockForUpdate()->findOrFail($locked->product_id);
            if ($product->archived_at || $product->p_quantity !== 0 || $product->is_active) {
                throw new RuntimeException('The product has changed. Review its stock and status before approval.');
            }

            $product->update([
                'selling_price' => $details['selling_price'],
                'cost_price' => $details['cost_price'],
                'reorder_level' => $details['reorder_level'],
                'is_active' => true,
            ]);

            $this->stock->applyDirect(
                $product,
                $admin,
                (int) $details['quantity'],
                "New product approved from request #{$locked->id}",
                "Request #{$locked->id}"
            );

            $summary = 'Approved starting stock: '.$details['quantity']
                .'. Selling price: PHP '.number_format((float) $details['selling_price'], 2, '.', '');
            $note = trim((string) ($details['approval_note'] ?? ''));
            $reviewNote = mb_substr($summary, 0, 80)
                .($note !== '' ? "\nAdmin note: ".$note : '');

            $locked->update([
                'status' => StockRequest::APPROVED,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'review_note' => $reviewNote,
            ]);
        });
    }
}
