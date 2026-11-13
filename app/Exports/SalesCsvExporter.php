<?php

namespace App\Exports;

use App\Models\Sale;
use App\Support\ReportFileName;
use Carbon\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesCsvExporter implements ReportExporter
{
    public function format(): string
    {
        return 'csv';
    }

    public function export(Carbon $from, Carbon $to, string $period = 'custom'): StreamedResponse
    {
        $isSummary = in_array($period, ['this_month', '3_months', '6_months', 'this_year', 'all_time']);

        if ($isSummary) {
            return $this->exportSummary($from, $to);
        }

        return $this->exportDetailed($from, $to);
    }

    private function exportSummary(Carbon $from, Carbon $to): StreamedResponse
    {
        $rawSales = Sale::where('status', Sale::STATUS_COMPLETED)
            ->whereBetween('created_at', [$from, $to])
            ->get();

        $sales = $rawSales->groupBy(function($sale) {
            return $sale->created_at->format('Y-m');
        })->map(function($group) {
            return (object) [
                'month_label' => $group->first()->created_at->format('F Y'),
                'transactions' => $group->count(),
                'subtotal' => $group->sum('subtotal'),
                'discount' => $group->sum('discount'),
                'vat_amount' => $group->sum('vat_amount'),
                'total' => $group->sum('total'),
            ];
        })->values();

        $filename = 'Sales-Summary-' . $from->format('Ymd') . '-to-' . $to->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($sales) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Month', 'Transactions', 'Subtotal', 'Discount', 'VAT', 'Total']);

            $totalDiscount = 0;

            foreach ($sales as $s) {
                $totalDiscount += $s->discount;
                fputcsv($out, [
                    $s->month_label,
                    $s->transactions,
                    $s->subtotal,
                    $s->discount,
                    $s->vat_amount,
                    $s->total,
                ]);
            }

            // ADDED: Total Discount Summary Row
            fputcsv($out, []);
            fputcsv($out, ['', '', '', 'TOTAL DISCOUNT GIVEN:', $totalDiscount, '']);

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function exportDetailed(Carbon $from, Carbon $to): StreamedResponse
    {
        $sales = Sale::with(['cashier', 'payments'])
            ->where('status', Sale::STATUS_COMPLETED)
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('created_at')
            ->get();

        return response()->streamDownload(function () use ($sales) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Receipt', 'Date', 'Cashier', 'Subtotal', 'Discount', 'VAT', 'Total', 'Payments']);
            
            $totalDiscount = 0;

            foreach ($sales as $s) {
                $totalDiscount += $s->discount;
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

            // ADDED: Total Discount Summary Row
            fputcsv($out, []);
            fputcsv($out, ['', '', '', '', 'TOTAL DISCOUNT GIVEN:', $totalDiscount, '', '']);

            fclose($out);
        }, ReportFileName::make('Sales Export', $from, $to, 'csv'), ['Content-Type' => 'text/csv']);
    }
}