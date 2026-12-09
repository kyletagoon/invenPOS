<?php

namespace App\Http\Controllers;

use App\Exports\ExportRegistry;
use App\Models\Remittance;
use App\Models\VoidLog;
use App\Services\CashService;
use App\Services\DailyStockCounts;
use App\Services\ExchangeHistory;
use App\Services\ReportService;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(Request $request, ReportService $reports, CashService $cash, DailyStockCounts $stockCounts)
    {
        $request->validate([
            'period' => ['nullable', 'string'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        [$period, $from, $to] = ReportPeriod::resolve($request);

        $daily = $reports->dailySales($from, $to);

        return view('reports.index', [
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'summary' => $reports->summary($from, $to),
            'daily' => $daily,
            'exchanges' => app(ExchangeHistory::class)->rows($from, $to),
            'staff' => $reports->byStaff($from, $to),
            'payments' => $reports->paymentTotals($from, $to),
            'top' => $reports->topProducts($from, $to),
            'topCategories' => $reports->topCategories($from, $to),
            'expenseList' => $reports->expenseList($from, $to),
            'week' => $reports->lastDays(7),
            'voids' => VoidLog::with('user')->where('p_name', 'like', 'Sale %')->whereBetween('created_at', [$from, $to])->latest('created_at')->get(),

            'cash' => $cash->figures($to),
            'stockProducts' => ReportPeriod::summarized($period) ? collect() : $stockCounts->products($to),
            'savedCount' => ReportPeriod::summarized($period) ? null : $stockCounts->record($to),
            'countStock' => ! ReportPeriod::summarized($period),
            'stockCorrections' => $stockCounts->correctionsBetween($from, $to),
            'cashDays' => $cash->daysBetween($from, $to),
            'remittances' => Remittance::with('user')->whereBetween('remitted_at', [$from, $to])->latest('remitted_at')->limit(50)->get(),
        ]);
    }

    public function export(Request $request, ExportRegistry $exports)
    {
        $request->validate([
            'period' => ['nullable', 'string'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        [$period, $from, $to] = ReportPeriod::resolve($request);

        // PASSES $period TO THE EXPORTER
        return $exports->for((string) $request->query('format', 'csv'))->export($from, $to, $period);
    }
}
