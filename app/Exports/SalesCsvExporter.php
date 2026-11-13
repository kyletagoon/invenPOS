<?php

namespace App\Exports;

use App\Models\Sale;
use App\Services\ExchangeHistory;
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
        $sales = Sale::with(['items', 'cashier', 'payments'])->where('status', Sale::STATUS_COMPLETED)
            ->whereBetween('created_at', [$from, $to])->orderBy('created_at')->get();
        $exchanges = app(ExchangeHistory::class)->rows($from, $to);

        return response()->streamDownload(function () use ($sales, $summary, $exchanges) {
            $out = fopen('php://output', 'w');
            $discount = fn ($sale) => round((float) $sale->discount + (float) $sale->items->sum('discount'), 2);
            $gross = fn ($sale) => round((float) $sale->subtotal + (float) $sale->items->sum('discount'), 2);
            $totalDiscount = round($sales->sum($discount), 2);
            // Keep a tax column only when this range contains historical VAT.
            $hasVat = (float) $sales->sum('vat_amount') > 0;
            if ($summary) {
                fputcsv($out, array_merge(['Month', 'Transactions', 'Subtotal', 'Discount'], $hasVat ? ['Historical VAT'] : [], ['Total']));
                foreach ($sales->groupBy(fn ($sale) => $sale->created_at->format('Y-m')) as $group) {
                    fputcsv($out, array_merge([$group->first()->created_at->format('F Y'), $group->count(),
                        $group->sum($gross), $group->sum($discount)], $hasVat ? [$group->sum('vat_amount')] : [], [$group->sum('total')]));
                }
                fputcsv($out, array_merge(['TOTAL', $sales->count(), $sales->sum($gross), $totalDiscount], $hasVat ? [$sales->sum('vat_amount')] : [], [$sales->sum('total')]));
                fputcsv($out, array_merge(['TOTAL DISCOUNT GIVEN:', '', '', $totalDiscount, ''], $hasVat ? [''] : []));
            } else {
                fputcsv($out, array_merge(['Receipt', 'Date', 'Cashier', 'Subtotal', 'Discount'], $hasVat ? ['Historical VAT'] : [], ['Total', 'Payments']));
                foreach ($sales as $sale) {
                    fputcsv($out, array_merge([$sale->receipt_no, $sale->created_at->format('Y-m-d H:i'), $sale->cashier?->name ?? '',
                        $gross($sale), $discount($sale)], $hasVat ? [$sale->vat_amount] : [], [$sale->total,
                            $sale->payments->map(fn ($p) => $p->m_payment.': '.$p->amount.($p->reference_no ? ' ('.$p->reference_no.')' : ''))->implode('; ')]));
                }
                fputcsv($out, array_merge(['TOTAL DISCOUNT GIVEN:', '', '', '', $totalDiscount, '', ''], $hasVat ? [''] : []));
            }
            if ($exchanges->isNotEmpty()) {
                fputcsv($out, []);
                fputcsv($out, ['EXCHANGES (top-ups are additional receipts, not a second full sale)']);
                fputcsv($out, ['Exchange', 'Date', 'Original receipt', 'Staff', 'Returned items', 'Replacement items', 'Reason', 'Return credit', 'Replacement value', 'Top-up', 'Payments']);
                foreach ($exchanges as $exchange) {
                    fputcsv($out, [$exchange['id'], $exchange['time'], $exchange['receipt'], $exchange['staff'], $exchange['returned'], $exchange['given'], $exchange['reason'], $exchange['credit'], $exchange['replacement_total'], $exchange['topup'], $exchange['payments']]);
                }
            }
            if ($exchanges->isNotEmpty()) {
                fputcsv($out, ['EXCHANGE TOP-UPS RECEIVED', $exchanges->sum('topup')]);
                fputcsv($out, ['TOTAL RECEIVED (sales + exchange top-ups)', round((float) $sales->sum('total') + $exchanges->sum('topup'), 2)]);
            }
            fclose($out);
        }, ReportFileName::make($summary ? 'Sales Summary' : 'Sales Export', $from, $to, 'csv'), ['Content-Type' => 'text/csv']);
    }
}
