<?php

namespace App\Exports;

use App\Models\Sale;
use App\Services\ExchangeHistory;
use App\Support\CsvCell;
use App\Support\ReportFileName;
use App\Support\ReportPeriod;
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
        $summary = ReportPeriod::summarized($period);
        $query = Sale::where('status', Sale::STATUS_COMPLETED)->whereBetween('created_at', [$from, $to]);
        // Aggregate in SQL; do not hydrate the entire report to decide its columns.
        $hasVat = (float) (clone $query)->sum('vat_amount') > 0;

        return response()->streamDownload(function () use ($query, $from, $to, $summary, $hasVat) {
            $out = fopen('php://output', 'w');
            $csvRow = static fn (array $row) => fputcsv($out, array_map([CsvCell::class, 'literal'], $row));
            $empty = ['count' => 0, 'gross' => 0, 'discount' => 0, 'vat' => 0, 'total' => 0];
            $totals = $month = $empty;
            $monthKey = $monthLabel = null;
            $summaryRow = static fn ($label, $values) => array_merge([
                $label, $values['count'], $values['gross'] / 100, $values['discount'] / 100,
            ], $hasVat ? [$values['vat'] / 100] : [], [$values['total'] / 100]);

            $csvRow($summary
                ? array_merge(['Month', 'Transactions', 'Subtotal', 'Discount'], $hasVat ? ['Historical VAT'] : [], ['Total'])
                : array_merge(['Receipt', 'Date', 'Cashier', 'Subtotal', 'Discount'], $hasVat ? ['Historical VAT'] : [], ['Total', 'Payments']));

            $sales = (clone $query)->with($summary ? ['items'] : ['items', 'cashier', 'payments'])
                ->orderBy('created_at')->orderBy('id')->lazy(200);
            foreach ($sales as $sale) {
                $values = [
                    'count' => 1,
                    'gross' => (int) round(((float) $sale->subtotal + (float) $sale->items->sum('discount')) * 100),
                    'discount' => (int) round(((float) $sale->discount + (float) $sale->items->sum('discount')) * 100),
                    'vat' => (int) round((float) $sale->vat_amount * 100),
                    'total' => (int) round((float) $sale->total * 100),
                ];
                foreach ($values as $key => $value) {
                    $totals[$key] += $value;
                }
                if ($summary) {
                    $key = $sale->created_at->format('Y-m');
                    if ($monthKey !== null && $monthKey !== $key) {
                        $csvRow($summaryRow($monthLabel, $month));
                        $month = $empty;
                    }
                    $monthKey = $key;
                    $monthLabel = $sale->created_at->format('F Y');
                    foreach ($values as $key => $value) {
                        $month[$key] += $value;
                    }
                } else {
                    $csvRow(array_merge([
                        $sale->receipt_no, $sale->created_at->format('Y-m-d H:i'), $sale->cashier?->name ?? '',
                        $values['gross'] / 100, $values['discount'] / 100,
                    ], $hasVat ? [$sale->vat_amount] : [], [$sale->total,
                        $sale->payments->map(fn ($p) => $p->m_payment.': '.$p->amount.($p->reference_no ? ' ('.$p->reference_no.')' : ''))->implode('; ')]));
                }
            }
            if ($summary) {
                if ($monthKey !== null) {
                    $csvRow($summaryRow($monthLabel, $month));
                }
                $csvRow($summaryRow('TOTAL', $totals));
                $csvRow(array_merge(['TOTAL DISCOUNT GIVEN:', '', '', $totals['discount'] / 100, ''], $hasVat ? [''] : []));
            } else {
                $csvRow(array_merge(['TOTAL DISCOUNT GIVEN:', '', '', '', $totals['discount'] / 100, '', ''], $hasVat ? [''] : []));
            }

            $exchangeCount = $topupCents = 0;
            foreach (app(ExchangeHistory::class)->lazyRows($from, $to) as $exchange) {
                if ($exchangeCount++ === 0) {
                    $csvRow([]);
                    $csvRow(['EXCHANGES (top-ups are additional receipts, not a second full sale)']);
                    $csvRow(['Exchange', 'Date', 'Original receipt', 'Staff', 'Returned items', 'Replacement items', 'Reason', 'Return credit', 'Replacement value', 'Top-up', 'Payments']);
                }
                $topupCents += (int) round($exchange['topup'] * 100);
                $csvRow([$exchange['id'], $exchange['time'], $exchange['receipt'], $exchange['staff'], $exchange['returned'], $exchange['given'], $exchange['reason'], $exchange['credit'], $exchange['replacement_total'], $exchange['topup'], $exchange['payments']]);
            }
            if ($exchangeCount > 0) {
                $csvRow(['EXCHANGE TOP-UPS RECEIVED', $topupCents / 100]);
                $csvRow(['TOTAL RECEIVED (sales + exchange top-ups)', ($totals['total'] + $topupCents) / 100]);
            }
            fclose($out);
        }, ReportFileName::make($summary ? 'Sales Summary' : 'Sales Export', $from, $to, 'csv'), ['Content-Type' => 'text/csv']);
    }
}
