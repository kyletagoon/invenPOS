<?php

namespace App\Http\Controllers;

use App\Exports\ExportRegistry;
use App\Models\Remittance;
use App\Models\VoidLog;
use App\Services\CashService;
use App\Services\ReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(Request $request, ReportService $reports, CashService $cash)
    {
        $request->validate([
            'period' => ['nullable', 'string'],
            'from'   => ['nullable', 'date'],
            'to'     => ['nullable', 'date']
        ]);
        
        $period = $request->input('period', 'today');
        if ($request->filled('from') || $request->filled('to')) {
            $period = 'custom';
        }

        [$from, $to] = $this->range($period, $request);

        $daily = $reports->dailySales($from, $to);

        return view('reports.index', [
            'period'        => $period,
            'from'          => $from,
            'to'            => $to,
            'summary'       => $reports->summary($from, $to),
            'daily'         => $daily,
            'staff'         => $reports->byStaff($from, $to),
            'payments'      => $reports->paymentTotals($from, $to),
            'top'           => $reports->topProducts($from, $to),
            'topCategories' => $reports->topCategories($from, $to),
            'expenseList'   => $reports->expenseList($from, $to),
            'week'          => $reports->lastDays(7),
            'voids'         => VoidLog::with('user')->whereBetween('created_at', [$from, $to])->latest('created_at')->limit(50)->get(),

            'cash'          => $cash->figures($to),
            'cashDays'      => $cash->daysBetween($from, $to),
            'remittances'   => Remittance::with('user')->whereBetween('remitted_at', [$from, $to])->latest('remitted_at')->limit(50)->get(),
        ]);
    }

    public function export(Request $request, ExportRegistry $exports)
    {
        $request->validate([
            'period' => ['nullable', 'string'],
            'from'   => ['nullable', 'date'],
            'to'     => ['nullable', 'date']
        ]);
        
        $period = $request->input('period', 'today');
        if ($request->filled('from') || $request->filled('to')) {
            $period = 'custom';
        }

        [$from, $to] = $this->range($period, $request);

        // PASSES $period TO THE EXPORTER
        return $exports->for((string) $request->query('format', 'csv'))->export($from, $to, $period);
    }

    private function range(string $period, Request $request): array
    {
        if ($period === 'custom') {
            $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : now()->startOfDay();
            $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : now()->endOfDay();
            return [$from, $to];
        }

        $to = now()->endOfDay();
        $from = match ($period) {
            '7_days'     => now()->subDays(6)->startOfDay(),
            'this_month' => now()->startOfMonth(),
            '3_months'   => now()->subMonths(3)->startOfMonth(),
            '6_months'   => now()->subMonths(6)->startOfMonth(),
            'this_year'  => now()->startOfYear(),
            'all_time'   => now()->subYears(10)->startOfDay(),
            default      => now()->startOfDay(), // today
        };

        return [$from, $to];
    }
}