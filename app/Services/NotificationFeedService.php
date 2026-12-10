<?php

namespace App\Services;

use App\Models\ExpenseRequest;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class NotificationFeedService
{
    public function for(User $user): array
    {
        $notices = $user->notifications()
            ->reorder()->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('created_at')->orderByDesc('id')->limit(15)->get()
            ->map(fn ($notice) => [
                'id' => $notice->id,
                'type' => $notice->data['type'] ?? 'info',
                'title' => $notice->data['title'] ?? 'Notification',
                'body' => $notice->data['body'] ?? '',
                'url' => $notice->data['url'] ?? '#',
                'time_raw' => $notice->created_at,
                'ago' => $notice->created_at->diffForHumans(),
                'unread' => $notice->read_at === null,
                'unique_id' => 'db_'.$notice->id,
            ]);

        $items = $notices->concat($this->dynamicItems($user))->map(function ($item) {
            $item['priority'] = match ($item['type']) {
                'out' => 3,
                'low', 'pending' => 2,
                default => 1,
            };
            $item['priority_label'] = match ($item['priority']) {
                3 => 'Urgent', 2 => 'Action needed', default => 'Update',
            };

            return $item;
        })->sort(function ($a, $b) {
            return ((int) $b['unread'] <=> (int) $a['unread'])
                ?: ($b['time_raw']->getTimestampMs() <=> $a['time_raw']->getTimestampMs())
                ?: ($b['priority'] <=> $a['priority'])
                ?: strcmp($a['unique_id'], $b['unique_id']);
        })->take(20)->values();

        $unread = $items->where('unread', true)->count();
        $items = $items->map(function ($item) {
            $item['timestamp'] = $item['time_raw']->copy()->utc()->toIso8601String();
            unset($item['time_raw']);

            return $item;
        });

        return [
            'unread' => $unread,
            'items' => $items,
            'is_admin' => $user->hasRole('admin'),
            'requests_url' => route('stock-requests.index'),
            'low_stock_url' => $user->hasRole('admin') ? route('low-stock.index') : null,
        ];
    }

    private function dynamicItems(User $user, bool $allExpenses = false): Collection
    {
        $admin = $user->hasRole('admin');
        $items = collect();

        if ($admin) {
            $items = Product::where('is_active', true)
                ->whereColumn('p_quantity', '<=', 'reorder_level')
                ->get(['id', 'p_name', 'p_quantity', 'reorder_level', 'updated_at', 'created_at'])
                ->map(function ($product) {
                    $time = $product->updated_at ?? $product->created_at;

                    return [
                        'id' => $product->id,
                        'type' => $product->p_quantity <= 0 ? 'out' : 'low',
                        'title' => $product->p_quantity <= 0 ? 'Out of stock' : 'Low Stock Alert',
                        'body' => "{$product->p_name} only has {$product->p_quantity} pieces left.",
                        'url' => route('low-stock.index'),
                        'time_raw' => $time,
                        'ago' => $time->diffForHumans(),
                        'unread' => true,
                        'unique_id' => 'low_'.$product->id,
                        'version' => hash('sha256', implode('|', [
                            $product->id, $time->format('Y-m-d H:i:s.u'),
                            $product->p_quantity, $product->reorder_level,
                        ])),
                    ];
                });
        }

        $query = StockRequest::with('product:id,p_name');
        if ($admin) {
            $query->where('status', StockRequest::PENDING);
        } else {
            $query->where('requested_by', $user->id)
                ->whereIn('status', [StockRequest::APPROVED, StockRequest::REJECTED])
                ->orderByRaw('CASE WHEN requester_read_at IS NULL THEN 0 ELSE 1 END')
                ->orderByRaw('COALESCE(reviewed_at, created_at) DESC')->limit(20);
        }
        $requests = $query->get()->map(function ($request) use ($admin) {
            $time = $admin ? $request->created_at : ($request->reviewed_at ?? $request->created_at);
            $kind = $request->is_new_product ? 'Product Request ' : 'Stock Request ';

            return [
                'id' => $request->id,
                'type' => $admin ? 'pending' : $request->status,
                'title' => $kind.ucfirst($request->status),
                'body' => 'Requested '.sprintf('%+d', $request->quantity_change).' for '.($request->product?->p_name ?? 'a product'),
                'url' => route('stock-requests.index'),
                'time_raw' => $time,
                'ago' => $time->diffForHumans(),
                'unread' => $admin || $request->requester_read_at === null,
                'unique_id' => 'req_'.$request->id,
                'version' => hash('sha256', implode('|', [
                    $request->id, $request->status,
                    $request->updated_at?->format('Y-m-d H:i:s.u'), $request->quantity_change,
                ])),
            ];
        });
        $items = $items->concat($requests)->values();

        $expenseQuery = ExpenseRequest::with('requester');
        if ($admin) {
            $expenseQuery->where('status', 'pending');
        } else {
            $expenseQuery->where('requested_by', $user->id)
                ->whereIn('status', ['approved', 'rejected']);
        }
        // Normal polling needs only the newest 20 unread-first expense events.
        // Explicit mark-all and read verification still see the full eligible set.
        if (! $allExpenses) {
            $key = DB::connection()->getDriverName() === 'mysql'
                ? "CONCAT('expense_', expense_requests.id)"
                : "('expense_' || expense_requests.id)";
            $expenseQuery->leftJoin('notification_reads as expense_reads', function ($join) use ($user, $key) {
                $join->on('expense_reads.notification_key', '=', DB::raw($key))
                    ->where('expense_reads.user_id', '=', $user->id);
            })->select('expense_requests.*')
                ->orderByRaw('CASE WHEN expense_reads.read_at IS NULL OR expense_reads.read_at < expense_requests.updated_at THEN 0 ELSE 1 END')
                ->orderByDesc($admin ? 'expense_requests.created_at' : 'expense_requests.reviewed_at')
                ->orderByDesc('expense_requests.id')->limit(20);
        }
        $expenses = $expenseQuery->get()->map(function ($row) use ($admin) {
            $time = $admin ? $row->created_at : ($row->reviewed_at ?? $row->created_at);
            return [
                'id' => $row->id,
                'type' => $row->status,
                'title' => $admin ? 'Expense approval needed' : 'Expense request '.ucfirst($row->status),
                'body' => ($admin ? ($row->requester?->name ?? 'Staff').': ' : '')
                    .'₱'.number_format($row->amount, 2).' – '.$row->description
                    .($row->review_note ? '. Note: '.$row->review_note : ''),
                'url' => route($admin ? 'admin.expense-approvals.index' : 'expense-requests.index'),
                'time_raw' => $time,
                'ago' => $time->diffForHumans(),
                'unread' => true,
                'unique_id' => 'expense_'.$row->id,
                'version' => hash('sha256', implode('|', [
                    $row->id, $row->status, $row->updated_at?->format('Y-m-d H:i:s.u'),
                ])),
            ];
        });
        $items = $items->concat($expenses)->values();

        if ($items->isNotEmpty()) {
            $reads = collect();
            foreach ($items->filter(fn ($item) => $admin || str_starts_with($item['unique_id'], 'expense_'))->pluck('unique_id')->chunk(400) as $keys) {
                $reads = $reads->merge(DB::table('notification_reads')->where('user_id', $user->id)
                    ->whereIn('notification_key', $keys->all())->pluck('version', 'notification_key'));
            }
            $items = $items->map(function ($item) use ($reads, $admin) {
                if ($admin || str_starts_with($item['unique_id'], 'expense_')) {
                    $item['unread'] = $reads->get($item['unique_id']) !== $item['version'];
                }

                return $item;
            });
        }

        return $items;
    }

    public function markSeen(User $user, ?array $notificationIds = null, array $requestIds = [], array $dynamicReads = []): void
    {
        $notices = $user->unreadNotifications();
        if ($notificationIds !== null) {
            $notices->whereKey($notificationIds);
        }
        $notices->update(['read_at' => now()]);

        if ($requestIds && ! $user->hasRole('admin')) {
            StockRequest::where('requested_by', $user->id)->whereKey($requestIds)
                ->whereIn('status', [StockRequest::APPROVED, StockRequest::REJECTED])
                ->whereNull('requester_read_at')->toBase()->update(['requester_read_at' => now()]);
        }
        if ($dynamicReads) {
            $current = $this->dynamicItems($user, true)->filter(fn ($item) => $user->hasRole('admin') || str_starts_with($item['unique_id'], 'expense_'))->keyBy('unique_id');
            $items = collect($dynamicReads)->filter(function ($read) use ($current) {
                return isset($current[$read['unique_id']])
                    && hash_equals($current[$read['unique_id']]['version'], $read['version']);
            });
            $this->saveReads($user, $items);
        }
    }

    public function markAllRead(User $user): void
    {
        $cutoff = now();
        DB::transaction(function () use ($user, $cutoff) {
            $user->unreadNotifications()->where('created_at', '<=', $cutoff)->update(['read_at' => $cutoff]);
            if (! $user->hasRole('admin')) {
                StockRequest::where('requested_by', $user->id)
                    ->whereIn('status', [StockRequest::APPROVED, StockRequest::REJECTED])
                    ->whereNull('requester_read_at')
                    ->whereRaw('COALESCE(reviewed_at, created_at) <= ?', [$cutoff])
                    ->toBase()->update(['requester_read_at' => $cutoff]);
            }
            $items = $this->dynamicItems($user, true)->filter(fn ($item) => $item['time_raw']->lte($cutoff)
                && ($user->hasRole('admin') || str_starts_with($item['unique_id'], 'expense_')));
            $this->saveReads($user, $items);
        });
    }

    private function saveReads(User $user, Collection $items): void
    {
        $rows = $items->map(fn ($item) => [
            'user_id' => $user->id,
            'notification_key' => $item['unique_id'],
            'version' => $item['version'],
            'read_at' => now(),
        ])->unique('notification_key')->values();
        foreach ($rows->chunk(200) as $chunk) {
            DB::table('notification_reads')->upsert($chunk->all(), ['user_id', 'notification_key'], ['version', 'read_at']);
        }
    }
}


