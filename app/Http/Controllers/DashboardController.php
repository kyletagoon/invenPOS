<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Product;
use App\Models\Remittance;
use App\Models\Sale;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\CashService;
use App\Services\ReportService;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index(ReportService $reports, ActivityService $activity, CashService $cash)
    {
        /** @var User $user */
        $user = Auth::user();
        $isAdmin = $user->hasRole('admin');

        $from = now()->startOfDay();
        $to   = now()->endOfDay();

        $hour = now()->hour;
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

        $data = [
            'isAdmin'       => $isAdmin,
            'greeting'      => $greeting,
            'stockUnits'    => (int) Product::where('is_active', true)->sum('p_quantity'),
            'lowStockTotal' => Product::lowStock()->count(),
            'lowStock'      => Product::lowStock()->with('category')->orderBy('p_quantity')->limit(5)->get(),
            'cashToday'     => $cash->figures(today()),
        ];

        if ($isAdmin) {
            $people    = User::orderBy('name')->get();
            $summaries = $activity->summaryForUsers($people->pluck('id'), $from, $to);

            $data += [
                'today'            => $reports->summary($from, $to),
                'week'             => $reports->lastDays(7),
                'pendingApprovals' => StockRequest::where('status', 'pending')->count(),
                'expensesToday'    => (float) Expense::whereDate('expense_date', now()->toDateString())->sum('amount'),
                'team'             => $people->map(fn (User $p) => ['user' => $p, 's' => $summaries[$p->id]]),
                'remitByUser'      => Remittance::whereBetween('remitted_at', [$from, $to])
                                        ->selectRaw('user_id, SUM(amount) as total')
                                        ->groupBy('user_id')
                                        ->pluck('total', 'user_id'),
                'teamFeed'         => $activity->teamFeed($people, $from, $to, 10),
                'recentReceipts'   => Sale::with('cashier')->latest('created_at')->limit(5)->get(),
            ];
        } else {
            $data += [
                'mine'       => $activity->summary($user, $from, $to),
                'myFeed'     => $activity->feed($user, $from, $to)->take(8),
                'myRemitted' => (float) Remittance::where('user_id', $user->id)->whereBetween('remitted_at', [$from, $to])->sum('amount'),
                'myPending'  => StockRequest::where('requested_by', $user->id)->where('status', 'pending')->count(),
            ];
        }

        return view('dashboard', $data);
    }
}