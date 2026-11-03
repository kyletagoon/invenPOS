<?php

namespace App\Http\Controllers;

use App\Models\Remittance;
use App\Models\Sale;
use App\Models\VoidLog;
use App\Services\CashService;
use App\Services\ReportService;
use App\Support\ReportFileName;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(Request $request, ReportService $reports, CashService $cash)
    {
        [$from, $to] = $this->range($request);

        return view('reports.index', [
            'from'          => $from,
            'to'            => $to,
            'summary'       => $reports->summary($from, $to),
            'daily'         => $reports->dailySales($from, $to),
            'staff'         => $reports->byStaff($from, $to),
            'payments'      => $reports->paymentTotals($from, $to),
            'top'           => $reports->topProducts($from, $to),
            'topCategories' => $reports->topCategories($from, $to),
            'expenseList'   => $reports->expenseList($from, $to),
            'week'          => $reports->lastDays(7),
            'voids'         => VoidLog::with('user')->whereBetween('created_at', [$from, $to])->latest('created_at')->limit(50)->get(),

            // Cash drawer: cash on hand as of the last day in the range
            'cash'          => $cash->figures($to),
            'cashDays'      => $cash->daysBetween($from, $to),
            'remittances'   => Remittance::with('user')->whereBetween('remitted_at', [$from, $to])->latest('remitted_at')->limit(50)->get(),
        ]);
    }

    public function export(Request $request)
    {
        [$from, $to] = $this->range($request);

        $sales = Sale::with(['cashier', 'payments'])
            ->where('status', Sale::STATUS_COMPLETED)
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('created_at')
            ->get();

        $filename = ReportFileName::make('Sales Export', $from, $to, 'csv');

        return response()->streamDownload(function () use ($sales) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Receipt', 'Date', 'Cashier', 'Subtotal', 'Discount', 'VAT', 'Total', 'Payments']);
            foreach ($sales as $s) {
                fputcsv($out, [
                    $s->receipt_no,
                    $s->created_at->format('Y-m-d H:i'),
                    $s->cashier->name ?? '',
                    $s->subtotal,
                    $s->discount,
                    $s->vat_amount,
                    $s->total,
                    $s->payments->map(fn ($p) => $p->m_payment . ': ' . $p->amount . ($p->reference_no ? ' (' . $p->reference_no . ')' : ''))->implode('; '),
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function range(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : now()->startOfDay();
        $to   = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : now()->endOfDay();

        if ($to->lt($from)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [$from, $to];
    }
}