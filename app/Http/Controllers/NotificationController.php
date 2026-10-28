<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function index(): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $seen = $user->notifications_seen_at ? Carbon::parse($user->notifications_seen_at) : null;
        $items = collect();

        // 1. Low stock (everyone)
        $low = Product::lowStock()->orderBy('p_quantity')->limit(10)->get();
        $last = StockMovement::whereIn('product_id', $low->pluck('id'))
            ->selectRaw('product_id, MAX(created_at) as t')
            ->groupBy('product_id')
            ->pluck('t', 'product_id');

        foreach ($low as $p) {
            $time = isset($last[$p->id])
                ? Carbon::parse($last[$p->id])
                : ($p->updated_at ?? $p->created_at ?? now()->subYear());

            $items->push([
                'type'  => 'low',
                'title' => $p->p_quantity < 1 ? "Out of stock: {$p->p_name}" : "Low stock: {$p->p_name}",
                'body'  => $p->p_quantity < 1
                    ? 'No more left. Restock needed.'
                    : "Only {$p->p_quantity} left (reorder at {$p->reorder_level}).",
                'time'  => $time,
                'url'   => route('low-stock.index'),
            ]);
        }

        if ($user->hasRole('admin')) {
            // 2. Requests waiting for approval (admins)
            $pending = StockRequest::with('product', 'requester')
                ->where('status', StockRequest::PENDING)->latest()->limit(10)->get();

            foreach ($pending as $r) {
                $items->push([
                    'type'  => 'pending',
                    'title' => 'Stock approval needed',
                    'body'  => ($r->requester?->name ?? 'An employee') . ' wants ' . sprintf('%+d', $r->quantity_change)
                        . ' for ' . ($r->product?->p_name ?? 'a product') . '.',
                    'time'  => $r->created_at,
                    'url'   => route('stock-requests.index'),
                ]);
            }
        } else {
            // 3. Results of my own requests (employees)
            $mine = StockRequest::with('product')
                ->where('requested_by', $user->id)
                ->where('status', '!=', StockRequest::PENDING)
                ->where('reviewed_at', '>=', now()->subDays(7))
                ->latest('reviewed_at')->limit(10)->get();

            foreach ($mine as $r) {
                $approved = $r->status === StockRequest::APPROVED;
                $items->push([
                    'type'  => $approved ? 'approved' : 'rejected',
                    'title' => $approved ? 'Stock request approved' : 'Stock request rejected',
                    'body'  => sprintf('%+d', $r->quantity_change) . ' for ' . ($r->product?->p_name ?? 'a product')
                        . ($r->review_note ? '. Note: ' . $r->review_note : '.'),
                    'time'  => $r->reviewed_at,
                    'url'   => route('stock-requests.index'),
                ]);
            }
        }

        $items = $items->sortByDesc('time')->take(15)->values()->map(fn ($i) => [
            'type'   => $i['type'],
            'title'  => $i['title'],
            'body'   => $i['body'],
            'ago'    => $i['time']->diffForHumans(),
            'unread' => $seen === null || $i['time']->gt($seen),
            'url'    => $i['url'],
        ]);

        return response()->json([
            'unread' => $items->where('unread', true)->count(),
            'items'  => $items,
        ]);
    }

    /** Called when the bell is opened. */
    public function seen(): JsonResponse
    {
        User::whereKey(Auth::id())->update(['notifications_seen_at' => now()]);

        return response()->json(['ok' => true]);
    }
}