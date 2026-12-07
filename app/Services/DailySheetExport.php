<?php

namespace App\Services;

use App\Models\Exchange;
use App\Models\Product;
use App\Models\Remittance;
use App\Models\Sale;
use App\Models\VoidLog;
use App\Support\ReportPeriod;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DailySheetExport
{
    private const MONEY = '#,##0.00';

    private const MONEY_DASH = '#,##0.00;-#,##0.00;"-"';

    private const PINK = 'FDE2E2';

    private const RED = 'C00000';

    public function __construct(private CashService $cash, private DailyStockCounts $stockCounts) {}

    public function build(Carbon $from, Carbon $to, ?float $counted = null, string $period = 'custom', ?array $actualStock = null, bool $skipCash = false): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->removeSheetByIndex(0);

        $products = Product::orderBy('p_name')->get();

        // 1. LONG PERIODS -> Monthly Tabs
        if (ReportPeriod::summarized($period)) {
            $current = $from->copy()->startOfMonth();
            $last = $to->copy()->startOfMonth();

            while ($current <= $last) {
                $sheet = $spreadsheet->createSheet();
                $sheet->setTitle($current->format('M Y'));

                $this->fillMonth($sheet, $current->copy(), $products, $from, $to);

                $current->addMonth();
            }
        }
        // 2. SHORT PERIODS -> Daily Tabs
        else {
            $previousOpeningCell = null;
            $previousStock = $this->stockCounts->forDay($from->copy()->subDay());

            foreach (CarbonPeriod::create($from->copy()->startOfDay(), $to->copy()->startOfDay()) as $day) {
                $day = Carbon::instance($day);

                $sheet = $spreadsheet->createSheet();
                $sheet->setTitle($day->format('m.d.y'));

                $saved = $this->stockCounts->record($day);
                $savedStock = json_decode($saved?->quantities ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $endingStock = ($day->isSameDay($to) ? $actualStock : null) ?? $savedStock;
                $dayCount = $day->isSameDay($to) ? $counted : null;
                if (! $day->isSameDay($to) && $saved?->counted_cash !== null) {
                    $dayCount = (float) $saved->counted_cash;
                }
                $uncounted = $dayCount === null && ($saved !== null || $skipCash);
                $previousOpeningCell = $this->fillDay($sheet, $day, $products, $previousOpeningCell, $dayCount, $previousStock, $endingStock, $uncounted);
                $previousStock = $endingStock;
            }
        }

        // 3. Add the Detailed Sales List Tab
        $this->addSalesList($spreadsheet->createSheet(), $from, $to);
        $this->addExchangeList($spreadsheet->createSheet(), $from, $to);
        if (ReportPeriod::summarized($period)) {
            $this->addSummary($spreadsheet->createSheet(), $from, $to);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /** Builds a Monthly Summary Tab */
    private function fillMonth(Worksheet $sheet, Carbon $monthStart, iterable $products, Carbon $from, Carbon $to): void
    {
        $start = $monthStart->copy()->startOfMonth()->max($from);
        $end = $monthStart->copy()->endOfMonth()->min($to);
        [$sold, $orderDiscount] = app(SalesLedger::class)->withSeparateOrderDiscount($start, $end);

        $headers = [
            'A' => 'ITEM DESCRIPTION',
            'B' => 'UNIT PRICE',
            'C' => 'QTY SOLD',
            'D' => 'AMOUNT SOLD',
            'E' => 'LESS DISCOUNT',
            'F' => 'TOTAL SALES',
        ];

        foreach ($headers as $col => $text) {
            $sheet->setCellValue($col.'1', $text);
        }

        $sheet->getStyle('A1:F1')->applyFromArray([
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);
        $sheet->getStyle('F1')->getFont()->getColor()->setRGB(self::RED);

        $row = 2;
        foreach ($sold as $line) {
            $sheet->setCellValueExplicit("A$row", $line['name'], DataType::TYPE_STRING);
            $sheet->setCellValue("B$row", $line['price']);
            $sheet->setCellValue("C$row", $line['qty']);
            $sheet->setCellValue("D$row", $line['gross']);
            $sheet->setCellValue("E$row", $line['discount']);
            $sheet->setCellValue("F$row", $line['net']);

            $row++;
        }

        if ($orderDiscount > 0) {
            $sheet->setCellValue("A$row", 'Whole-purchase discount');
            $sheet->setCellValue("E$row", $orderDiscount);
            $sheet->setCellValue("F$row", "=-E$row");
            $row++;
        }

        if ($row > 2) {
            $lastDetailRow = $row - 1;
            $totalRow = $row;
            foreach (['C', 'D', 'E', 'F'] as $col) {
                $sheet->setCellValue("$col$totalRow", "=SUM({$col}2:{$col}{$lastDetailRow})");
            }
            $sheet->getStyle("A$totalRow:F$totalRow")->getFont()->setBold(true);
            $sheet->getStyle("A1:F$totalRow")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $sheet->getStyle("B2:F$totalRow")->getNumberFormat()->setFormatCode(self::MONEY);

            // ADDED: Total Discount Highlight
            $sheet->setCellValue('D'.($totalRow + 2), 'TOTAL DISCOUNT GIVEN:');
            $sheet->setCellValue('E'.($totalRow + 2), "=E$totalRow");
            $sheet->getStyle('D'.($totalRow + 2).':E'.($totalRow + 2))->getFont()->setBold(true)->getColor()->setRGB(self::RED);
            $sheet->getStyle('E'.($totalRow + 2))->getNumberFormat()->setFormatCode(self::MONEY);

            $sheet->getStyle("F$totalRow")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::PINK);
            $sheet->getStyle("F2:F$totalRow")->getFont()->getColor()->setRGB(self::RED);
        } else {
            $sheet->setCellValue('A2', 'No sales for this month.');
            $sheet->getStyle('A2')->getFont()->setItalic(true);
        }

        $topups = (float) Exchange::whereBetween('created_at', [$start, $end])->sum('top_up_amount');
        if ($topups > 0) {
            $footer = $row + 5;
            $sheet->setCellValue('A'.$footer, 'EXCHANGE TOP-UPS');
            $sheet->setCellValue('F'.$footer, $topups);
            $sheet->setCellValue('A'.($footer + 1), 'TOTAL RECEIVED (sales + top-ups)');
            $sheet->setCellValue('F'.($footer + 1), app(ReportService::class)->summary($start, $end)['total']);
        }

        $sheet->getColumnDimension('A')->setWidth(35);
        foreach (range('B', 'F') as $col) {
            $sheet->getColumnDimension($col)->setWidth(15);
        }
        $sheet->freezePane('A2');
    }

    /** The last tab: one row per receipt in the range. */
    private function addSalesList(Worksheet $sheet, Carbon $from, Carbon $to): void
    {
        $sheet->setTitle('Sales list');

        $sales = Sale::with(['cashier', 'payments', 'items'])->whereIn('status', ['completed', 'voided'])
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->orderBy('created_at')->get();
        $hasVat = (float) $sales->sum('vat_amount') > 0;
        $totalColumn = $hasVat ? 'H' : 'G';
        $lastColumn = $hasVat ? 'I' : 'H';
        $headers = array_merge(['Receipt', 'Date', 'Cashier', 'Status', 'Subtotal', 'Discount'],
            $hasVat ? ['Historical VAT'] : [], ['Total', 'Payments']);
        foreach ($headers as $i => $text) {
            $sheet->setCellValue([$i + 1, 1], $text);
        }
        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $row = 2;
        foreach ($sales as $s) {
            $payments = $s->payments->map(function ($p) {
                $label = ucfirst(str_replace('_', ' ', $p->m_payment));
                $ref = $p->reference_no ? ' ('.$p->reference_no.')' : '';

                return $label.': '.number_format((float) $p->amount, 2).$ref;
            })->implode('; ');

            $sheet->setCellValueExplicit("A$row", $s->receipt_no, DataType::TYPE_STRING);
            $sheet->setCellValue("B$row", $s->created_at->format('Y-m-d h:i A'));
            $sheet->setCellValueExplicit("C$row", $s->cashier->name ?? '', DataType::TYPE_STRING);
            $sheet->setCellValue("D$row", ucfirst((string) $s->status));
            $sheet->setCellValue("E$row", (float) $s->subtotal + (float) $s->items->sum('discount'));
            $sheet->setCellValue("F$row", (float) $s->discount + (float) $s->items->sum('discount'));
            if ($hasVat) {
                $sheet->setCellValue("G$row", (float) $s->vat_amount);
            }
            $sheet->setCellValue("$totalColumn$row", (float) $s->total);
            $sheet->setCellValueExplicit("$lastColumn$row", $payments, DataType::TYPE_STRING);
            $row++;
        }

        $last = max(2, $row - 1);
        $totalRow = $last + 2;
        $sheet->setCellValue("A$totalRow", 'TOTAL (completed sales only)');
        foreach (range('E', $totalColumn) as $col) {
            $sheet->setCellValue("$col$totalRow", "=SUMIF(D2:D$last,\"Completed\",{$col}2:{$col}$last)");
        }
        $sheet->getStyle("A$totalRow:$lastColumn$totalRow")->getFont()->setBold(true);

        // ADDED: Total Discount Summary Row in Sales List
        $sheet->setCellValue('A'.($totalRow + 2), 'TOTAL DISCOUNT GIVEN:');
        $sheet->setCellValue('F'.($totalRow + 2), "=F$totalRow");
        $sheet->getStyle('A'.($totalRow + 2).':F'.($totalRow + 2))->getFont()->setBold(true)->getColor()->setRGB(self::RED);

        $sheet->getStyle("A1:$lastColumn$last")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle("E2:$totalColumn".($totalRow + 2))->getNumberFormat()->setFormatCode(self::MONEY);

        $widths = ['A' => 14, 'B' => 20, 'C' => 24, 'D' => 12, 'E' => 13, 'F' => 13, 'G' => 13];
        if ($hasVat) {
            $widths['H'] = 13;
        }
        $widths[$lastColumn] = 50;
        foreach ($widths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
        $sheet->freezePane('A2');
    }

    private function addExchangeList(Worksheet $sheet, Carbon $from, Carbon $to): void
    {
        $sheet->setTitle('Exchanges');
        $sheet->fromArray(['Exchange', 'Date', 'Original receipt', 'Staff', 'Returned items', 'Replacement items', 'Reason', 'Return credit', 'Replacement value', 'Top-up', 'Payments'], null, 'A1');
        $row = 2;
        foreach (app(ExchangeHistory::class)->rows($from, $to) as $exchange) {
            $this->writeDataRow($sheet, $row++, [$exchange['id'], $exchange['time'], $exchange['receipt'], $exchange['staff'], $exchange['returned'], $exchange['given'], $exchange['reason'], (float) $exchange['credit'], (float) $exchange['replacement_total'], (float) $exchange['topup'], $exchange['payments']]);
        }
        $sheet->getStyle('A1:K1')->getFont()->setBold(true);
        foreach (range('A', 'K') as $col) {
            $sheet->getColumnDimension($col)->setWidth(in_array($col, ['E', 'F']) ? 55 : 24);
        }
        $sheet->getStyle('E:K')->getAlignment()->setWrapText(true);
        $sheet->freezePane('A2');
    }

    private function addSummary(Worksheet $sheet, Carbon $from, Carbon $to): void
    {
        $sheet->setTitle('Report summary');
        $reports = app(ReportService::class);
        $summary = $reports->summary($from, $to);
        $sheet->fromArray([['REPORT SUMMARY', $from->toDateString().' to '.$to->toDateString()],
            ['Completed sales', $summary['transactions']], ['Sales total', $summary['total']],
            ['TOTAL DISCOUNT GIVEN', $summary['discounts']],
            ...($summary['vat'] > 0 ? [['Historical VAT', $summary['vat']]] : []),
            ['Cost of goods', $summary['cost']], ['Gross profit', $summary['gross_profit']],
            ['Expenses', $summary['expenses']], ['Net profit', $summary['net_profit']],
            ['Exchange top-ups received', $summary['exchange_topups']],
            ['Exchange cost adjustment', $summary['exchange_cost_adjustment']]], null, 'A1');
        $row = 14;
        $sheet->setCellValue('A'.$row++, 'PAYMENTS');
        foreach ($reports->paymentTotals($from, $to) as $payment) {
            $this->writeDataRow($sheet, $row++, [$payment->method, (float) $payment->total]);
        }
        $row++;
        $sheet->setCellValue('A'.$row++, 'EXPENSES');
        foreach ($reports->expenseList($from, $to) as $expense) {
            $this->writeDataRow($sheet, $row++, [$expense->description, (float) $expense->amount]);
        }
        $row++;
        $sheet->fromArray(['VOIDED SALES', 'Reason', 'Staff', 'Amount'], null, 'A'.$row++);
        foreach (VoidLog::with('user')->where('p_name', 'like', 'Sale %')->whereBetween('created_at', [$from, $to])->get() as $void) {
            $this->writeDataRow($sheet, $row++, [$void->p_name, $void->reason, $void->user?->name, (float) $void->amount]);
        }
        $sheet->getStyle('A1:B1')->getFont()->setBold(true);
        $sheet->getColumnDimension('A')->setWidth(45);
        foreach (['B', 'C', 'D'] as $col) {
            $sheet->getColumnDimension($col)->setWidth(30);
        }
    }

    /** User strings stay text; callers pass quantities and money as numbers. */
    private function writeDataRow(Worksheet $sheet, int $row, array $values): void
    {
        foreach (array_values($values) as $index => $value) {
            if (is_string($value)) {
                $sheet->setCellValueExplicit([$index + 1, $row], $value, DataType::TYPE_STRING);
            } else {
                $sheet->setCellValue([$index + 1, $row], $value);
            }
        }
    }

    private function fillDay(Worksheet $sheet, Carbon $day, iterable $products, ?string $previousOpeningCell, ?float $counted, array $previousStock, array $endingStock, bool $uncounted): string
    {
        $start = $day->copy()->startOfDay();
        $end = $day->copy()->endOfDay();

        [$soldToday, $orderDiscount] = app(SalesLedger::class)->withSeparateOrderDiscount($start, $end);

        $changesSince = DB::table('stock_movements')->where('created_at', '>=', $start)
            ->groupBy('product_id')->selectRaw('product_id, SUM(quantity_change) as delta')->get()->keyBy('product_id');
        $changesToday = DB::table('stock_movements')->whereBetween('created_at', [$start, $end])
            ->groupBy('product_id')->selectRaw("product_id,
                SUM(CASE WHEN quantity_change > 0 THEN quantity_change ELSE 0 END) as received,
                SUM(CASE WHEN quantity_change < 0 AND movement_type != 'sale' THEN -quantity_change ELSE 0 END) as removed,
                SUM(CASE WHEN quantity_change < 0 AND movement_type = 'sale' THEN -quantity_change ELSE 0 END) as sold")
            ->get()->keyBy('product_id');

        $headers = [
            'A' => 'ITEM DESCRIPTION', 'B' => 'OG PRICE', 'C' => 'SALE PRICE',
            'D' => 'OLD STOCK', 'E' => 'RECEIVED STOCK', 'F' => 'REMOVED STOCK',
            'G' => 'TOTAL STOCKS', 'H' => 'QTY SOLD', 'I' => 'STOCK BALANCE',
            'J' => 'ACTUAL ENDING STOCKS', 'K' => 'AMOUNT SOLD',
            'L' => 'LESS DISCOUNT', 'M' => 'TOTAL SALES',
        ];

        foreach ($headers as $col => $text) {
            $sheet->setCellValue($col.'1', $text);
        }

        $sheet->getStyle('A1:M1')->applyFromArray([
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(46);
        $sheet->getStyle('M1')->getFont()->getColor()->setRGB(self::RED);

        $products = collect($products)->keyBy('id');
        foreach ($soldToday as $key => $line) {
            if (! $products->has($key)) {
                $products->put($key, (object) ['id' => $key, 'p_name' => $line['name'], 'selling_price' => $line['price'], 'original_price' => null, 'p_quantity' => 0]);
            }
        }
        $row = 2;
        foreach ($products as $product) {
            $qtySold = (int) ($soldToday[$product->id]['qty'] ?? 0);
            $price = (float) ($soldToday[$product->id]['price'] ?? $product->selling_price);
            $ogPrice = $product->original_price !== null ? (float) $product->original_price : $price;
            $oldStock = $previousStock[$product->id] ?? ((int) $product->p_quantity - (int) ($changesSince[$product->id]->delta ?? 0));
            $received = (int) ($changesToday[$product->id]->received ?? 0);
            // A voided sale is excluded from sales totals, but its physical stock
            // removal and return must still balance in the inventory columns.
            $removed = (int) ($changesToday[$product->id]->removed ?? 0)
                + max(0, (int) ($changesToday[$product->id]->sold ?? 0) - $qtySold);
            $discount = (float) ($soldToday[$product->id]['discount'] ?? 0);

            $sheet->setCellValueExplicit("A$row", $product->p_name, DataType::TYPE_STRING);
            $sheet->setCellValue("B$row", $ogPrice);
            if ($price > 0) {
                $sheet->setCellValue("C$row", $price);
            }
            if ($oldStock !== 0 || isset($previousStock[$product->id])) {
                $sheet->setCellValue("D$row", $oldStock);
            }
            if ($received) {
                $sheet->setCellValue("E$row", $received);
            }
            if ($removed) {
                $sheet->setCellValue("F$row", $removed);
            }
            $sheet->setCellValue("G$row", "=D$row+E$row-F$row");
            if ($qtySold > 0) {
                $sheet->setCellValue("H$row", $qtySold);
            }
            $sheet->setCellValue("I$row", "=G$row-H$row");
            if (isset($endingStock[$product->id])) {
                $sheet->setCellValue("J$row", $endingStock[$product->id]);
            }
            // A completed zero-price sale must stay free even when the catalog has an original price.
            $amountFormula = $qtySold > 0 && $price == 0
                ? "=ROUND(C$row*H$row,2)"
                : "=ROUND(IF(C$row>0,C$row*H$row,B$row*H$row),2)";
            $sheet->setCellValue("K$row", $amountFormula);
            if ($discount > 0) {
                $sheet->setCellValue("L$row", $discount);
            }
            $sheet->setCellValue("M$row", "=K$row-L$row");

            $row++;
        }

        $lastProductRow = max(2, $row - 1);
        $totalRow = $lastProductRow + 2;
        $lastDetailRow = $lastProductRow;
        if ($orderDiscount > 0) {
            $lastDetailRow = $totalRow - 1;
            $sheet->setCellValue("A$lastDetailRow", 'Whole-purchase discount');
            $sheet->setCellValue("L$lastDetailRow", $orderDiscount);
            $sheet->setCellValue("M$lastDetailRow", "=-L$lastDetailRow");
        }

        foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M'] as $col) {
            $sheet->setCellValue("$col$totalRow", "=SUM({$col}2:{$col}{$lastDetailRow})");
        }

        $sheet->getStyle("A1:M$totalRow")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        foreach (['H', 'M'] as $col) {
            $sheet->getStyle("{$col}1:{$col}$totalRow")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::PINK);
        }

        $sheet->getStyle("G2:G$lastProductRow")->getFont()->getColor()->setRGB(self::RED);
        $sheet->getStyle("M2:M$lastDetailRow")->getFont()->getColor()->setRGB(self::RED);

        // Make the Total Discount row stand out in Daily Tabs too
        $sheet->getStyle("L$totalRow")->getFont()->setBold(true)->getColor()->setRGB(self::RED);

        $sheet->getStyle("B2:C$lastProductRow")->getNumberFormat()->setFormatCode(self::MONEY);
        $sheet->getStyle("K2:M$lastDetailRow")->getNumberFormat()->setFormatCode(self::MONEY_DASH);

        [$cash, $electronicPayments] = $this->paymentTotals($start, $end);
        [$expenseTotal, $expenseLines] = $this->expenses($day);

        $fig = $this->cash->figures($day);
        $remits = Remittance::with('user')->whereBetween('remitted_at', [$start, $end])->orderBy('remitted_at')->get();

        $r = $totalRow + 2;
        $rExpense = $r + 1 + count($electronicPayments);
        $rOpening = $rExpense + 1;
        $rTopups = $rExpense + 2;
        $rTotal = $rExpense + 3;
        $rRemit = $rExpense + 5;
        $rNext = $rExpense + 6;

        $sheet->setCellValue("A$r", 'Cash before remittances');
        $paymentRow = $r + 1;
        foreach ($electronicPayments as $label => $amount) {
            $sheet->setCellValueExplicit("A$paymentRow", (string) $label, DataType::TYPE_STRING);
            $sheet->setCellValue("B$paymentRow", $amount);
            $paymentRow++;
        }
        $sheet->setCellValue("A$rExpense", 'Expense');
        $sheet->setCellValue("A$rOpening", 'Less: Opening balance');
        $sheet->setCellValue("A$rTopups", 'Exchange top-ups received');
        $sheet->setCellValue("A$rTotal", 'Total Sales');
        $sheet->setCellValue("A$rRemit", 'remittance');
        $sheet->setCellValue("A$rNext", 'opening balance');

        $sheet->setCellValue("B$rExpense", $expenseTotal);
        $sheet->setCellValue("B$rTopups", (float) Exchange::whereBetween('created_at', [$start, $end])->sum('top_up_amount'));

        if ($fig['has_row']) {
            $sheet->setCellValue("B$rOpening", $fig['opening']);

            if ($fig['difference'] !== null && abs($fig['difference']) > 0.009) {
                $sign = $fig['difference'] > 0 ? '+' : '-';
                $text = 'Differed from expected by '.$sign.number_format(abs($fig['difference']), 2);
                if ($fig['note']) {
                    $text .= ' ('.$fig['note'].')';
                }
                $sheet->setCellValue("C$rOpening", $text);
                $sheet->getStyle("C$rOpening")->getFont()->setItalic(true)->getColor()->setRGB(self::RED);
            }
        } elseif ($previousOpeningCell !== null) {
            $sheet->setCellValue("B$rOpening", '='.$previousOpeningCell);
        } else {
            $sheet->setCellValue("B$rOpening", $fig['opening']);
        }

        $sheet->setCellValue("B$rTotal", "=SUM(B$r:B$rExpense)-B$rOpening");
        $sheet->setCellValue("B$rNext", "=B$r-B$rRemit");

        $expected = $fig['on_hand'];

        $sheet->setCellValue("G$r", 'Drawer after remittances');
        $sheet->setCellValue("H$r", round($counted ?? $expected, 2));
        $sheet->setCellValue("B$r", "=H$r+B$rRemit");
        if ($remits->isNotEmpty()) {
            $sheet->setCellValue("B$rRemit", round((float) $remits->sum('amount'), 2));
        }

        $sheet->setCellValue("E$rTotal", "=ROUND(M$totalRow+B$rTopups-B$rTotal,2)");
        $sheet->setCellValue("C$rTotal", "=IF(E$rTotal<0,\"OVER\",IF(E$rTotal>0,\"SHORT\",\"EQUAL\"))");
        $sheet->getStyle("E$rTotal")->getFont()->getColor()->setRGB(self::RED);
        $sheet->getStyle("E$rTotal")->getNumberFormat()->setFormatCode(self::MONEY);

        $sheet->setCellValue("D$r", 'Expense:');
        $line = $r;
        foreach ($expenseLines as $text) {
            $sheet->setCellValue("F$line", $text);
            $line++;
        }

        $sheet->getStyle("H$r")->getNumberFormat()->setFormatCode(self::MONEY);
        $sheet->setCellValue("G$rExpense", 'System cash sales: '.number_format($cash, 2));

        if ($counted !== null) {
            $diff = round($counted - $expected, 2);
            $verdict = abs($diff) < 0.01 ? 'EQUAL' : ($diff < 0 ? 'SHORT by '.number_format(abs($diff), 2) : 'OVER by '.number_format($diff, 2));
            $sheet->setCellValue('H'.($r + 1), 'Counted at export: '.number_format($counted, 2).'. System expected: '.number_format($expected, 2).'. '.$verdict.'.');
            $sheet->getStyle('H'.($r + 1))->getFont()->setItalic(true)->getColor()->setRGB(abs($diff) < 0.01 ? '7F7F7F' : self::RED);
        } elseif ($uncounted) {
            $sheet->setCellValue("G$r", 'Expected cash on hand');
            $sheet->setCellValue('H'.($r + 1), 'Uncounted: cash figure is the system estimate.');
            $sheet->setCellValue("C$rTotal", null);
            $sheet->setCellValue("E$rTotal", null);
        } elseif ($fig['has_row']) {
            $sheet->setCellValue('H'.($r + 1), 'Enter the physical count in H'.$r.' to check the drawer.');
            $sheet->getStyle('H'.($r + 1))->getFont()->setItalic(true)->getColor()->setRGB('7F7F7F');
        }

        $sheet->getStyle("B$r:B$rNext")->getNumberFormat()->setFormatCode(self::MONEY);
        $sheet->getStyle("B$rTotal")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFFF00');
        $sheet->getStyle("A$rTotal:B$rTotal")->getFont()->setBold(true);
        $sheet->getStyle("B$rTotal")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle("A$rNext:B$rNext")->getFont()->getColor()->setRGB(self::RED);
        $sheet->getStyle("B$rNext")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE);

        if ($remits->isNotEmpty()) {
            $listRow = $rNext + 2;
            $sheet->setCellValue("A$listRow", 'Remittances');
            $sheet->getStyle("A$listRow")->getFont()->setBold(true);

            foreach ($remits as $remit) {
                $listRow++;
                $text = number_format((float) $remit->amount, 2).' - '.$remit->remitted_at->format('h:i A').' - '.($remit->user->name ?? '-').($remit->note ? ' ('.$remit->note.')' : '');
                $sheet->setCellValue("A$listRow", $text);
            }
        }

        $sheet->getColumnDimension('A')->setWidth(26);
        foreach (range('B', 'M') as $col) {
            $sheet->getColumnDimension($col)->setWidth(13);
        }
        $sheet->freezePane('B2');
        return "'".$sheet->getTitle()."'!B".$rNext;
    }

    private function paymentTotals(Carbon $start, Carbon $end): array
    {
        $rows = app(PaymentLedger::class)->query($start, $end)
            ->select('payments.m_payment', 'payments.reference_no', 'payments.amount')
            ->cursor();

        $cash = 0.0;
        $electronic = [];
        $labels = ['gcash' => 'GCASH', 'maya' => 'Maya', 'bank_transfer' => 'Bank transfer', 'card' => 'Card'];

        foreach ($rows as $row) {
            $method = $row->m_payment;
            $total = (float) $row->amount;

            if ($method === 'cash') {
                $cash += $total;
                continue;
            }
            $reference = explode('·', $row->reference_no ?? '', 2);
            $label = $labels[$method] ?? (count($reference) === 2 ? trim($reference[0]) : 'Other');
            $electronic[$label] = ($electronic[$label] ?? 0) + $total;
        }

        ksort($electronic, SORT_NATURAL | SORT_FLAG_CASE);

        return [$cash, $electronic];
    }

    private function expenses(Carbon $day): array
    {
        $rows = DB::table('expense')->whereNull('voided_at')->where('expense_date', $day->toDateString())->get(['description', 'amount']);
        $lines = $rows->map(fn ($e) => rtrim(rtrim(number_format((float) $e->amount, 2, '.', ''), '0'), '.').' '.$e->description)->all();

        return [(float) $rows->sum('amount'), $lines];
    }
}
