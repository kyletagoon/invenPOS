<?php

namespace App\Bell;

use App\Models\StockRequest;
use App\Models\User;

/** Answers to my own stock requests from the last 7 days. Employees only. */
class MyRequestResultBellSource implements BellSource
{
    public function items(User $user): array
    {
        if ($user->hasRole('admin')) {
            return [];
        }

        $items = [];
        $mine = StockRequest::with('product')
            ->where('requested_by', $user->id)
            ->where('status', '!=', StockRequest::PENDING)
            ->where('reviewed_at', '>=', now()->subDays(7))
            ->latest('reviewed_at')->limit(10)->get();

        foreach ($mine as $r) {
            $approved = $r->status === StockRequest::APPROVED;
            $items[] = [
                'type'  => $approved ? 'approved' : 'rejected',
                'title' => $approved ? 'Stock request approved' : 'Stock request rejected',
                'body'  => sprintf('%+d', $r->quantity_change) . ' for ' . ($r->product?->p_name ?? 'a product')
                    . ($r->review_note ? '. Note: ' . $r->review_note : '.'),
                'time'  => $r->reviewed_at,
                'url'   => route('stock-requests.index'),
            ];
        }

        return $items;
    }
}
