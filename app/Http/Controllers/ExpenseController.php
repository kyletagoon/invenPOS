<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\User;
use App\Services\CashService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    public const CATEGORIES = [
        'Salary', 'Food / Snack', 'Cashout', 'Rent', 'Electricity', 'Water',
        'Supplies', 'Transport', 'Other',
    ];

    public function index(Request $request, CashService $cash): View
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        $from = $request->filled('from') ? Carbon::parse($request->input('from')) : now()->startOfMonth();
        $to   = $request->filled('to') ? Carbon::parse($request->input('to')) : now();

        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        $range = [$from->toDateString(), $to->toDateString()];

        return view('expenses.index', [
            'from'       => $from,
            'to'         => $to,
            'expenses'   => Expense::with('user', 'beneficiary', 'expenseRequest.reviewer')->whereBetween('expense_date', $range)
                                ->orderByDesc('expense_date')->orderByDesc('id')->paginate(15)->withQueryString(),
            'total'      => (float) Expense::active()->whereBetween('expense_date', $range)->sum('amount'),
            'today'      => (float) Expense::active()->where('expense_date', now()->toDateString())->sum('amount'),
            'cashOnHand' => max(0, $cash->figures(today())['on_hand']),
            'categories' => self::CATEGORIES,
            'people'     => User::with('roles')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, CashService $cash): RedirectResponse
    {
        $data = $request->validate([
            'expense_date'     => ['required', 'date', 'before_or_equal:today'],
            'expense_category' => ['nullable', Rule::in(self::CATEGORIES)],
            'beneficiary_id'   => ['nullable', 'exists:users,id'],
            'description'      => ['required', 'string', 'max:255'],
            'amount'           => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:10000000'],
        ]);

        DB::transaction(function () use ($data, $cash) {
            // Serialize cash release with remittances and staff expense approvals.
            DB::table('cash_drawer_locks')->where('id', 1)->update(['id' => 1]);
            $today = today();
            $expenseDate = Carbon::parse($data['expense_date'])->startOfDay();
            $available = max(0, $cash->figures($today)['on_hand']);
            // Keep historical entry support, but never let backdating bypass cash checks.
            if (! $expenseDate->isSameDay($today)) {
                $available = min($available, max(0, $cash->figures($expenseDate)['on_hand']));
            }
            if ((int) round((float) $data['amount'] * 100) > (int) round($available * 100)) {
                throw ValidationException::withMessages([
                    'amount' => 'Insufficient cash on hand. Available for this expense: ₱'.number_format($available, 2).'.',
                ]);
            }
            Expense::create($data + ['user_id' => Auth::id()]);
        }, 5);

        return redirect()->route('expenses.index')->with('status', 'Expense saved.');
    }

    public function void(Request $request, Expense $expense): RedirectResponse
    {
        $data = $request->validate([
            'void_reason' => ['required', 'string', 'max:255'],
            'cash_restored' => ['required', 'accepted'],
        ]);
        $updated = DB::transaction(function () use ($request, $expense, $data) {
            DB::table('cash_drawer_locks')->where('id', 1)->update(['id' => 1]);
            return Expense::active()->whereKey($expense->id)->update([
                'void_reason' => $data['void_reason'],
                'voided_by' => $request->user()->id,
                'voided_by_name' => $request->user()->name,
                'voided_at' => now(),
            ]);
        }, 5);

        return back()->with('status', $updated ? 'Expense voided.' : 'Expense already voided.');
    }
}

