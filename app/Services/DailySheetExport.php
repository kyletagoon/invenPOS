<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Remittance;
use App\Models\Sale;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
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

    public function __construct(private CashService $cash)
    {
    }

    public function build(Carbon $from, Carbon $to, ?float $counted = null, string $period = 'custom'): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);

        $products = Product::orderBy('p_name')->get();

        // 1. LONG PERIODS -> Monthly Tabs
        if (in_array($period, ['this_month', '3_months', '6_months', 'this_year', 'all_time'])) {
            $current = $from->copy()->startOfMonth();
            $last = $to->copy()->startOfMonth();

            while ($current <= $last) {
                $sheet = $spreadsheet->createSheet();
                $sheet->setTitle($current->format('M Y')); 
                
                $this->fillMonth($sheet, $current->copy(), $products);
                
                $current->addMonth();
            }
        } 
        // 2. SHORT PERIODS -> Daily Tabs
        else {
            $previousTitle = null;

            foreach (CarbonPeriod::create($from->copy()->startOfDay(), $to->copy()->startOfDay()) as $day) {
                $day = Carbon::instance($day);

                $sheet = $spreadsheet->createSheet();
                $sheet->setTitle($day->format('m.d.y'));

                $this->fillDay($sheet, $day, $products, $previousTitle, $day->isSameDay($to) ? $counted : null);
                $previousTitle = $sheet->getTitle();
            }
        }

        // 3. Add the Detailed Sales List Tab
        $this->addSalesList($spreadsheet->createSheet(), $from, $to);
        
        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /** Builds a Monthly Summary Tab */
    private function fillMonth(Worksheet $sheet, Carbon $monthStart, iterable $products): void
    {
        $start = $monthStart->copy()->startOfMonth();
        $end = $monthStart->copy()->endOfMonth();

        $sold = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'completed')
            ->whereBetween('sales.created_at', [$start, $end])
            ->groupBy('sale_items.product_id')
            ->selectRaw('sale_items.product_id as product_id, SUM(sale_items.quantity) as qty, SUM(sale_items.line_total) as total')
            ->get()
            ->keyBy('product_id');

        $headers = [
            'A' => 'ITEM DESCRIPTION', 
            'B' => 'UNIT PRICE', 
            'C' => 'QTY SOLD',
            'D' => 'AMOUNT SOLD', 
            'E' => 'LESS DISCOUNT', 
            'F' => 'TOTAL SALES',
        ];

        foreach ($headers as $col => $text) {
            $sheet->setCellValue($col . '1', $text);
        }

        $sheet->getStyle('A1:F1')->applyFromArray([
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);
        $sheet->getStyle('F1')->getFont()->getColor()->setRGB(self::RED);

        $row = 2;
        foreach ($products as $product) {
            $qtySold = (int) ($sold[$product->id]->qty ?? 0);
            $totalSold = (float) ($sold[$product->id]->total ?? 0);
            
            if ($qtySold == 0 && $totalSold == 0) {
                continue; 
            }

            $price = (float) $product->selling_price;
            $gross = $qtySold * $price;
            $discount = max(0, round($gross - $totalSold, 2));

            $sheet->setCellValue("A$row", $product->p_name);
            $sheet->setCellValue("B$row", $price);
            $sheet->setCellValue("C$row", $qtySold);
            $sheet->setCellValue("D$row", $gross);
            $sheet->setCellValue("E$row", $discount);
            $sheet->setCellValue("F$row", $totalSold);

            $row++;
        }

        $lastProductRow = max(2, $row - 1);

        if ($lastProductRow > 1) {
            $totalRow = $lastProductRow + 1;
            foreach (['C', 'D', 'E', 'F'] as $col) {
                $sheet->setCellValue("$col$totalRow", "=SUM({$col}2:{$col}{$lastProductRow})");
            }
            $sheet->getStyle("A$totalRow:F$totalRow")->getFont()->setBold(true);
            $sheet->getStyle("A1:F$totalRow")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $sheet->getStyle("B2:F$totalRow")->getNumberFormat()->setFormatCode(self::MONEY);
            
            // ADDED: Total Discount Highlight
            $sheet->setCellValue("D" . ($totalRow + 2), "TOTAL DISCOUNT GIVEN:");
            $sheet->setCellValue("E" . ($totalRow + 2), "=E$totalRow");
            $sheet->getStyle("D" . ($totalRow + 2) . ":E" . ($totalRow + 2))->getFont()->setBold(true)->getColor()->setRGB(self::RED);
            $sheet->getStyle("E" . ($totalRow + 2))->getNumberFormat()->setFormatCode(self::MONEY);

            $sheet->getStyle("F$totalRow")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::PINK);
            $sheet->getStyle("F2:F$totalRow")->getFont()->getColor()->setRGB(self::RED);
        } else {
            $sheet->setCellValue("A2", "No sales for this month.");
            $sheet->getStyle("A2")->getFont()->setItalic(true);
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

        $headers = ['Receipt', 'Date', 'Cashier', 'Status', 'Subtotal', 'Discount', 'VAT', 'Total', 'Payments'];
        foreach ($headers as $i => $text) {
            $sheet->setCellValue([$i + 1, 1], $text);
        }

        $sheet->getStyle('A1:I1')->applyFromArray([
            'font' => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sales = Sale::with(['cashier', 'payments'])
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->orderBy('created_at')
            ->get();

        $row = 2;
        foreach ($sales as $s) {
            $payments = $s->payments->map(function ($p) {
                $label = ucfirst(str_replace('_', ' ', $p->m_payment));
                $ref = $p->reference_no ? ' (' . $p->reference_no . ')' : '';
                return $label . ': ' . number_format((float) $p->amount, 2) . $ref;
            })->implode('; ');

            $sheet->setCellValue("A$row", $s->receipt_no);
            $sheet->setCellValue("B$row", $s->created_at->format('Y-m-d h:i A'));
            $sheet->setCellValue("C$row", $s->cashier->name ?? '');
            $sheet->setCellValue("D$row", ucfirst((string) $s->status));
            $sheet->setCellValue("E$row", (float) $s->subtotal);
            $sheet->setCellValue("F$row", (float) $s->discount);
            $sheet->setCellValue("G$row", (float) ($s->vat_amount ?? 0));
            $sheet->setCellValue("H$row", (float) $s->total);
            $sheet->setCellValue("I$row", $payments);
            $row++;
        }

        $last = max(2, $row - 1);
        $totalRow = $last + 2;
        $sheet->setCellValue("A$totalRow", 'TOTAL (completed sales only)');
        foreach (['E', 'F', 'G', 'H'] as $col) {
            $sheet->setCellValue("$col$totalRow", "=SUMIF(D2:D$last,\"Completed\",{$col}2:{$col}$last)");
        }
        $sheet->getStyle("A$totalRow:I$totalRow")->getFont()->setBold(true);

        // ADDED: Total Discount Summary Row in Sales List
        $sheet->setCellValue("A" . ($totalRow + 2), 'TOTAL DISCOUNT GIVEN:');
        $sheet->setCellValue("F" . ($totalRow + 2), "=F$totalRow");
        $sheet->getStyle("A" . ($totalRow + 2) . ":F" . ($totalRow + 2))->getFont()->setBold(true)->getColor()->setRGB(self::RED);

        $sheet->getStyle("A1:I$last")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle("E2:H" . ($totalRow + 2))->getNumberFormat()->setFormatCode(self::MONEY);

        $widths = ['A' => 14, 'B' => 20, 'C' => 24, 'D' => 12, 'E' => 13, 'F' => 13, 'G' => 13, 'H' => 13, 'I' => 50];
        foreach ($widths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
        $sheet->freezePane('A2');
    }

    private function fillDay(Worksheet $sheet, Carbon $day, iterable $products, ?string $previousTitle, ?float $counted = null): void
    {
        $start = $day->copy()->startOfDay();
        $end = $day->copy()->endOfDay();

        $soldToday = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'completed')
            ->whereBetween('sales.created_at', [$start, $end])
            ->groupBy('sale_items.product_id')
            ->selectRaw('sale_items.product_id as product_id, SUM(sale_items.quantity) as qty, SUM(sale_items.line_total) as total')
            ->get()
            ->keyBy('product_id');

        $soldSince = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'completed')
            ->where('sales.created_at', '>=', $start)
            ->groupBy('sale_items.product_id')
            ->selectRaw('sale_items.product_id as product_id, SUM(sale_items.quantity) as qty')
            ->get()
            ->keyBy('product_id');

        $headers = [
            'A' => 'ITEM DESCRIPTION', 'B' => 'OG PRICE', 'C' => 'SALE PRICE',
            'D' => 'OLD STOCK', 'E' => 'RECEIVED STOCK', 'F' => 'REMOVED STOCK',
            'G' => 'TOTAL STOCKS', 'H' => 'QTY SOLD', 'I' => 'STOCK BALANCE',
            'J' => 'ACTUAL ENDING STOCKS', 'K' => 'AMOUNT SOLD',
            'L' => 'LESS DISCOUNT', 'M' => 'TOTAL SALES',
        ];

        foreach ($headers as $col => $text) {
            $sheet->setCellValue($col . '1', $text);
        }

        $sheet->getStyle('A1:M1')->applyFromArray([
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(46);
        $sheet->getStyle('M1')->getFont()->getColor()->setRGB(self::RED);

        $row = 2;
        foreach ($products as $product) {
            $qtySold = (int) ($soldToday[$product->id]->qty ?? 0);
            $totalSold = (float) ($soldToday[$product->id]->total ?? 0);
            $price = (float) $product->selling_price;
            $ogPrice = $product->original_price !== null ? (float) $product->original_price : $price;
            $oldStock = (int) $product->p_quantity + (int) ($soldSince[$product->id]->qty ?? 0);
            $discount = max(0, round($qtySold * $price - $totalSold, 2));

            $sheet->setCellValue("A$row", $product->p_name);
            $sheet->setCellValue("B$row", $ogPrice);
            if ($price > 0) $sheet->setCellValue("C$row", $price);
            if ($oldStock !== 0) $sheet->setCellValue("D$row", $oldStock);
            $sheet->setCellValue("G$row", "=D$row+E$row-F$row");
            if ($qtySold > 0) $sheet->setCellValue("H$row", $qtySold);
            $sheet->setCellValue("I$row", "=G$row-H$row");
            $sheet->setCellValue("K$row", "=H$row*C$row");
            if ($discount > 0) $sheet->setCellValue("L$row", $discount);
            $sheet->setCellValue("M$row", "=K$row-L$row");

            $row++;
        }

        $lastProductRow = max(2, $row - 1);
        $totalRow = $lastProductRow + 2;

        foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M'] as $col) {
            $sheet->setCellValue("$col$totalRow", "=SUM({$col}2:{$col}{$lastProductRow})");
        }

        $sheet->getStyle("A1:M$totalRow")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        foreach (['H', 'M'] as $col) {
            $sheet->getStyle("{$col}1:{$col}$totalRow")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::PINK);
        }

        $sheet->getStyle("G2:G$lastProductRow")->getFont()->getColor()->setRGB(self::RED);
        $sheet->getStyle("M2:M$lastProductRow")->getFont()->getColor()->setRGB(self::RED);
        
        // Make the Total Discount row stand out in Daily Tabs too
        $sheet->getStyle("L$totalRow")->getFont()->setBold(true)->getColor()->setRGB(self::RED);

        $sheet->getStyle("B2:C$lastProductRow")->getNumberFormat()->setFormatCode(self::MONEY);
        $sheet->getStyle("K2:M$lastProductRow")->getNumberFormat()->setFormatCode(self::MONEY_DASH);

        [$cash, $gcash, $other] = $this->paymentTotals($start, $end);
        [$expenseTotal, $expenseLines] = $this->expenses($day);

        $fig = $this->cash->figures($day);
        $remits = Remittance::with('user')->whereBetween('remitted_at', [$start, $end])->orderBy('remitted_at')->get();

        $r = $totalRow + 2;   
        $rGcash = $r + 1;
        $rExpense = $r + 2;
        $rOpening = $r + 3;
        $rTotal = $r + 4;
        $rRemit = $r + 6;
        $rNext = $r + 7;

        $sheet->setCellValue("A$r", 'Cash on hand');
        $sheet->setCellValue("A$rGcash", 'GCASH');
        $sheet->setCellValue("A$rExpense", 'Expense');
        $sheet->setCellValue("A$rOpening", 'Less: Opening balance');
        $sheet->setCellValue("A$rTotal", 'Total Sales');
        $sheet->setCellValue("A$rRemit", 'remittance');
        $sheet->setCellValue("A$rNext", 'opening balance');

        $sheet->setCellValue("B$rGcash", $gcash + $other);
        $sheet->setCellValue("B$rExpense", $expenseTotal);

        if ($fig['has_row']) {
            $sheet->setCellValue("B$rOpening", $fig['opening']);

            if ($fig['difference'] !== null && abs($fig['difference']) > 0.009) {
                $sign = $fig['difference'] > 0 ? '+' : '-';
                $text = 'Differed from expected by ' . $sign . number_format(abs($fig['difference']), 2);
                if ($fig['note']) $text .= ' (' . $fig['note'] . ')';
                $sheet->setCellValue("C$rOpening", $text);
                $sheet->getStyle("C$rOpening")->getFont()->setItalic(true)->getColor()->setRGB(self::RED);
            }
        } elseif ($previousTitle) {
            $sheet->setCellValue("B$rOpening", "='" . $previousTitle . "'!B" . $rNext);
        } else {
            $sheet->setCellValue("B$rOpening", 0);
        }

        $sheet->setCellValue("B$rTotal", "=B$r+B$rGcash+B$rExpense-B$rOpening");
        $sheet->setCellValue("B$rNext", "=B$r-B$rRemit");

        $expected = round($fig['opening'] + $fig['sales'] - $fig['expenses'], 2);

        if ($counted !== null) {
            $sheet->setCellValue("B$r", round($counted, 2));
        } elseif ($fig['has_row']) {
            $sheet->setCellValue("B$r", $expected);
        }
        if ($remits->isNotEmpty()) {
            $sheet->setCellValue("B$rRemit", round((float) $remits->sum('amount'), 2));
        }

        $sheet->setCellValue("E$rTotal", "=M$totalRow-B$rTotal");
        $sheet->setCellValue("C$rTotal", "=IF(E$rTotal<0,\"OVER\",IF(E$rTotal>0,\"SHORT\",\"\"))");
        $sheet->getStyle("E$rTotal")->getFont()->getColor()->setRGB(self::RED);
        $sheet->getStyle("E$rTotal")->getNumberFormat()->setFormatCode(self::MONEY);

        $sheet->setCellValue("D$r", 'Expense:');
        $line = $r;
        foreach ($expenseLines as $text) {
            $sheet->setCellValue("F$line", $text);
            $line++;
        }

        $sheet->setCellValue("H$r", 'System cash sales: ' . number_format($cash, 2));
        $sheet->getStyle("H$r")->getFont()->setItalic(true)->getColor()->setRGB('7F7F7F');

        if ($counted !== null) {
            $diff = round($counted - $expected, 2);
            $verdict = abs($diff) < 0.01 ? 'EQUAL' : ($diff < 0 ? 'SHORT by ' . number_format(abs($diff), 2) : 'OVER by ' . number_format($diff, 2));
            $sheet->setCellValue('H' . ($r + 1), 'Counted at export: ' . number_format($counted, 2) . '. System expected: ' . number_format($expected, 2) . '. ' . $verdict . '.');
            $sheet->getStyle('H' . ($r + 1))->getFont()->setItalic(true)->getColor()->setRGB(abs($diff) < 0.01 ? '7F7F7F' : self::RED);
        } elseif ($fig['has_row']) {
            $sheet->setCellValue('H' . ($r + 1), 'Cash on hand is filled in by the system. Type the real count to check over or short.');
            $sheet->getStyle('H' . ($r + 1))->getFont()->setItalic(true)->getColor()->setRGB('7F7F7F');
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
                $text = number_format((float) $remit->amount, 2) . ' - ' . $remit->remitted_at->format('h:i A') . ' - ' . ($remit->user->name ?? '-') . ($remit->note ? ' (' . $remit->note . ')' : '');
                $sheet->setCellValue("A$listRow", $text);
            }
        }

        $sheet->getColumnDimension('A')->setWidth(26);
        foreach (range('B', 'M') as $col) {
            $sheet->getColumnDimension($col)->setWidth(13);
        }
        $sheet->freezePane('B2');
    }

    private function paymentTotals(Carbon $start, Carbon $end): array
    {
        $rows = DB::table('payments')
            ->join('sales', 'sales.id', '=', 'payments.sale_id')
            ->where('sales.status', 'completed')
            ->whereBetween('sales.created_at', [$start, $end])
            ->groupBy(DB::raw('LOWER(payments.m_payment)'))
            ->selectRaw('LOWER(payments.m_payment) as method, SUM(payments.amount) as total')
            ->get();

        $cash = $gcash = $other = 0.0;

        foreach ($rows as $row) {
            $method = (string) $row->method;
            $total = (float) $row->total;

            if ($method === 'cash') $cash += $total;
            elseif (str_contains($method, 'gcash') || str_contains($method, 'g-cash')) $gcash += $total;
            else $other += $total;
        }

        return [$cash, $gcash, $other];
    }

    private function expenses(Carbon $day): array
    {
        $rows = DB::table('expense')->where('expense_date', $day->toDateString())->get(['description', 'amount']);
        $lines = $rows->map(fn ($e) => rtrim(rtrim(number_format((float) $e->amount, 2, '.', ''), '0'), '.') . ' ' . $e->description)->all();
        return [(float) $rows->sum('amount'), $lines];
    }
}