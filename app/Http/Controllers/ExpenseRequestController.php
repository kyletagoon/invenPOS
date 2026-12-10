<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\ExpenseRequest;
use App\Services\CashService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExpenseRequestController extends Controller
{
    public function index(Request $request, CashService $cash)
    {
        abort_if($request->user()->hasRole('admin'), 403);
        return $this->renderIndex($request, $cash, false);
    }

    public function approvals(Request $request, CashService $cash)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        return $this->renderIndex($request, $cash, true);
    }

    private function renderIndex(Request $request, CashService $cash, bool $admin)
    {
        $query = ExpenseRequest::with('requester', 'reviewer', 'expense');
        if (! $admin) {
            $query->where('requested_by', $request->user()->id);
        }
        return view('expenses.requests', [
            'requests' => $query->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->latest('id')->paginate(15),
            'categories' => ExpenseController::CATEGORIES,
            'admin' => $admin,
            'cashOnHand' => $admin ? max(0, $cash->figures(today())['on_hand']) : null,
            'requestId' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request)
    {
        abort_if($request->user()->hasRole('admin'), 403);
        $data = $request->validate([
            'request_id' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999'],
            'expense_category' => ['required', Rule::in(ExpenseController::CATEGORIES)],
            'description' => ['required', 'string', 'max:255', 'not_regex:/[<>]/'],
        ]);
        $row = ExpenseRequest::firstOrCreate(['request_id' => $data['request_id']], $data + ['requested_by' => $request->user()->id]);
        abort_unless($row->requested_by == $request->user()->id, 403);
        if ((float) $row->amount !== (float) $data['amount'] || $row->description !== $data['description'] || $row->expense_category !== $data['expense_category']) {
            throw ValidationException::withMessages(['request_id' => 'This form has already been used. Refresh and try again.']);
        }
        return redirect()->route('expense-requests.index')->with('status', 'Expense request submitted.');
    }

    public function approve(Request $request, ExpenseRequest $expenseRequest, CashService $cash)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:255', 'not_regex:/[<>]/']]);
        return DB::transaction(function () use ($request, $expenseRequest, $cash, $data) {
            DB::table('cash_drawer_locks')->where('id', 1)->update(['id' => 1]);
            $row = ExpenseRequest::lockForUpdate()->findOrFail($expenseRequest->id);
            if ($row->status !== 'pending') {
                return back()->with('status', 'Request is no longer pending.');
            }
            if ((float) $row->amount > $cash->figures(now())['on_hand'] + 0.009) {
                throw ValidationException::withMessages(['amount' => 'Insufficient cash in the drawer.']);
            }
            $expense = Expense::create([
                'user_id' => $row->requested_by,
                'description' => $row->description,
                'expense_category' => $row->expense_category,
                'amount' => $row->amount,
                'expense_date' => today()->toDateString(),
            ]);
            $row->update(['status' => 'approved', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'review_note' => $data['review_note'] ?? null, 'expense_id' => $expense->id]);
            return back()->with('status', 'Expense approved and deducted from cash on hand.');
        }, 5);
    }

    public function reject(Request $request, ExpenseRequest $expenseRequest)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $data = $request->validate(['review_note' => ['required', 'string', 'max:255', 'not_regex:/[<>]/']]);
        $updated = ExpenseRequest::whereKey($expenseRequest->id)->where('status', 'pending')->update([
            'status' => 'rejected', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'review_note' => $data['review_note'],
        ]);
        return back()->with('status', $updated ? 'Expense request rejected.' : 'Request is no longer pending.');
    }
    public function cancel(Request $request, ExpenseRequest $expenseRequest)
    {
        abort_unless(! $request->user()->hasRole('admin') && $expenseRequest->requested_by == $request->user()->id, 403);
        $updated = ExpenseRequest::whereKey($expenseRequest->id)->where('status', 'pending')->update([
            'status' => 'cancelled', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
            'review_note' => null,
        ]);
        return back()->with('status', $updated ? 'Expense request cancelled.' : 'Request is no longer pending.');
    }
}

