<?php

namespace App\Http\Controllers;

use App\Models\Exchange;
use App\Models\Sale;
use App\Models\User;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ReceiptController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:50'],
            'period' => ['nullable', 'string'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'user_id' => ['nullable', 'exists:users,id'],
            'status' => ['nullable', 'in:completed,voided'], // ONLY these two
        ]);

        /** @var User $me */
        $me = Auth::user();
        $isAdmin = $me->hasRole('admin');

        [$period, $from, $to] = ReportPeriod::resolve($request);

        $query = Sale::with('cashier')->whereIn('status', ['completed', 'voided'])->withSum('items', 'quantity');

        if ($isAdmin) {
            if ($request->filled('user_id')) {
                $query->where('user_id', $request->input('user_id'));
            }
        } else {
            $query->where('user_id', $me->id);
        }

        $query->whereBetween('created_at', [$from, $to]);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $q = strtoupper(trim((string) $request->input('q', '')));
        if ($q !== '') {
            if (ctype_digit($q)) {
                $q = 'R-'.str_pad($q, 6, '0', STR_PAD_LEFT);
            }
            $query->where('receipt_no', 'like', '%'.$q.'%');
        }

        $totals = [
            'count' => (clone $query)->where('status', Sale::STATUS_COMPLETED)->count(),
            'sum' => (float) (clone $query)->where('status', Sale::STATUS_COMPLETED)->sum('total'),
        ];

        $sales = $query->orderByDesc('created_at')->paginate(25)->withQueryString();

        $exchangeIds = Exchange::whereIn('sale_id', $sales->pluck('id'))->pluck('sale_id')->all();

        return view('receipts.index', [
            'period' => $period,
            'sales' => $sales,
            'totals' => $totals,
            'exchangeIds' => $exchangeIds,
            'isAdmin' => $isAdmin,
            'people' => $isAdmin ? User::orderBy('name')->get(['id', 'name']) : collect(),
            'from' => $from,
            'to' => $to,
        ]);
    }
}
