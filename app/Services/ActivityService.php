<?php

namespace App\Services;

use App\Models\DamagedItem;
use App\Models\Expense;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\StockRequest;
use App\Models\User;
use App\Models\VoidLog;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ActivityService
{
    public function summary(User $user, Carbon $from, Carbon $to): array
    {
        $sales = Sale::where('user_id', $user->id)
            ->where('status', Sale::STATUS_COMPLETED)
            ->whereBetween('created_at', [$from, $to]);

        return [
            'sales_count' => (clone $sales)->count(),
            'sales_total' => (float) (clone $sales)->sum('total'),
            'pieces_sold' => (int) (clone $sales)->withSum('items', 'quantity')->get()->sum('items_sum_quantity'),
            'stock_requests' => StockRequest::where('requested_by', $user->id)->whereBetween('created_at', [$from, $to])->count(),
            'damaged' => DamagedItem::where('user_id', $user->id)->whereBetween('created_at', [$from, $to])->count(),
            'voids' => VoidLog::where('user_id', $user->id)->whereBetween('created_at', [$from, $to])->count(),
        ];
    }

    /** Everything this person did in the range, newest first. */
    public function feed(User $user, Carbon $from, Carbon $to): Collection
    {
        $events = collect();

        $sales = Sale::where('user_id', $user->id)
            ->whereBetween('created_at', [$from, $to])
            ->withSum('items', 'quantity')
            ->get();
        foreach ($sales as $s) {
            $voided = $s->status === Sale::STATUS_VOIDED;
            $events->push([
                'time'   => $s->created_at,
                'type'   => $voided ? 'void' : 'sale',
                'title'  => ($voided ? 'Voided sale ' : 'Sold ') . $s->receipt_no,
                'detail' => (int) $s->items_sum_quantity . ' ' . ((int) $s->items_sum_quantity === 1 ? 'pc' : 'pcs'),
                'amount' => (float) $s->total,
            ]);
        }

        foreach (VoidLog::where('user_id', $user->id)->whereBetween('created_at', [$from, $to])->get() as $v) {
            $events->push([
                'time'   => $v->created_at,
                'type'   => 'void',
                'title'  => 'Removed item at POS: ' . $v->p_name,
                'detail' => $v->quantity . ' ' . ((int) $v->quantity === 1 ? 'pc' : 'pcs') . ($v->reason ? ' - ' . $v->reason : ''),
                'amount' => (float) $v->amount,
            ]);
        }

        $requests = StockRequest::with('product')
            ->where('requested_by', $user->id)
            ->whereBetween('created_at', [$from, $to])->get();
        foreach ($requests as $r) {
            $events->push([
                'time'   => $r->created_at,
                'type'   => 'stock',
                'title'  => 'Requested ' . sprintf('%+d', $r->quantity_change) . ' stock for ' . ($r->product?->p_name ?? 'a product'),
                'detail' => 'Status: ' . ucfirst($r->status),
                'amount' => null,
            ]);
        }

        // Direct stock changes (admins, or approvals made by this admin). Sales are listed above.
        $movements = StockMovement::with('product')
            ->where('user_id', $user->id)
            ->where('movement_type', '!=', 'sale')
            ->whereBetween('created_at', [$from, $to])->get();
        foreach ($movements as $m) {
            $events->push([
                'time'   => $m->created_at,
                'type'   => 'stock',
                'title'  => 'Changed stock ' . sprintf('%+d', $m->quantity_change) . ' for ' . ($m->product?->p_name ?? 'a product'),
                'detail' => $m->reference ?: ucfirst($m->movement_type),
                'amount' => null,
            ]);
        }

        foreach (DamagedItem::with('product')->where('user_id', $user->id)->whereBetween('created_at', [$from, $to])->get() as $d) {
            $events->push([
                'time'   => $d->created_at,
                'type'   => 'damaged',
                'title'  => 'Recorded damaged: ' . ($d->product?->p_name ?? 'a product'),
                'detail' => $d->quantity . ' ' . ((int) $d->quantity === 1 ? 'pc' : 'pcs') . ($d->reason ? ' - ' . $d->reason : ''),
                'amount' => null,
            ]);
        }

        foreach (Expense::where('user_id', $user->id)->whereBetween('created_at', [$from, $to])->get() as $e) {
            $events->push([
                'time'   => $e->created_at,
                'type'   => 'expense',
                'title'  => 'Recorded expense: ' . $e->description,
                'detail' => $e->expense_category ?: '',
                'amount' => (float) $e->amount,
            ]);
        }

        return $events->sortByDesc('time')->take(300)->values();
    }
}