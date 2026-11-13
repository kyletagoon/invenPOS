<?php

namespace App\Services;

use App\Models\DamagedItem;
use App\Models\Exchange;
use App\Models\ExchangeItem;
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
    public function summary(?User $user, Carbon $from, Carbon $to): array
    {
        if ($user) {
            return $this->summaryForUsers([$user->id], $from, $to)[$user->id];
        }

        $ids = User::pluck('id')->all();
        $summaries = $this->summaryForUsers($ids, $from, $to);

        return [
            'sales_count'    => collect($summaries)->sum('sales_count'),
            'sales_total'    => collect($summaries)->sum('sales_total'),
            'pieces_sold'    => collect($summaries)->sum('pieces_sold'),
            'stock_requests' => collect($summaries)->sum('stock_requests'),
            'damaged'        => collect($summaries)->sum('damaged'),
            'voids'          => collect($summaries)->sum('voids'),
        ];
    }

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

    public function feed(?User $user, Carbon $from, Carbon $to): Collection
    {
        $ids = $user ? [$user->id] : User::pluck('id')->all();
        
        $users = User::whereIn('id', $ids)->get()->keyBy('id');

        return $this->events($ids, $from, $to)
            ->map(fn (array $e) => $e + ['user_model' => $users->get($e['user_id'])])
            ->sortByDesc('time')
            ->take(300)
            ->values();
    }

    public function teamFeed(Collection $users, Carbon $from, Carbon $to, int $limit = 10): Collection
    {
        $names = $users->pluck('name', 'id');

        return $this->events($users->pluck('id')->all(), $from, $to, $limit)
            ->map(fn (array $e) => $e + ['who' => $names[$e['user_id']] ?? ''])
            ->sortByDesc('time')
            ->take($limit)
            ->values();
    }

    private function events(array $ids, Carbon $from, Carbon $to, ?int $limit = null): Collection
    {
        $range  = [$from, $to];
        $events = collect();
        $cap    = fn ($q) => $limit ? $q->latest('created_at')->limit($limit) : $q;

        $sales = $cap(
            Sale::whereIn('user_id', $ids)->whereBetween('created_at', $range)->with(['items.product'])
        )->get();
        
        foreach ($sales as $s) {
            $voided = $s->status === Sale::STATUS_VOIDED;
            
            $itemsList = $s->items->map(function($item) {
                return ($item->product?->p_name ?? 'Unknown Item') . ' x' . $item->quantity;
            })->implode(', ');

            $events->push([
                'user_id' => $s->user_id,
                'time'    => $s->created_at,
                'type'    => $voided ? 'void' : 'sale',
                'title'   => ($voided ? 'Voided Sale: ' : 'Sold: ') . $s->receipt_no,
                'detail'  => $itemsList,
                'amount'  => (float) $s->total,
                'url'     => route('pos.receipt', ['sale' => $s->id]), 
            ]);
        }

        // EXCHANGES
        $exchanges = $cap(
            Exchange::with(['sale', 'user'])->whereIn('user_id', $ids)->whereBetween('created_at', $range)
        )->get();
        foreach ($exchanges as $ex) {
            $returned = ExchangeItem::with('product')->where('exchange_id', $ex->id)->get();
            $given = StockMovement::with('product')
                ->where('reference', $ex->sale?->receipt_no)
                ->where('movement_type', 'adjustment')
                ->where('notes', 'Exchange New Item Given')
                ->where('created_at', '>=', $ex->created_at->subSeconds(5))
                ->get();

            $detail = "";
            
            // FIXED: Using ?-> to prevent crashing if a product was deleted
            if($returned->count()) {
                $detail .= "Returned: " . $returned->map(fn($i) => "{$i->quantity}x " . ($i->product?->p_name ?? 'Item'))->implode(', ');
            }
            if($given->count()) {
                if($detail) $detail .= " | ";
                $detail .= "Given: " . $given->map(fn($i) => abs($i->quantity_change) . "x " . ($i->product?->p_name ?? 'Item'))->implode(', ');
            }

            $events->push([
                'user_id' => $ex->user_id,
                'time'    => $ex->created_at,
                'type'    => 'exchange',
                'title'   => 'Exchanged items from ' . ($ex->sale?->receipt_no ?? 'a sale'),
                'detail'  => $detail ?: 'Same price exchange',
                'amount'  => null,
                'url'     => route('exchange.memo', $ex->id),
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
                'url'     => null,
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
                'url'     => null,
            ]);
        }

        $movements = $cap(
            StockMovement::with('product')
                ->whereIn('user_id', $ids)
                ->where('movement_type', '!=', 'sale')
                ->whereBetween('created_at', $range)
        )->get();
        foreach ($movements as $m) {
            $actionText = $m->quantity_change > 0 ? 'Added stock' : 'Removed stock';
            $details = [];
            if ($m->reference) $details[] = $m->reference;
            if ($m->notes) $details[] = $m->notes;
            $detailString = implode(' - ', $details) ?: ucfirst($m->movement_type);

            $events->push([
                'user_id' => $m->user_id,
                'time'    => $m->created_at,
                'type'    => 'stock',
                'title'   => $actionText . ' (' . sprintf('%+d', $m->quantity_change) . ') for ' . ($m->product?->p_name ?? 'a product'),
                'detail'  => $detailString,
                'amount'  => null,
                'url'     => null,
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
                'url'     => null,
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
                'url'     => null,
            ]);
        }

        return $events;
    }
}