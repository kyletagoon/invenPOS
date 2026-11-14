<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class NotificationController extends Controller
{
    public function index()
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $isAdmin = $user->hasRole('admin');
        
        $notifications = collect();

        // ---------------------------------------------------------
        // 1. DAMAGED ITEMS (Laravel Database Notifications)
        // ---------------------------------------------------------
        $dbNotifications = $user->notifications()->take(15)->get()->map(function ($notification) {
            return [
                'id'        => $notification->id,
                'type'      => $notification->data['type'] ?? 'info',
                'title'     => $notification->data['title'] ?? 'Notification',
                'body'      => $notification->data['body'] ?? '',
                'url'       => $notification->data['url'] ?? '#',
                'time_raw'  => $notification->created_at,
                'ago'       => $notification->created_at->diffForHumans(),
                'unread'    => is_null($notification->read_at),
                'unique_id' => 'db_' . $notification->id,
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
                        'id'        => $product->id,
                        'type'      => 'low',
                        'title'     => 'Low Stock Alert',
                        'body'      => "{$product->p_name} only has {$product->p_quantity} pieces left.",
                        'url'       => route('low-stock.index'),
                        'time_raw'  => now(), // Low stock doesn't have a specific time, use now
                        'ago'       => 'Needs attention',
                        'unread'    => true,
                        'unique_id' => 'low_' . $product->id,
                    ];
                });
            $notifications = $notifications->concat($lowStocks);
        }

        // ---------------------------------------------------------
        // 3. STOCK REQUESTS (Dynamic query)
        // ---------------------------------------------------------
        $requestsQuery = StockRequest::query();
        if ($isAdmin) {
            $requestsQuery->where('status', 'pending');
        } else {
            $requestsQuery->where('requested_by', $user->id)->where('status', '!=', 'pending');
        }

        $requests = $requestsQuery->latest()->take(10)->get()->map(function ($req) use ($isAdmin) {
            return [
                'id'        => $req->id,
                'type'      => $isAdmin ? 'pending' : ($req->status === 'approved' ? 'approved' : 'rejected'),
                'title'     => 'Stock Request ' . ucfirst($req->status),
                'body'      => "Requested " . sprintf('%+d', $req->quantity_change) . " for " . ($req->product?->p_name ?? 'a product'),
                'url'       => route('stock-requests.index'),
                'time_raw'  => $req->created_at,
                'ago'       => $req->created_at->diffForHumans(),
                'unread'    => true,
                'unique_id' => 'req_' . $req->id,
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
        $finalItems = $sorted->map(function($item) {
            unset($item['time_raw']);
            return $item;
        });

        return response()->json([
            'unread' => $unreadCount,
            'items'  => $finalItems,
        ]);
    }

    public function seen()
    {
        // Mark the database notifications as read
        Auth::user()->unreadNotifications->markAsRead();
        
        // Note: Low stock and Pending requests are dynamic queries. 
        // They will disappear automatically when the admin fixes the stock or approves the request.
        
        return response()->json(['success' => true]);
    }
}