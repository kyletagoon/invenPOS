<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    public const CATEGORIES = [
        'Salary', 'Food / Snack', 'Cashout', 'Rent', 'Electricity', 'Water',
        'Supplies', 'Transport', 'Other',
    ];

    public function index(Request $request): View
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
            'expenses'   => Expense::with('user', 'beneficiary')->whereBetween('expense_date', $range)
                                ->orderByDesc('expense_date')->orderByDesc('id')->paginate(15)->withQueryString(),
            'total'      => (float) Expense::active()->whereBetween('expense_date', $range)->sum('amount'),
            'today'      => (float) Expense::active()->where('expense_date', now()->toDateString())->sum('amount'),
            'categories' => self::CATEGORIES,
            'people'     => User::with('roles')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'expense_date'     => ['required', 'date', 'before_or_equal:today'],
            'expense_category' => ['nullable', Rule::in(self::CATEGORIES)],
            'beneficiary_id'   => ['nullable', 'exists:users,id'],
            'description'      => ['required', 'string', 'max:255'],
            'amount'           => ['required', 'numeric', 'min:0.01', 'max:10000000'],
        ]);

        Expense::create($data + ['user_id' => Auth::id()]);

        return redirect()->route('expenses.index')->with('status', 'Expense saved.');
    }

    public function void(Request $request, Expense $expense): RedirectResponse
    {
        $data = $request->validate(['void_reason' => ['required', 'string', 'max:255']]);
        $updated = Expense::active()->whereKey($expense->id)->update([
            'void_reason' => $data['void_reason'],
            'voided_by' => $request->user()->id,
            'voided_by_name' => $request->user()->name,
            'voided_at' => now(),
        ]);

        return back()->with('status', $updated ? 'Expense voided.' : 'Expense already voided.');
    }
}