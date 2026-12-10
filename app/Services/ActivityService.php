<?php

namespace App\Services;

use App\Models\DamagedItem;
use App\Models\Exchange;
use App\Models\Expense;
use App\Models\Remittance;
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
            'sales_count' => collect($summaries)->sum('sales_count'),
            'sales_total' => collect($summaries)->sum('sales_total'),
            'pieces_sold' => collect($summaries)->sum('pieces_sold'),
            'stock_requests' => collect($summaries)->sum('stock_requests'),
            'damaged' => collect($summaries)->sum('damaged'),
            'voids' => collect($summaries)->sum('voids'),
        ];
    }

    public function summaryForUsers(iterable $ids, Carbon $from, Carbon $to): array
    {
        $ids = collect($ids)->unique()->values()->all();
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

        $voids = VoidLog::whereIn('user_id', $ids)->where('p_name', 'like', 'Sale %')
            ->whereBetween('created_at', $range)
            ->toBase()
            ->selectRaw('user_id as uid, COUNT(*) as n')
            ->groupBy('user_id')
            ->pluck('n', 'uid');

        $topups = Exchange::whereIn('user_id', $ids)->whereBetween('created_at', $range)->selectRaw('user_id, SUM(top_up_amount) as total')->groupBy('user_id')->pluck('total', 'user_id');

        $out = [];
        foreach ($ids as $id) {
            $s = $sales->get($id);
            $out[$id] = [
                'sales_count' => (int) ($s->n ?? 0),
                'sales_total' => (float) ($s->total ?? 0) + (float) ($topups[$id] ?? 0),
                'pieces_sold' => (int) ($pieces[$id] ?? 0),
                'stock_requests' => (int) ($requests[$id] ?? 0),
                'damaged' => (int) ($damaged[$id] ?? 0),
                'voids' => (int) ($voids[$id] ?? 0),
            ];
        }

        return $out;
    }

    public function feed(?User $user, Carbon $from, Carbon $to, ?int $limit = null, ?bool $viewerIsAdmin = null): Collection
    {
        $ids = $user ? [$user->id] : User::pluck('id')->all();

        $users = User::whereIn('id', $ids)->get()->keyBy('id');

        $feed = $this->events($ids, $from, $to, $limit, $viewerIsAdmin ?? ($user === null || $user->hasRole('admin')))
            ->map(fn (array $e) => $e + ['user_model' => $users->get($e['user_id'])])
            ->sortByDesc('time');

        return ($limit === null ? $feed : $feed->take($limit))->values();
    }

    public function teamFeed(Collection $users, Carbon $from, Carbon $to, int $limit = 10): Collection
    {
        $names = $users->pluck('name', 'id');

        return $this->events($users->pluck('id')->all(), $from, $to, $limit, true)
            ->map(fn (array $e) => $e + ['who' => $names[$e['user_id']] ?? ''])
            ->sortByDesc('time')
            ->take($limit)
            ->values();
    }

    private function events(array $ids, Carbon $from, Carbon $to, ?int $limit = null, bool $viewerIsAdmin = false): Collection
    {
        $range = [$from, $to];
        $events = collect();
        $cap = fn ($q, $time = 'created_at') => $limit ? $q->latest($time)->limit($limit) : $q;

        $sales = $cap(
            Sale::whereIn('user_id', $ids)->where('status', Sale::STATUS_COMPLETED)->whereBetween('created_at', $range)->with('items')
        )->get();

        foreach ($sales as $s) {
            $voided = $s->status === Sale::STATUS_VOIDED;

            $itemsList = $s->items->map(function ($item) {
                return $item->p_name.' x'.$item->quantity;
            })->implode(', ');

            $events->push([
                'user_id' => $s->user_id,
                'time' => $s->created_at,
                'type' => $voided ? 'void' : 'sale',
                'title' => ($voided ? 'Voided Sale: ' : 'Sold: ').$s->receipt_no,
                'detail' => $itemsList,
                'amount' => (float) $s->total,
                'url' => route('pos.receipt', ['sale' => $s->id]),
            ]);
        }

        // EXCHANGES
        $exchanges = $cap(
            Exchange::with(['sale', 'user', 'items.saleItem', 'items.product', 'givenMovements.product', 'replacements', 'payments'])->whereIn('user_id', $ids)->whereBetween('created_at', $range)
        )->get();
        foreach ($exchanges as $ex) {
            $returned = $ex->items;
            $given = $ex->replacementDetails();

            $detail = '';

            // FIXED: Using ?-> to prevent crashing if a product was deleted
            if ($returned->count()) {
                $detail .= 'Returned: '.$returned->map(fn ($i) => "{$i->quantity}x ".($i->saleItem?->p_name ?? $i->product?->p_name ?? 'Item'))->implode(', ');
            }
            if ($given->count()) {
                if ($detail) {
                    $detail .= ' | ';
                }
                $detail .= 'Given: '.($ex->replacements->isNotEmpty() ? $ex->replacements->map(fn ($i) => $i->quantity.'x '.$i->product_name.' @ '.$i->unit_price)->implode(', ') : $given->map(fn ($i) => abs($i->quantity_change).'x '.($i->product?->p_name ?? 'Item'))->implode(', '));
            }

            if ($ex->return_credit !== null) {
                $detail .= ' | Return credit: '.number_format((float) $ex->return_credit, 2).' | Replacement value: '.number_format((float) $ex->replacement_total, 2).' | Top-up: '.number_format((float) $ex->top_up_amount, 2);
            }
            foreach ($ex->payments as $payment) {
                $detail .= ' | '.$payment->m_payment.': '.$payment->amount.($payment->reference_no ? ' / '.$payment->reference_no : '');
            }

            $events->push([
                'user_id' => $ex->user_id,
                'time' => $ex->created_at,
                'type' => 'exchange',
                'title' => 'Exchanged items from '.($ex->sale?->receipt_no ?? 'a sale'),
                'detail' => $detail,
                'remarks' => $ex->reason,
                'amount' => (float) $ex->top_up_amount,
                'url' => route('exchange.memo', $ex->id),
            ]);
        }

        $voids = $cap(VoidLog::whereIn('user_id', $ids)->where('p_name', 'like', 'Sale %')->whereBetween('created_at', $range))->get();
        $voidSaleIds = Sale::whereIn('receipt_no', $voids->map(fn ($v) => substr($v->p_name, 5)))->pluck('id', 'receipt_no');
        foreach ($voids as $v) {
            $events->push([
                'user_id' => $v->user_id,
                'time' => $v->created_at,
                'type' => 'void',
                'title' => 'Voided sale: '.substr($v->p_name, 5),
                'detail' => $v->quantity.' '.((int) $v->quantity === 1 ? 'pc' : 'pcs').($v->reason ? ' - '.$v->reason : ''),
                'amount' => (float) $v->amount,
                'url' => isset($voidSaleIds[substr($v->p_name, 5)]) ? route('pos.receipt', $voidSaleIds[substr($v->p_name, 5)]) : null,
            ]);
        }

        $requests = $cap(
            StockRequest::with('product')->whereIn('requested_by', $ids)->whereBetween('created_at', $range)
        )->get();
        foreach ($requests as $r) {
            $events->push([
                'user_id' => $r->requested_by,
                'time' => $r->created_at,
                'type' => 'stock',
                'title' => 'Requested '.sprintf('%+d', $r->quantity_change).' stock for '.($r->product?->p_name ?? 'a product'),
                'detail' => 'Status: '.ucfirst($r->status),
                'remarks' => implode(' | ', array_filter([filled($r->reason) ? 'Submission: '.$r->reason : null, filled($r->review_note) ? 'Review: '.$r->review_note : null])),
                'amount' => null,
                'url' => null,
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
            if ($m->reference) {
                $details[] = $m->reference;
            }
            if ($m->notes) {
                $details[] = $m->notes;
            }
            $detailString = implode(' - ', $details) ?: ucfirst($m->movement_type);

            $events->push([
                'user_id' => $m->user_id,
                'time' => $m->created_at,
                'type' => 'stock',
                'title' => $actionText.' ('.sprintf('%+d', $m->quantity_change).') for '.($m->product?->p_name ?? 'a product'),
                'detail' => $detailString,
                'amount' => null,
                'url' => null,
            ]);
        }

        $damaged = $cap(
            DamagedItem::with('product')->whereIn('user_id', $ids)->whereBetween('created_at', $range)
        )->get();
        foreach ($damaged as $d) {
            $events->push([
                'user_id' => $d->user_id,
                'time' => $d->created_at,
                'type' => 'damaged',
                'title' => 'Recorded damaged: '.($d->product?->p_name ?? 'a product'),
                'remarks' => $d->notes,
                'detail' => $d->quantity.' '.((int) $d->quantity === 1 ? 'pc' : 'pcs').($d->reason ? ' - '.$d->reason : ''),
                'amount' => null,
                'url' => null,
            ]);
        }

        $expenseRequests = $cap(\App\Models\ExpenseRequest::whereIn('requested_by', $ids)->whereBetween('created_at', $range))->get();
        foreach ($expenseRequests as $r) {
            $events->push([
                'user_id' => $r->requested_by,
                'time' => $r->created_at,
                'type' => 'expense',
                'title' => 'Expense request submitted',
                'detail' => 'Requested ₱'.number_format($r->amount, 2).' (not a cash movement)',
                'remarks' => $r->description,
                'amount' => null,
                'url' => route($viewerIsAdmin ? 'admin.expense-approvals.index' : 'expense-requests.index'),
            ]);
        }
        $reviewedExpenses = $cap(\App\Models\ExpenseRequest::with('reviewer', 'requester')->where(fn ($q) => $q->whereIn('requested_by', $ids)->orWhereIn('reviewed_by', $ids))->whereBetween('reviewed_at', $range), 'reviewed_at')->get();
        foreach ($reviewedExpenses as $r) {
            $events->push([
                'user_id' => in_array($r->reviewed_by, $ids) ? $r->reviewed_by : $r->requested_by,
                'time' => $r->reviewed_at,
                'type' => 'expense',
                'title' => 'Expense request '.$r->status,
                'detail' => $r->description.' · Requested by '.($r->requester?->name ?? 'Staff').' · '.($r->status === 'cancelled' ? 'Cancelled by ' : 'Reviewed by ').($r->reviewer?->name ?? 'Admin'),
                'remarks' => $r->review_note,
                'amount' => null,
                'url' => route($viewerIsAdmin ? 'admin.expense-approvals.index' : 'expense-requests.index'),
            ]);
        }

        $expenses = $cap(Expense::whereIn('user_id', $ids)->whereBetween('created_at', $range))->get();
        foreach ($expenses as $e) {
            $events->push([
                'user_id' => $e->user_id,
                'time' => $e->created_at,
                'type' => 'expense',
                'title' => 'Recorded expense: '.$e->description,
                'detail' => ($e->expense_category ?: 'Other').' · Cash deduction'.($e->voided_at ? ' (voided)' : ''),
                'amount' => (float) $e->amount,
                'url' => null,
            ]);
        }

        $voidedExpenses = $cap(Expense::where(fn ($q) => $q->whereIn('user_id', $ids)->orWhereIn('voided_by', $ids))
            ->whereBetween('voided_at', $range), 'voided_at')->get();
        foreach ($voidedExpenses as $e) {
            $events->push([
                'user_id' => in_array($e->voided_by, $ids) ? $e->voided_by : $e->user_id,
                'time' => $e->voided_at,
                'type' => 'expense',
                'title' => 'Expense voided: '.$e->description,
                'detail' => 'Cash correction for '.$e->expense_date->toDateString().' · Voided by '.($e->voided_by_name ?? 'Admin'),
                'remarks' => $e->void_reason,
                'amount' => null,
                'url' => null,
            ]);
        }

        $remittances = $cap(Remittance::whereIn('user_id', $ids)->whereBetween('remitted_at', $range), 'remitted_at')->get();
        foreach ($remittances as $remittance) {
            $events->push([
                'user_id' => $remittance->user_id,
                'time' => $remittance->remitted_at,
                'type' => 'remittance',
                'title' => 'Remitted cash',
                'detail' => $remittance->note ?? '',
                'amount' => (float) $remittance->amount,
                'url' => null,
            ]);
        }

        return $events;
    }
}


