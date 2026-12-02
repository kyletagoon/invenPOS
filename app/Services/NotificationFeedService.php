<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;

/** Queries and assembles the notification feed independently of HTTP responses. */
class NotificationFeedService
{
    public function for(User $user): array
    {
        $isAdmin = $user->hasRole('admin');

        $notifications = collect();

        // ---------------------------------------------------------
        // 1. DAMAGED ITEMS (Laravel Database Notifications)
        // ---------------------------------------------------------
        $dbNotifications = $user->notifications()->take(15)->get()->map(function ($notification) {
            return [
                'id' => $notification->id,
                'type' => $notification->data['type'] ?? 'info',
                'title' => $notification->data['title'] ?? 'Notification',
                'body' => $notification->data['body'] ?? '',
                'url' => $notification->data['url'] ?? '#',
                'time_raw' => $notification->created_at,
                'ago' => $notification->created_at->diffForHumans(),
                'unread' => is_null($notification->read_at),
                'unique_id' => 'db_'.$notification->id,
            ];
        });
        $notifications = $notifications->concat($dbNotifications);

        // ---------------------------------------------------------
        // 2. LOW STOCK (Dynamic query - Admin only)
        // ---------------------------------------------------------
        if ($isAdmin) {
            $lowStocks = Product::where('is_active', true)
                ->whereColumn('p_quantity', '<=', 'reorder_level')
                ->take(10)
                ->get()
                ->map(function ($product) {
                    return [
                        'id' => $product->id,
                        'type' => 'low',
                        'title' => 'Low Stock Alert',
                        'body' => "{$product->p_name} only has {$product->p_quantity} pieces left.",
                        'url' => route('low-stock.index'),
                        'time_raw' => now(), // Low stock doesn't have a specific time, use now
                        'ago' => 'Needs attention',
                        'unread' => true,
                        'unique_id' => 'low_'.$product->id,
                    ];
                });
            $notifications = $notifications->concat($lowStocks);
        }

        // ---------------------------------------------------------
        // 3. STOCK REQUESTS (Dynamic query)
        // ---------------------------------------------------------
        $requestsQuery = StockRequest::with('product:id,p_name');
        if ($isAdmin) {
            $requestsQuery->where('status', 'pending');
        } else {
            $requestsQuery->where('requested_by', $user->id)->where('status', '!=', 'pending');
            $requestsQuery->orderByRaw('COALESCE(reviewed_at, created_at) DESC');
        }

        $requests = $requestsQuery->latest()->take(10)->get()->map(function ($req) use ($isAdmin) {
            $eventTime = $isAdmin ? $req->created_at : ($req->reviewed_at ?? $req->created_at);
            return [
                'id' => $req->id,
                'type' => $isAdmin ? 'pending' : ($req->status === 'approved' ? 'approved' : 'rejected'),
                'title' => 'Stock Request '.ucfirst($req->status),
                'body' => 'Requested '.sprintf('%+d', $req->quantity_change).' for '.($req->product?->p_name ?? 'a product'),
                'url' => route('stock-requests.index'),
                'time_raw' => $eventTime,
                'ago' => $eventTime->diffForHumans(),
                'unread' => $isAdmin || $req->requester_read_at === null,
                'unique_id' => 'req_'.$req->id,
            ];
        });
        $notifications = $notifications->concat($requests);

        // ---------------------------------------------------------
        // 4. SORT AND FORMAT
        // ---------------------------------------------------------
        // Sort by the raw time (newest first) and take the top 20
        $sorted = $notifications->sortByDesc('time_raw')->take(20)->values();

        // Calculate total unread count
        $unreadCount = $sorted->where('unread', true)->count();

        // Remove the raw time before sending to frontend
        $finalItems = $sorted->map(function ($item) {
            unset($item['time_raw']);

            return $item;
        });

        return ['unread' => $unreadCount, 'items' => $finalItems];
    }

    public function markSeen(User $user, ?array $notificationIds = null, array $requestIds = []): void
    {
        $notifications = $user->unreadNotifications();
        if ($notificationIds !== null) {
            $notifications->whereKey($notificationIds);
        }
        $notifications->update(['read_at' => now()]);

        if ($requestIds && ! $user->hasRole('admin')) {
            StockRequest::where('requested_by', $user->id)
                ->whereKey($requestIds)
                ->whereIn('status', [StockRequest::APPROVED, StockRequest::REJECTED])
                ->whereNull('requester_read_at')
                ->toBase()->update(['requester_read_at' => now()]);
        }
    }
}
