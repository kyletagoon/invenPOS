<?php

namespace App\Services;

use App\Models\DamagedItem;
use App\Models\Expense;
use App\Models\Sale;
use App\Models\SaleItem;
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
        return $this->summaryForUsers([$user->id], $from, $to)[$user->id];
    }

    /**
     * Numbers for many people in a handful of queries (instead of a set of queries per person).
     *
     * @return array<int, array> keyed by user id
     */
    public function summaryForUsers(iterable $ids, Carbon $from, Carbon $to): array
    {
        $ids   = collect($ids)->unique()->values()->all();
        $range = [$from, $to];

        $sales = Sale::whereIn('user_id', $ids)
            ->where('status', Sale::STATUS_COMPLETED)
            ->whereBetween('created_at', $range)
            ->toBase()
            ->selectRaw('user_id, COUNT(*) as n, COALESCE(SUM(total), 0) as total')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $pieces = SaleItem::join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereIn('sales.user_id', $ids)
            ->where('sales.status', Sale::STATUS_COMPLETED)
            ->whereBetween('sales.created_at', $range)
            ->toBase()
            ->selectRaw('sales.user_id as uid, COALESCE(SUM(sale_items.quantity), 0) as q')
            ->groupBy('sales.user_id')
            ->pluck('q', 'uid');

        $requests = StockRequest::whereIn('requested_by', $ids)
            ->whereBetween('created_at', $range)
            ->toBase()
            ->selectRaw('requested_by as uid, COUNT(*) as n')
            ->groupBy('requested_by')
            ->pluck('n', 'uid');

        $damaged = DamagedItem::whereIn('user_id', $ids)
            ->whereBetween('created_at', $range)
            ->toBase()
            ->selectRaw('user_id as uid, COUNT(*) as n')
            ->groupBy('user_id')
            ->pluck('n', 'uid');

        $voids = VoidLog::whereIn('user_id', $ids)
            ->whereBetween('created_at', $range)
            ->toBase()
            ->selectRaw('user_id as uid, COUNT(*) as n')
            ->groupBy('user_id')
            ->pluck('n', 'uid');

        $out = [];
        foreach ($ids as $id) {
            $s = $sales->get($id);
            $out[$id] = [
                'sales_count'    => (int) ($s->n ?? 0),
                'sales_total'    => (float) ($s->total ?? 0),
                'pieces_sold'    => (int) ($pieces[$id] ?? 0),
                'stock_requests' => (int) ($requests[$id] ?? 0),
                'damaged'        => (int) ($damaged[$id] ?? 0),
                'voids'          => (int) ($voids[$id] ?? 0),
            ];
        }

        return $out;
    }

    /** Everything this person did in the range, newest first. */
    public function feed(User $user, Carbon $from, Carbon $to): Collection
    {
        return $this->events([$user->id], $from, $to)
            ->sortByDesc('time')
            ->take(300)
            ->values();
    }

    /** The latest actions of a whole team, newest first, with the person's name in 'who'. */
    public function teamFeed(Collection $users, Carbon $from, Carbon $to, int $limit = 10): Collection
    {
        $names = $users->pluck('name', 'id');

        return $this->events($users->pluck('id')->all(), $from, $to, $limit)
            ->map(fn (array $e) => $e + ['who' => $names[$e['user_id']] ?? ''])
            ->sortByDesc('time')
            ->take($limit)
            ->values();
    }

    /**
     * One query per kind of event for all the given people.
     * With a limit, each kind only loads its newest rows (enough for a "latest N" list).
     */
    private function events(array $ids, Carbon $from, Carbon $to, ?int $limit = null): Collection
    {
        $range  = [$from, $to];
        $events = collect();
        $cap    = fn ($q) => $limit ? $q->latest('created_at')->limit($limit) : $q;

        $sales = $cap(
            Sale::whereIn('user_id', $ids)->whereBetween('created_at', $range)->withSum('items', 'quantity')
        )->get();
        foreach ($sales as $s) {
            $voided = $s->status === Sale::STATUS_VOIDED;
            $events->push([
                'user_id' => $s->user_id,
                'time'    => $s->created_at,
                'type'    => $voided ? 'void' : 'sale',
                'title'   => ($voided ? 'Voided sale ' : 'Sold ') . $s->receipt_no,
                'detail'  => (int) $s->items_sum_quantity . ' ' . ((int) $s->items_sum_quantity === 1 ? 'pc' : 'pcs'),
                'amount'  => (float) $s->total,
            ]);
        }

        $voids = $cap(VoidLog::whereIn('user_id', $ids)->whereBetween('created_at', $range))->get();
        foreach ($voids as $v) {
            $events->push([
                'user_id' => $v->user_id,
                'time'    => $v->created_at,
                'type'    => 'void',
                'title'   => 'Removed item at POS: ' . $v->p_name,
                'detail'  => $v->quantity . ' ' . ((int) $v->quantity === 1 ? 'pc' : 'pcs') . ($v->reason ? ' - ' . $v->reason : ''),
                'amount'  => (float) $v->amount,
            ]);
        }

        $requests = $cap(
            StockRequest::with('product')->whereIn('requested_by', $ids)->whereBetween('created_at', $range)
        )->get();
        foreach ($requests as $r) {
            $events->push([
                'user_id' => $r->requested_by,
                'time'    => $r->created_at,
                'type'    => 'stock',
                'title'   => 'Requested ' . sprintf('%+d', $r->quantity_change) . ' stock for ' . ($r->product?->p_name ?? 'a product'),
                'detail'  => 'Status: ' . ucfirst($r->status),
                'amount'  => null,
            ]);
        }

        // Direct stock changes (admins, or approvals made by this admin). Sales are listed above.
        $movements = $cap(
            StockMovement::with('product')
                ->whereIn('user_id', $ids)
                ->where('movement_type', '!=', 'sale')
                ->whereBetween('created_at', $range)
        )->get();
        foreach ($movements as $m) {
            $events->push([
                'user_id' => $m->user_id,
                'time'    => $m->created_at,
                'type'    => 'stock',
                'title'   => 'Changed stock ' . sprintf('%+d', $m->quantity_change) . ' for ' . ($m->product?->p_name ?? 'a product'),
                'detail'  => $m->reference ?: ucfirst($m->movement_type),
                'amount'  => null,
            ]);
        }

        $damaged = $cap(
            DamagedItem::with('product')->whereIn('user_id', $ids)->whereBetween('created_at', $range)
        )->get();
        foreach ($damaged as $d) {
            $events->push([
                'user_id' => $d->user_id,
                'time'    => $d->created_at,
                'type'    => 'damaged',
                'title'   => 'Recorded damaged: ' . ($d->product?->p_name ?? 'a product'),
                'detail'  => $d->quantity . ' ' . ((int) $d->quantity === 1 ? 'pc' : 'pcs') . ($d->reason ? ' - ' . $d->reason : ''),
                'amount'  => null,
            ]);
        }

        $expenses = $cap(Expense::whereIn('user_id', $ids)->whereBetween('created_at', $range))->get();
        foreach ($expenses as $e) {
            $events->push([
                'user_id' => $e->user_id,
                'time'    => $e->created_at,
                'type'    => 'expense',
                'title'   => 'Recorded expense: ' . $e->description,
                'detail'  => $e->expense_category ?: '',
                'amount'  => (float) $e->amount,
            ]);
        }

        return $events;
    }
}