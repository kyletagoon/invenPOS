<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseRequest;
use App\Models\Product;
use App\Models\Remittance;
use App\Models\Sale;
use App\Models\StockRequest;
use App\Models\User;

/** Prepares dashboard data; the HTTP controller only selects the response. */
class DashboardDataService
{
    public function __construct(
        private ReportService $reports,
        private ActivityService $activity,
        private CashService $cash,
        private DashboardSalesOverview $overview,
        private PaymentLedger $payments,
    ) {}

    public function for(User $user, array $salesFilters = []): array
    {
        $isAdmin = $user->hasRole('admin');

        $from = now()->startOfDay();
        $to = now()->endOfDay();

        $hour = now()->hour;
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

        $data = [
            'isAdmin' => $isAdmin,
            'greeting' => $greeting,
            'stockUnits' => (int) Product::available()->sum('p_quantity'),
            'lowStockTotal' => Product::lowStock()->count(),
            'lowStock' => Product::lowStock()->with('category')->orderBy('p_quantity')->limit(5)->get(),
        ];

        if ($isAdmin) {
            $people = User::orderBy('name')->get();
            $summaries = $this->activity->summaryForUsers($people->pluck('id'), $from, $to);

            $data += [
                'today' => $this->reports->summary($from, $to),
                'cashToday' => $this->cash->figures(today()),
                'week' => $this->overview->for($salesFilters),
                'pendingApprovals' => StockRequest::where('status', 'pending')->count(),
                'pendingExpenseApprovals' => ExpenseRequest::where('status', 'pending')->count(),
                'expensesToday' => (float) Expense::active()->whereDate('expense_date', now()->toDateString())->sum('amount'),
                'team' => $people->map(fn (User $p) => ['user' => $p, 's' => $summaries[$p->id]]),
                'remitByUser' => Remittance::whereBetween('remitted_at', [$from, $to])
                    ->selectRaw('user_id, SUM(amount) as total')
                    ->groupBy('user_id')
                    ->pluck('total', 'user_id'),
                'teamFeed' => $this->activity->teamFeed($people, $from, $to, 10),
                'recentReceipts' => Sale::with('cashier')->latest('created_at')->limit(5)->get(),
            ];
        } else {
            $data += [
                'mine' => $this->activity->summary($user, $from, $to),
                'myFeed' => $this->activity->feed($user, $from, $to, 8),
                'myCashCollected' => (float) $this->payments->query($from, $to)
                    ->whereRaw(PaymentLedger::USER.' = ?', [$user->id])
                    ->where('payments.m_payment', 'cash')
                    ->sum('payments.amount'),
                'myRemitted' => (float) Remittance::where('user_id', $user->id)->whereBetween('remitted_at', [$from, $to])->sum('amount'),
                'myPendingExpenses' => ExpenseRequest::where('requested_by', $user->id)->where('status', 'pending')->count(),
                'myPending' => StockRequest::where('requested_by', $user->id)->where('status', 'pending')->count(),
            ];
        }

        return $data;
    }
}

