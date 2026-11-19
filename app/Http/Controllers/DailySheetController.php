<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\DailySheetExport;
use App\Services\DailyStockCounts;
use App\Support\ReportFileName;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DailySheetController extends Controller
{
    public function __construct(private DailySheetExport $exporter) {}

    public function download(Request $request, DailyStockCounts $stockCounts): StreamedResponse
    {
        $request->validate([
            'period' => ['nullable', 'string'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'counted' => [$request->isMethod('post') ? 'required' : 'nullable', 'numeric', 'min:0', 'max:99999999'],
            'actual_stock' => ['array'],
            'actual_stock.*' => ['required', 'integer', 'min:0', 'max:2147483647'],
        ]);

        [$period, $from, $to] = ReportPeriod::resolve($request, '7_days');

        $counted = $request->filled('counted') ? (float) $request->input('counted') : null;
        $actualStock = null;
        if ($request->isMethod('post') && ! ReportPeriod::summarized($period)) {
            $counts = $request->input('actual_stock', []);
            $productIds = Product::pluck('id')->all();
            if (array_diff($productIds, array_keys($counts)) || array_diff(array_keys($counts), $productIds)) {
                throw ValidationException::withMessages(['actual_stock' => 'Enter an actual stock count for every current product.']);
            }
            $actualStock = array_map('intval', $counts);
        }

        // THIS PASSES THE PERIOD
        $spreadsheet = $this->exporter->build($from, $to, $counted, $period, $actualStock);
        if ($actualStock !== null) {
            $stockCounts->save($to, $actualStock);
        }
        $filename = ReportFileName::make('Report', $from, $to, 'xlsx');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
