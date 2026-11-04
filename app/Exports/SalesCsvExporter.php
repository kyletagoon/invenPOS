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

    public function export(Carbon $from, Carbon $to): StreamedResponse
    {
        $sales = Sale::with(['cashier', 'payments'])
            ->where('status', Sale::STATUS_COMPLETED)
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('created_at')
            ->get();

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
        }, ReportFileName::make('Sales Export', $from, $to, 'csv'), ['Content-Type' => 'text/csv']);
    }
}
