<?php

namespace App\Bell;

use App\Models\StockRequest;
use App\Models\User;

/** Stock requests waiting for approval. Admins only. */
class PendingApprovalBellSource implements BellSource
{
    public function items(User $user): array
    {
        if (! $user->hasRole('admin')) {
            return [];
        }

        $items = [];
        $pending = StockRequest::with('product', 'requester')
            ->where('status', StockRequest::PENDING)->latest()->limit(10)->get();

        foreach ($pending as $r) {
            $items[] = [
                'type'  => 'pending',
                'title' => 'Stock approval needed',
                'body'  => ($r->requester?->name ?? 'An employee') . ' wants ' . sprintf('%+d', $r->quantity_change)
                    . ' for ' . ($r->product?->p_name ?? 'a product') . '.',
                'time'  => $r->created_at,
                'url'   => route('stock-requests.index'),
            ];
        }

        return $items;
    }
}
