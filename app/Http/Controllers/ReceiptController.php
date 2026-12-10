<?php

namespace App\Http\Controllers;

use App\Models\Exchange;
use App\Models\Sale;
use App\Models\User;
use App\Support\ReceiptPayment;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReceiptController extends Controller
{
    public function index(Request $request): View
    {
        // Keep old saved Mixed filter links working with the new arrangement field.
        if ($request->input('payment') === 'mixed') {
            $request->merge(['payment' => 'all', 'arrangement' => 'split']);
        }
        [$paymentFilters, $archivedPaymentFilters] = ReceiptPayment::filterOptions();
        $request->validate([
            'q' => ['nullable', 'string', 'max:50'],
            'tab' => ['nullable', 'in:current,archive'],
            'payment' => ['nullable', Rule::in(array_keys($paymentFilters + $archivedPaymentFilters))],
            'arrangement' => ['nullable', 'in:all,single,split'],
            'period' => ['nullable', 'string'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'user_id' => ['nullable', 'exists:users,id'],
            'status' => ['nullable', 'in:completed,voided'], // ONLY these two
        ]);

        /** @var User $me */
        $me = Auth::user();
        $isAdmin = $me->hasRole('admin');
        abort_if(! $isAdmin && $request->query('tab') === 'archive', 403);
        $archived = $isAdmin && ($request->query('tab') === 'archive' || $request->input('status') === 'voided');

        $q = strtoupper(trim((string) $request->input('q', '')));
        if ($q !== '' && ctype_digit($q)) {
            $q = 'R-'.str_pad($q, 6, '0', STR_PAD_LEFT);
        }
        $exactLookup = ! $isAdmin && preg_match('/\AR-(?:\d{6,}|\d{8}-(?:C|E|M|CARD|BANK|O|N)-\d{4,})\z/', $q) === 1;

        [$period, $from, $to] = ReportPeriod::resolve($request);

        $query = Sale::with('cashier', 'payments')->whereIn('status', ['completed', 'voided'])->withSum('items', 'quantity');

        if ($isAdmin) {
            $query->where('status', $archived ? Sale::STATUS_VOIDED : Sale::STATUS_COMPLETED);
            if ($request->filled('user_id')) {
                $query->where('user_id', $request->input('user_id'));
            }
        } elseif (! $exactLookup) {
            $query->where('user_id', $me->id);
        }

        if (! $exactLookup) {
            $query->whereBetween('created_at', [$from, $to]);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($q !== '') {
            $exactLookup
                ? $query->where('receipt_no', $q)
                : $query->where('receipt_no', 'like', '%'.$q.'%');
        }

        ReceiptPayment::filter($query, (string) ($request->input('payment') ?: 'all'), (string) ($request->input('arrangement') ?: 'all'));

        $totals = [
            'count' => (clone $query)->where('status', Sale::STATUS_COMPLETED)->count(),
            'sum' => (float) (clone $query)->where('status', Sale::STATUS_COMPLETED)->sum('total'),
        ];

        if ($archived) {
            $totals = ['count' => (clone $query)->count(), 'sum' => (float) (clone $query)->sum('total')];
        }

        $sales = $query->orderByDesc('created_at')->paginate(25)->withQueryString();

        $exchangeIds = Exchange::whereIn('sale_id', $sales->pluck('id'))->pluck('sale_id')->all();

        return view('receipts.index', [
            'paymentFilters' => $paymentFilters,
            'archivedPaymentFilters' => $archivedPaymentFilters,
            'archived' => $archived,
            'period' => $period,
            'sales' => $sales,
            'totals' => $totals,
            'exchangeIds' => $exchangeIds,
            'isAdmin' => $isAdmin,
            'exactLookup' => $exactLookup,
            'people' => $isAdmin ? User::orderBy('name')->get(['id', 'name']) : collect(),
            'from' => $from,
            'to' => $to,
        ]);
    }
}
